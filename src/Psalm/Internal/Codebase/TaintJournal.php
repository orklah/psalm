<?php

declare(strict_types=1);

namespace Psalm\Internal\Codebase;

use Closure;
use Psalm\CodeLocation;
use Psalm\Internal\Analyzer\InheritedMethodTaints;
use Psalm\Internal\Analyzer\SourceAnalyzer;
use Psalm\Internal\DataFlow\DataFlowNode;
use Psalm\Internal\MethodIdentifier;
use Psalm\Issue\CodeIssue;
use Psalm\IssueBuffer;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Type\Union;

use function array_walk_recursive;
use function hash;
use function is_array;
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
 * What the analysis of the body of a trait for a class changes in the taint graph, in the levels of mutation of the
 * function-likes and in the uses of the code: enough to give another class, for which the body does the same, its own
 * nodes without analyzing it again (see TraitBodyReplays)
 *
 * @internal
 */
final class TaintJournal
{
    /** The journal of the body being analyzed, if any */
    public static ?self $current = null;
    public static ?string $why = null;

    /** @var array<string, true> what a hook of a plugin may look at the class, or at earlier code, for */
    public static array $members_of_hooks = [];

    /** Whether the analysis did something the journal doesn't have, or that depends on all the members of the class */
    public bool $is_incomplete = false;

    /**
     * What was changed, its method and the arguments given to it
     *
     * @var list<array{TaintFlowGraph|CodeUseGraph|Analyzer, string, array<array-key, mixed>}>
     */
    private array $changes = [];

    /**
     * The members of the class that were looked up
     *
     * @var array{
     *     method: array<string, true>,
     *     property: array<string, true>,
     *     constant: array<string, true>,
     * }
     */
    public array $observed = ['method' => [], 'property' => [], 'constant' => []];

    /** @var list<array{CodeIssue, bool}> the issues that name the class, and whether they can be fixed */
    private array $issues = [];

    /** @var array<string, MethodIdentifier> the methods whose bodies were analyzed for the class */
    private array $inherited_bodies = [];

    private bool $is_observing = true;

    private readonly string $class_lc;

    /**
     * @psalm-mutation-free
     */
    public function __construct(private readonly string $class)
    {
        $this->class_lc = strtolower($class);
    }

    /**
     * The code being analyzed asks whether the class has a member, and which one
     *
     * @param 'method'|'property'|'constant' $kind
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
            self::$why ??= implode(' < ', array_map(static fn(array $t): string => substr((string) strrchr('\\' . ($t['class'] ?? ''), '\\'), 1) . '::' . $t['function'], array_slice(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 4), 0, 3)));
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
    public function add(TaintFlowGraph|CodeUseGraph|Analyzer $changed, string $method, array $arguments): void
    {
        $this->changes[] = [$changed, $method, $arguments];
    }

    /**
     * A value of the type is given to an untyped param: the same type for another class changes nothing
     */
    public static function addTypeOfParam(Union $type): void
    {
        if (self::$current !== null && self::isNamed($type->getId(), self::getForms(self::$current->class))) {
            self::$current->is_incomplete = true;
            self::$why ??= implode(' < ', array_map(static fn(array $t): string => substr((string) strrchr('\\' . ($t['class'] ?? ''), '\\'), 1) . '::' . $t['function'], array_slice(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 4), 0, 3)));
        }
    }

    /**
     * An issue that names the class is for each one
     */
    public static function addIssue(CodeIssue $issue, bool $is_fixable): void
    {
        if (self::$current !== null && stripos($issue->message, self::$current->class) !== false) {
            self::$current->issues[] = [$issue, $is_fixable];
        }
    }

    /**
     * The code calls a method $class inherits, whose body is analyzed for it
     */
    public static function addInheritedBody(string $class, MethodIdentifier $method_id): void
    {
        if (self::$current !== null && strtolower($class) === self::$current->class_lc) {
            self::$current->inherited_bodies[(string) $method_id] = $method_id;
        }
    }

    /**
     * The code being analyzed reads the names of all the members of $storage, or some that it doesn't name
     */
    public static function readsAllMembersOf(ClassLikeStorage $storage): void
    {
        if (self::$current !== null && $storage->name === self::$current->class) {
            self::$current->is_incomplete = true;
            self::$why ??= implode(' < ', array_map(static fn(array $t): string => substr((string) strrchr('\\' . ($t['class'] ?? ''), '\\'), 1) . '::' . $t['function'], array_slice(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 4), 0, 3)));
        }
    }

    public static function setIncomplete(): void
    {
        if (self::$current !== null) {
            self::$current->is_incomplete = true;
            self::$why ??= implode(' < ', array_map(static fn(array $t): string => substr((string) strrchr('\\' . ($t['class'] ?? ''), '\\'), 1) . '::' . $t['function'], array_slice(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 4), 0, 3)));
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
     * Does to the graphs what the analysis of the body for $class would, and returns true, or does nothing if that
     * can't be told from the journal
     *
     * @param array<string, CodeLocation> $locations what $class has where the class of the journal has the members the
     *                                               body names, by file and offset
     */
    public function replayFor(SourceAnalyzer $source, string $class, string $file_path, array $locations): bool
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
            $arguments = self::rename($arguments, $rename, $nodes, $file_path, $locations);

            if ($arguments === null || $is_named) {
                return false;
            }

            $changes[] = [$graph, $method, $arguments];
        }

        $issues = [];

        foreach ($this->issues as [$issue, $is_fixable]) {
            $location = self::move($issue->code_location, $file_path, $locations);

            if ($location === null) {
                return false;
            }

            $issues[] = [$issue->withNames($rename, $location), $is_fixable];
        }

        foreach ($this->inherited_bodies as $method_id) {
            if (InheritedMethodTaints::getBodySuffix($source, $class, $method_id) === null) {
                return false;
            }
        }

        foreach ($changes as [$graph, $method, $arguments]) {
            $graph->replay($method, $arguments);
        }

        foreach ($issues as [$issue, $is_fixable]) {
            IssueBuffer::add($issue, $is_fixable);
        }

        return true;
    }

    /**
     * @param array<array-key, mixed> $values
     * @param Closure(string): string $rename
     * @param array<string, CodeLocation> $locations
     * @param array<string, DataFlowNode> $nodes those already renamed, by id, taints and label
     * @return array<array-key, mixed>|null
     */
    private static function rename(
        array $values,
        Closure $rename,
        array &$nodes,
        string $file_path,
        array $locations,
    ): ?array {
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
                $location = self::move($value->code_location, $file_path, $locations);
                $value = $node ?? ($location === null && $value->code_location !== null
                    ? null
                    : $value->withNames($rename, $location));

                if ($value !== null) {
                    $nodes[$node_key] = $value;
                }
            } elseif (is_array($value)) {
                $value = self::rename($value, $rename, $nodes, $file_path, $locations);
            } elseif ($value instanceof CodeLocation) {
                $value = self::move($value, $file_path, $locations);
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

    /**
     * The location for the other class, null if it is in the file of the class and not one of a member
     *
     * @param array<string, CodeLocation> $locations
     */
    private static function move(?CodeLocation $location, string $file_path, array $locations): ?CodeLocation
    {
        return $location === null || $location->file_path !== $file_path
            ? $location
            : $locations[$location->raw_file_start . '-' . $location->raw_file_end] ?? null;
    }
}
