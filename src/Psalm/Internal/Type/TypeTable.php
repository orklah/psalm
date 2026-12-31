<?php

declare(strict_types=1);

namespace Psalm\Internal\Type;

use Psalm\Internal\Type\Comparator\TypeComparisonResult;
use Psalm\Storage\Assertion;
use Psalm\Storage\FunctionLikeParameter;
use Psalm\Type\Atomic;
use Psalm\Type\Atomic\TClosure;
use Psalm\Type\Atomic\TTypeVariable;
use Psalm\Type\RecursiveUnion;
use Psalm\Type\Union;

use function array_keys;
use function count;
use function hash;
use function is_array;
use function is_bool;
use function is_int;
use function is_object;
use function is_string;
use function serialize;
use function spl_object_id;
use function strlen;
use function strrpos;
use function substr;

/**
 * Gives one number to all the types that are the same, so that what was computed for a type is found again for the
 * others without comparing or printing them.
 *
 * Two unions of the same number have the same atomic types, in the same order, and the same flags. They may have
 * different data-flow nodes, but the types inside them have the same nodes. The numbers are given when they are first
 * asked for, and kept in Union::$type_number and Atomic::$type_number: 0 means not asked yet, NONE that the type has
 * none, as it may change (a type variable) or depends on what is being unfolded (a recursive alias).
 *
 * @internal
 */
final class TypeTable
{
    public const NONE = -1;

    /** Two numbers make one key of this size: `$a << BITS | $b` */
    public const BITS = 31;

    private const MAX_CONTENT_LENGTH = 100;

    /**
     * What they are made of => their numbers. A number is never given again to something else, even after clear().
     *
     * @var array<string, positive-int>
     */
    private static array $numbers = [];

    /**
     * The flags and the number of the only atomic type of a union => its number
     *
     * @var array<int, positive-int>
     */
    private static array $singles = [];

    /** @var non-negative-int */
    private static int $last = 0;

    /**
     * The class of an object => the keys of `(array) $object` that are part of the type
     *
     * @var array<class-string, list<string>>
     */
    private static array $keys = [];

    /**
     * The objects the contents name by their ids, kept so that no other object gets them
     *
     * @var array<int, object>
     */
    private static array $held = [];

    /** Whether something without a number was met in the atomic type being numbered */
    private static bool $has_none = false;

    /**
     * What doesn't change what a type is: where it was written, and what is computed from the rest
     */
    private const LEFT_OUT = [
        'type_number' => true,
        'checked' => true,
        'offset_start' => true,
        'offset_end' => true,
        'text' => true,
        'projections' => true,
        // in the first part of the content
        'from_docblock' => true,
        'from_type_variable' => true,
    ];

    /**
     * Whether types get numbers: not while files are scanned and classes populated, as types still change then
     */
    public static bool $is_ready = false;

    /**
     * What combinations, comparisons and expansions gave, see their users
     *
     * @var array<int, array<int, Union>>
     */
    public static array $combined = [];

    /** @var array<string, Union> */
    public static array $combined_atomics = [];

    /** @var array<int, array<int, bool>> */
    public static array $contained = [];

    /** @var array<int, array<int, array{bool, TypeComparisonResult}>> */
    public static array $contained_results = [];

    /** @var array<string, array<int, Union|true>> */
    public static array $expanded = [];

    /** @var array<string, array<int, array{Union|true, bool, int}>> */
    public static array $reconciled = [];

    /**
     * Forgets the results: they depend on the classes and functions known
     *
     * @psalm-capabilities write-globals
     */
    public static function forgetResults(): void
    {
        self::$combined = [];
        self::$combined_atomics = [];
        self::$contained = [];
        self::$contained_results = [];
        self::$expanded = [];
        self::$reconciled = [];
    }

    /**
     * @psalm-capabilities write-globals
     */
    public static function clearCache(): void
    {
        self::forgetResults();
        self::$is_ready = false;
        self::$numbers = [];
        self::$singles = [];
        self::$held = [];
    }

    public static function ofUnion(Union $union): int
    {
        if ($union->type_number !== 0) {
            return $union->type_number;
        }

        if ($union instanceof RecursiveUnion) {
            return $union->type_number = self::NONE;
        }

        $flags = $union->flags & ~Union::CHECKED;
        $atomics = $union->getAtomicTypes();
        $content = '';
        $number = 0;

        foreach ($atomics as $atomic) {
            $number = $atomic->type_number;

            if ($number === 0) {
                $number = self::ofAtomic($atomic);
            }

            if ($number < 0) {
                return $union->type_number = self::NONE;
            }

            $content .= ',' . $number;
        }

        if ($union->int_mask_bits !== null || $union->initialized_class !== null) {
            $content .= '/' . ($union->int_mask_bits ?? '') . '/' . ($union->initialized_class ?? '');
        } elseif (count($atomics) === 1) {
            return $union->type_number = self::$singles[$flags << self::BITS | $number] ??= ++self::$last;
        }

        return $union->type_number = self::getNumber($flags . $content);
    }

    public static function ofAtomic(Atomic $atomic): int
    {
        if ($atomic->type_number !== 0) {
            return $atomic->type_number;
        }

        // the parameters of a closure change when it is analysed again for another call
        if ($atomic instanceof TTypeVariable || ($atomic instanceof TClosure && $atomic->params)) {
            return $atomic->type_number = self::NONE;
        }

        $content = self::getContentWithoutNone($atomic);

        return $atomic->type_number = $content === null
            ? self::NONE
            : self::getNumber(
                $atomic::class . ($atomic->from_docblock ? '+' : '-') . ($atomic->from_type_variable ? '+' : '-')
                    . $content,
            );
    }

    public static function ofAssertion(Assertion $assertion): int
    {
        if ($assertion->type_number !== 0) {
            return $assertion->type_number;
        }

        $content = self::getContentWithoutNone($assertion);

        return $assertion->type_number = $content === null
            ? self::NONE
            : self::getNumber($assertion::class . '!' . $content);
    }

    /**
     * What tells the templates of a class or function apart, null if they have no number
     *
     * @param array<string, array<string, Union>> $template_type_map
     */
    public static function getContentOfTemplates(array $template_type_map): ?string
    {
        $had_none = self::$has_none;
        self::$has_none = false;
        $content = self::getContentOfValue($template_type_map);
        $has_none = self::$has_none;
        self::$has_none = $had_none;

        return $has_none ? null : $content;
    }

    /**
     * Null if it holds something without a number
     */
    private static function getContentWithoutNone(object $object): ?string
    {
        $had_none = self::$has_none;
        self::$has_none = false;
        $content = self::getContent($object);
        $has_none = self::$has_none;
        self::$has_none = $had_none;

        return $has_none ? null : $content;
    }

    /**
     * @return positive-int
     */
    private static function getNumber(string $content): int
    {
        if (strlen($content) > self::MAX_CONTENT_LENGTH) {
            $content = hash('xxh128', $content, true);
        }

        return self::$numbers[$content] ??= ++self::$last;
    }

    private static function getContent(object $object): string
    {
        $properties = (array) $object;
        $content = '';

        foreach (self::$keys[$object::class] ??= self::findKeys($properties) as $key) {
            $value = $properties[$key];

            $content .= match (true) {
                $value === null => ';',
                is_string($value) => ';' . strlen($value) . ':' . $value,
                $value === false => ';f',
                $value === [] => ';[]',
                default => ';' . self::getContentOfValue($value),
            };
        }

        return $content;
    }

    /**
     * @param array<string, mixed> $properties
     * @return list<string>
     */
    private static function findKeys(array $properties): array
    {
        $keys = [];

        foreach (array_keys($properties) as $key) {
            // the key of a private property starts with its class
            $end = strrpos($key, "\0");

            if (!isset(self::LEFT_OUT[$end === false ? $key : substr($key, $end + 1)])) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    private static function getContentOfValue(mixed $value): string
    {
        if ($value instanceof Union) {
            $number = $value->type_number ?: self::ofUnion($value);

            if ($number < 0) {
                self::$has_none = true;
            }

            $content = 'u' . $number;

            // the types inside a type keep their nodes in what is made of it
            if ($value->parent_nodes !== []) {
                foreach ($value->parent_nodes as $id => $_) {
                    $content .= '<' . strlen($id) . ':' . $id;
                }
            }

            return $content;
        }

        if ($value instanceof Atomic) {
            $number = $value->type_number ?: self::ofAtomic($value);

            if ($number < 0) {
                self::$has_none = true;
            }

            return 'a' . $number;
        }

        if (is_string($value)) {
            return strlen($value) . ':' . $value;
        }

        if (is_int($value)) {
            return 'i' . $value;
        }

        if (is_bool($value)) {
            return $value ? 't' : 'f';
        }

        if ($value === null) {
            return 'n';
        }

        if (is_array($value)) {
            $content = '[';

            foreach ($value as $key => $item) {
                $content .= (is_int($key) ? $key : strlen($key) . ':' . $key) . '=' . self::getContentOfValue($item) . ',';
            }

            return $content . ']';
        }

        if ($value instanceof FunctionLikeParameter) {
            return 'p' . self::getContent($value);
        }

        if ($value instanceof Assertion) {
            $number = self::ofAssertion($value);

            if ($number < 0) {
                self::$has_none = true;
            }

            return 'c' . $number;
        }

        if ($value instanceof TypeVariableBounds) {
            self::$has_none = true;

            return '';
        }

        if (is_object($value)) {
            $id = spl_object_id($value);
            self::$held[$id] = $value;

            return 'o' . $id;
        }

        return serialize($value);
    }
}
