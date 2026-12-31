<?php

declare(strict_types=1);

namespace Psalm\Internal\Codebase;

use Psalm\CodeLocation;
use Psalm\Internal\DataFlow\DataFlowNode;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Type\Union;

use function hash;
use function is_array;
use function is_scalar;
use function is_string;
use function str_contains;
use function str_replace;
use function strtolower;

/**
 * What the analysis of the body of a trait for a class using it changes in the taint graph and in the levels of
 * mutation of the function-likes: enough to give another class, for which the body does the same, its own nodes
 * without analyzing it again (see TraitBodyReplays)
 *
 * @internal
 */
final class TaintJournal
{
    /** The journal of the body being analyzed, if any */
    public static ?self $current = null;

    /** Stands for the name of the class in getNormalized(), in the three forms ids have */
    private const PLACEHOLDERS = ["\1class\1", "\1lowercase\1", "\1hash\1"];

    /** Whether the analysis did something the journal doesn't have, or that depends on all the members of the class */
    public bool $is_incomplete = false;

    /** @var list<array{TaintFlowGraph|CodeUseGraph, string, array<array-key, mixed>}> */
    private array $changes = [];

    /**
     * @psalm-mutation-free
     */
    public function __construct(private readonly string $class)
    {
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
     * A value of the type is given to an untyped param: the same type for another class changes nothing
     */
    public static function addTypeOfParam(Union $type): void
    {
        if (self::$current !== null && str_contains($type->getId(), self::$current->class)) {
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
     * The forms of the name of a class in ids and labels: str_replace() can tell it from the start of a longer name
     * only by comparing the journals of two classes (see isSameAs())
     *
     * @return list{string, string, string}
     * @psalm-pure
     */
    private static function getForms(string $class): array
    {
        return [$class, strtolower($class), hash('crc32b', $class)];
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
        $changes = [];

        foreach ($this->changes as [$graph, $method, $arguments]) {
            $arguments = self::normalize($arguments, $forms);

            if ($arguments === null) {
                return null;
            }

            $changes[] = [$graph::class, $method, $arguments];
        }

        return $changes;
    }

    /**
     * @param array<array-key, mixed> $values
     * @param list{string, string, string} $forms
     * @return array<array-key, mixed>|null null if it has something else than what replay() can copy
     * @psalm-pure
     */
    private static function normalize(array $values, array $forms): ?array
    {
        $normalized = [];

        foreach ($values as $key => $value) {
            if (is_string($key)) {
                $key = str_replace($forms, self::PLACEHOLDERS, $key);
            }

            if (is_string($value)) {
                $normalized[$key] = str_replace($forms, self::PLACEHOLDERS, $value);
            } elseif ($value === null || is_scalar($value)) {
                $normalized[$key] = $value;
            } elseif ($value instanceof CodeLocation) {
                $normalized[$key] = [$value->file_path, $value->raw_file_start, $value->raw_file_end];
            } else {
                if ($value instanceof DataFlowNode) {
                    if ($value->taintSource !== null || DataFlowNode::hasLengthOfId($value->id)) {
                        return null;
                    }

                    $value = [
                        $value->id,
                        $value->unspecialized_id,
                        $value->specialization_key,
                        $value->label,
                        $value->code_location,
                        $value->taints,
                        $value->path_types,
                    ];
                }

                $value = is_array($value) ? self::normalize($value, $forms) : null;

                if ($value === null) {
                    return null;
                }

                $normalized[$key] = $value;
            }
        }

        return $normalized;
    }

    /**
     * Does to the graphs what the analysis of the body for $class would, and returns true, or does nothing if the
     * journal names that class
     */
    public function replayFor(string $class): bool
    {
        $forms = self::getForms($this->class);
        $forms_of_class = self::getForms($class);
        $nodes = [];
        $changes = [];

        foreach ($this->changes as [$graph, $method, $arguments]) {
            $arguments = self::rename($arguments, $forms, $forms_of_class, $nodes);

            if ($arguments === null) {
                return false;
            }

            $changes[] = [$graph, $method, $arguments];
        }

        foreach ($changes as [$graph, $method, $arguments]) {
            $graph->replay($method, $arguments);
        }

        return true;
    }

    /**
     * @param array<array-key, mixed> $values
     * @param list{string, string, string} $from
     * @param list{string, string, string} $to
     * @param array<string, DataFlowNode> $nodes those already renamed, by id, taints and path types
     * @return array<array-key, mixed>|null
     * @psalm-external-mutation-free
     */
    private static function rename(array $values, array $from, array $to, array &$nodes): ?array
    {
        $renamed = [];

        foreach ($values as $key => $value) {
            if (is_string($key)) {
                if (self::hasForm($key, $to)) {
                    return null;
                }

                $key = str_replace($from, $to, $key);
            }

            if (is_string($value)) {
                if (self::hasForm($value, $to)) {
                    return null;
                }

                $value = str_replace($from, $to, $value);
            } elseif ($value instanceof DataFlowNode) {
                $node_key = $value->taints . ' ' . $value->label . ' ' . $value->id;

                if ($value->path_types !== [] || !isset($nodes[$node_key])) {
                    if (self::hasForm($value->id, $to) || self::hasForm($value->label, $to)) {
                        return null;
                    }

                    $nodes[$node_key] = $value->withNames(
                        static fn(string $name): string => str_replace($from, $to, $name),
                    );
                }

                $value = $nodes[$node_key];
            } elseif (is_array($value)) {
                $value = self::rename($value, $from, $to, $nodes);

                if ($value === null) {
                    return null;
                }
            }

            $renamed[$key] = $value;
        }

        return $renamed;
    }

    /**
     * @param list{string, string, string} $forms
     * @psalm-pure
     */
    private static function hasForm(string $string, array $forms): bool
    {
        return str_contains($string, $forms[0]) || str_contains($string, $forms[1]) || str_contains($string, $forms[2]);
    }
}
