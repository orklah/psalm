<?php

declare(strict_types=1);

namespace Psalm\Internal\Codebase;

use Closure;
use Psalm\CodeLocation;
use Psalm\Config;
use Psalm\Internal\Analyzer\InheritedMethodTaints;
use Psalm\Internal\Analyzer\StatementsAnalyzer;
use Psalm\Internal\DataFlow\DataFlowNode;
use Psalm\Internal\MethodIdentifier;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Type\Union;

use function array_diff_assoc;
use function array_walk_recursive;
use function hash;
use function is_array;
use function is_scalar;
use function is_string;
use function preg_match;
use function preg_match_all;
use function preg_quote;
use function preg_replace;
use function str_contains;
use function str_replace;
use function stripos;
use function strlen;
use function strtolower;

use const PREG_SET_ORDER;

/**
 * What the analysis of the body of a trait, or of an inherited method, for a class changes in the taint graph and in the levels of
 * mutation of the function-likes: enough to give another class, for which the body does the same, its own nodes
 * without analyzing it again (see TraitBodyReplays)
 *
 * @internal
 */
final class TaintJournal
{
    /** The journal of the body being analyzed, if any */
    public static ?self $current = null;

    /** @var array<string, true> what a hook of a plugin may look at the class, or at earlier code, for */
    public static array $members_of_hooks = [];

    /** Stands for the name of the class in getNormalized(), in the three forms ids have */
    private const PLACEHOLDERS = ["\1class\1", "\1lowercase\1", "\1hash\1"];

    /** Whether the analysis did something the journal doesn't have, or that depends on all the members of the class */
    public bool $is_incomplete = false;

    /**
     * The graph, its method and the arguments given to it, or without a graph the body another inherited method was
     * given for a class (see InheritedMethodTaints::getBodySuffix())
     *
     * @var list<array{TaintFlowGraph|CodeUseGraph|null, string, array<array-key, mixed>}>
     */
    private array $changes = [];

    /**
     * The members and ancestors of the class that were looked up
     *
     * @var array{
     *     method: array<string, true>,
     *     property: array<string, true>,
     *     constant: array<string, true>,
     *     ancestor: array<string, true>,
     * }
     */
    public array $observed = ['method' => [], 'property' => [], 'constant' => [], 'ancestor' => []];

    private bool $is_observing = true;

    private readonly string $class_lc;

    /** @var array<string, string> the bodies this one is analyzed in (see DataFlowNode::$method_suffixes) */
    private readonly array $outer_suffixes;

    /**
     * @param bool $is_inherited whether it is the body of an inherited method, which reports no issue and is given the
     *                           bodies of others, or that of the method of a trait
     * @psalm-mutation-free
     */
    public function __construct(
        private readonly string $class,
        private readonly bool $is_inherited,
    ) {
        $this->class_lc = strtolower($class);
        $this->outer_suffixes = DataFlowNode::$method_suffixes;
    }

    /**
     * The code being analyzed asks whether the class has a member or an ancestor, and which one
     *
     * @param 'method'|'property'|'constant'|'ancestor' $kind
     * @psalm-external-mutation-free
     */
    public function observe(string $kind, string $class, string $name): void
    {
        if (!$this->is_observing) {
            return;
        }

        if (strlen($class) === strlen($this->class_lc) && strtolower($class) === $this->class_lc) {
            $this->observed[$kind][$name] = true;
        }

        // these hooks are about the containers and the commands of Symfony
        if (isset(self::$members_of_hooks[$name])
            && ($kind === 'property'
                || stripos($class, 'container') !== false
                || stripos($class, 'command') !== false
                || stripos($class, 'controller') !== false)
        ) {
            $this->is_incomplete = true;
        }
    }

    /**
     * Runs what looks up all the members of the class, of which the code names those it uses
     *
     * @param Closure(): void $callback
     */
    public static function withoutObserving(Closure $callback): void
    {
        $journal = self::$current;
        $was_observing = $journal?->is_observing === true;

        if ($journal !== null) {
            $journal->is_observing = false;
        }

        try {
            $callback();
        } finally {
            if ($journal !== null) {
                $journal->is_observing = $was_observing;
            }
        }
    }

    /**
     * The members of the class with a node are looked up too
     */
    public function observeNodes(): void
    {
        $pattern = '/(?<![\w\\\\\x80-\xff])' . preg_quote($this->class, '/') . '::(\$?)([\w\x80-\xff]+)/i';
        $seen = [];

        foreach ($this->changes as [, , $arguments]) {
            array_walk_recursive($arguments, function (mixed $value) use ($pattern, &$seen): void {
                $id = $value instanceof DataFlowNode ? $value->id : $value;

                if (!is_string($id) || isset($seen[$id])) {
                    return;
                }

                $seen[$id] = true;

                if (stripos($id, $this->class . '::') === false) {
                    return;
                }

                preg_match_all($pattern, $id, $matches, PREG_SET_ORDER);

                foreach ($matches as [, $dollar, $name]) {
                    if ($dollar === '') {
                        $this->observed['method'][strtolower($name)] = true;
                        $this->observed['constant'][$name] = true;
                    } else {
                        $this->observed['property'][$name] = true;
                    }
                }
            });
        }
    }

    /**
     * @param array<array-key, mixed> $arguments
     * @psalm-external-mutation-free
     */
    public function add(TaintFlowGraph|CodeUseGraph $graph, string $method, array $arguments): void
    {
        $this->changes[] = [$graph, $method, $arguments];
    }

    /**
     * The code being analyzed calls $method_id on an object of $class, which has a body of its own or not
     */
    public static function addBody(string $class, MethodIdentifier $method_id, bool $has_body): void
    {
        if (self::$current === null) {
            return;
        }

        if (self::$current->is_inherited) {
            self::$current->changes[] = [null, '', [
                $class,
                (string) $method_id,
                $has_body,
                // the bodies it is called from, but for those this body is called from
                array_diff_assoc(DataFlowNode::$method_suffixes, self::$current->outer_suffixes),
            ]];
        } elseif ($has_body) {
            self::$current->is_incomplete = true;
        }
    }

    /**
     * A value of the type is given to an untyped param: the same type for another class changes nothing
     */
    public static function addTypeOfParam(Union $type): void
    {
        if (self::$current !== null && self::isNamed($type->getId(), self::getForms(self::$current->class))) {
            self::$current->is_incomplete = true;
        }
    }

    /**
     * An issue is found in the file
     */
    public static function addIssue(string $file_path): void
    {
        if (self::$current !== null
            && !self::$current->is_inherited
            && !Config::getInstance()->mustBeIgnored($file_path)
            && Config::getInstance()->mayReportIssuesOfFile($file_path)
        ) {
            self::$current->is_incomplete = true;
        }
    }

    /**
     * The code being analyzed reads the names of all the members of $storage, or some that it doesn't name
     */
    public static function readsAllMembersOf(ClassLikeStorage $storage): void
    {
        if (self::$current !== null && $storage->name === self::$current->class) {
            self::$current->is_incomplete = true;
        }
    }

    public static function setIncomplete(): void
    {
        if (self::$current !== null) {
            self::$current->is_incomplete = true;
        }
    }

    /**
     * The name of a class in the three forms it has in ids and labels
     *
     * @return array{list{string, string, string}, list{string, string, string}} the forms, and what matches each one
     * @psalm-pure
     */
    private static function getForms(string $class): array
    {
        $hash = hash('crc32b', $class);
        $class_lc = strtolower($class);

        return [
            [$class, $class_lc, $hash],
            [
                '/(?<![\w\\\\\x80-\xff])' . preg_quote($class, '/') . '(?![\w\\\\\x80-\xff])/',
                '/(?<![\w\\\\\x80-\xff])' . preg_quote($class_lc, '/') . '(?![\w\\\\\x80-\xff])/',
                '/\b' . $hash . '\b/',
            ],
        ];
    }

    /**
     * @param array{list{string, string, string}, list{string, string, string}} $forms
     * @psalm-pure
     */
    private static function isNamed(string $string, array $forms): bool
    {
        foreach ($forms[0] as $i => $form) {
            if (str_contains($string, $form) && preg_match($forms[1][$i], $string) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array{list{string, string, string}, list{string, string, string}} $from
     * @param list{string, string, string} $to
     * @psalm-pure
     */
    private static function replaceName(string $string, array $from, array $to): string
    {
        foreach ($from[0] as $i => $form) {
            if (str_contains($string, $form)) {
                $string = (string) preg_replace($from[1][$i], str_replace('\\', '\\\\', $to[$i]), $string);
            }
        }

        return $string;
    }

    /**
     * Whether both journals are the same but for the name of their class
     *
     * @psalm-mutation-free
     */
    public function isSameAs(self $other): bool
    {
        $changes = $this->getNormalized();

        return $changes !== null && $changes === $other->getNormalized();
    }

    /**
     * @return array<array-key, mixed>|null
     * @psalm-mutation-free
     */
    private function getNormalized(): ?array
    {
        $forms = self::getForms($this->class);
        $rename = static fn(string $name): string => self::replaceName($name, $forms, self::PLACEHOLDERS);
        $changes = [];

        foreach ($this->changes as [$graph, $method, $arguments]) {
            $arguments = self::normalize($arguments, $rename);

            if ($arguments === null) {
                return null;
            }

            $changes[] = [$graph === null ? null : $graph::class, $method, $arguments];
        }

        return $changes;
    }

    /**
     * @param array<array-key, mixed> $values
     * @param pure-Closure(string): string $rename
     * @return array<array-key, mixed>|null null if it has something else than what replayFor() can copy
     * @psalm-pure
     */
    private static function normalize(array $values, Closure $rename): ?array
    {
        $normalized = [];

        foreach ($values as $key => $value) {
            if (is_string($key)) {
                $key = DataFlowNode::renameId($key, $rename);

                if ($key === null) {
                    return null;
                }
            }

            if (is_string($value)) {
                $value = DataFlowNode::renameId($value, $rename);
            } elseif ($value === null || is_scalar($value)) {
                $normalized[$key] = $value;
                continue;
            } elseif ($value instanceof CodeLocation) {
                $value = [$value->file_path, $value->raw_file_start, $value->raw_file_end];
            } elseif ($value instanceof DataFlowNode) {
                $value = $value->taintSource === null ? $value->withNames($rename) : null;
                $value = $value === null ? null : [
                    $value->id,
                    $value->unspecialized_id,
                    $value->specialization_key,
                    $value->label,
                    $value->code_location?->file_path,
                    $value->code_location?->raw_file_start,
                    $value->code_location?->raw_file_end,
                    $value->taints,
                    $value->path_types,
                ];
            } else {
                $value = is_array($value) ? self::normalize($value, $rename) : null;
            }

            if ($value === null) {
                return null;
            }

            $normalized[$key] = $value;
        }

        return $normalized;
    }

    /**
     * Does to the graphs what the analysis of the body for $class would, and returns true, or does nothing if that
     * can't be told from the journal
     */
    public function replayFor(string $class, ?StatementsAnalyzer $statements_analyzer): bool
    {
        $forms = self::getForms($this->class);
        $forms_of_class = self::getForms($class);
        $is_named = false;
        $rename = static function (string $name) use ($forms, $forms_of_class, &$is_named): string {
            $is_named = $is_named || self::isNamed($name, $forms_of_class);

            return self::replaceName($name, $forms, $forms_of_class[0]);
        };
        $nodes = [];
        $changes = [];

        foreach ($this->changes as [$graph, $method, $arguments]) {
            $arguments = self::rename($arguments, $rename, $nodes);

            // only $this gives the body of an inherited method the name of the class (see InheritedBodySummaries)
            if ($arguments === null || ($is_named && !$this->is_inherited)) {
                return false;
            }

            if ($graph === null) {
                [$body_class, $method_id, $has_body] = $arguments;

                if ($statements_analyzer === null
                    || InheritedMethodTaints::hasBody($statements_analyzer->codebase, $body_class, $method_id)
                        !== $has_body
                ) {
                    return false;
                }
            }

            $changes[] = [$graph, $method, $arguments];
        }

        foreach ($changes as [$graph, $method, $arguments]) {
            if ($graph !== null) {
                $graph->replay($method, $arguments);
            } elseif ($statements_analyzer !== null) {
                $method_suffixes = DataFlowNode::$method_suffixes;
                DataFlowNode::$method_suffixes = [...$method_suffixes, ...$arguments[3]];

                try {
                    InheritedMethodTaints::getBodySuffix(
                        $statements_analyzer,
                        $arguments[0],
                        MethodIdentifier::wrap($arguments[1]),
                    );
                } finally {
                    DataFlowNode::$method_suffixes = $method_suffixes;
                }
            }
        }

        return true;
    }

    /**
     * @param array<array-key, mixed> $values
     * @param Closure(string): string $rename
     * @param array<string, DataFlowNode> $nodes those already renamed, by id, taints and label
     * @return array<array-key, mixed>|null
     */
    private static function rename(array $values, Closure $rename, array &$nodes): ?array
    {
        $renamed = [];

        foreach ($values as $key => $value) {
            if (is_string($key)) {
                $key = DataFlowNode::renameId($key, $rename);

                if ($key === null) {
                    return null;
                }
            }

            if (is_string($value)) {
                $value = DataFlowNode::renameId($value, $rename);
            } elseif ($value instanceof DataFlowNode) {
                $node_key = $value->taints . ' ' . $value->label . ' ' . $value->id;
                $node = $value->path_types === [] ? $nodes[$node_key] ?? null : null;
                $value = $node ?? $value->withNames($rename);

                if ($value !== null) {
                    $nodes[$node_key] = $value;
                }
            } elseif (is_array($value)) {
                $value = self::rename($value, $rename, $nodes);
            } else {
                $renamed[$key] = $value;
                continue;
            }

            if ($value === null) {
                return null;
            }

            $renamed[$key] = $value;
        }

        return $renamed;
    }
}
