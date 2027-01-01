<?php

declare(strict_types=1);

namespace Psalm\Internal\Type;

use Psalm\Storage\Assertion;
use Psalm\Type\Atomic;
use Psalm\Type\Atomic\TLiteralInt;
use Psalm\Type\Atomic\TLiteralString;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TTypeVariable;
use Psalm\Type\RecursiveUnion;
use Psalm\Type\Union;
use UnitEnum;

use function crc32;
use function dechex;
use function hash;
use function is_array;
use function is_float;
use function is_int;
use function is_string;
use function serialize;
use function strlen;

/**
 * What a type is made of, as a string: types with the same key are the same but for the objects that hold them, and
 * for where a docblock writes them. The memos of the operations on types use it.
 *
 * The key of a type whose parts (the items of an array, the arguments of a class) hold data flow starts with `~`, as
 * it doesn't tell which one.
 *
 * @internal
 */
final class TypeKey
{
    /** The key of a type that can't have one */
    public const NONE = '';

    private const MAX_LENGTH = 48;

    /** What says nothing of the type, or is the key itself */
    private const IGNORED = [
        'checked' => true,
        'offset_start' => true,
        'offset_end' => true,
        'text' => true,
        'memo_key' => true,
    ];

    /** @var array<class-string<Atomic>, string> */
    private static array $class_keys = [];

    /**
     * The key of the types of a union, and of its flags, but not of its own data flow
     */
    public static function ofUnion(Union $union): string
    {
        if ($union->initialized_class !== null || $union->int_mask_bits !== null || $union instanceof RecursiveUnion) {
            return self::NONE;
        }

        $key = $union->memo_key ??= self::ofAtomics($union->types);

        return $key === self::NONE ? $key : $key . ($union->flags & ~Union::FLAGS_OF_TYPES);
    }

    /**
     * @param array<Atomic> $types
     */
    public static function ofAtomics(array $types): string
    {
        $key = '';
        $holds_flow = false;

        foreach ($types as $type) {
            $part = $type->memo_key ??= self::ofAtomic($type);

            if ($part === self::NONE) {
                return self::NONE;
            }

            $holds_flow = $holds_flow || $part[0] === '~';
            $key .= $part . '|';
        }

        return self::shorten($key, $holds_flow);
    }

    /**
     * Whether two types, assertions or arrays of them are equal as `==` says, which also compares the kept keys
     */
    public static function areEqual(mixed $a, mixed $b): bool
    {
        self::keepKeys($a);
        self::keepKeys($b);

        /** @psalm-suppress LooseEqualityComparison compares the values of objects */
        return $a == $b;
    }

    private static function keepKeys(mixed $value): void
    {
        if ($value instanceof Union) {
            self::ofUnion($value);
        } elseif ($value instanceof Atomic) {
            $value->memo_key ??= self::ofAtomic($value);
        } elseif (is_array($value) || $value instanceof Assertion) {
            /** @psalm-suppress MixedAssignment */
            foreach ((array) $value as $part) {
                self::keepKeys($part);
            }
        }
    }

    private static function ofAtomic(Atomic $type): string
    {
        $class = $type::class;
        $key = (self::$class_keys[$class] ??= dechex(crc32($class)))
            . ($type->from_docblock ? '!' : '')
            . ($type->from_type_variable ? '?' : '');

        if ($class === TLiteralInt::class) {
            /** @var TLiteralInt $type */
            return $key . '=' . $type->value;
        }

        if ($class === TLiteralString::class) {
            /** @var TLiteralString $type */
            return self::shorten($key . ($type->is_php_binary ? '=b:' : '=:') . $type->value, false);
        }

        if ($class === TNamedObject::class) {
            /** @var TNamedObject $type */
            if ($type->extra_types === []
                && !$type->is_static
                && !$type->is_static_resolved
                && !$type->definite_class
                && !$type->from_checked_offset
                && !$type->from_mixed
                && !$type->scalar
                && !$type->imported_constant
            ) {
                return self::shorten($key . '=' . $type->value, false);
            }
        } elseif ($type instanceof TTypeVariable) {
            // its bounds change
            return self::NONE;
        }

        $holds_flow = false;

        /** @psalm-suppress MixedAssignment */
        foreach ((array) $type as $name => $value) {
            if ($value === null
                || $value === false
                || $value === []
                || isset(self::IGNORED[$name])
                || $name === 'from_docblock'
                || $name === 'from_type_variable'
            ) {
                continue;
            }

            $part = self::ofValue($value);

            if ($part === self::NONE) {
                return self::NONE;
            }

            $holds_flow = $holds_flow || $part[0] === '~';
            $key .= ';' . $name . '=' . $part;
        }

        return self::shorten($key, $holds_flow);
    }

    private static function ofValue(mixed $value): string
    {
        if ($value instanceof Union) {
            $key = self::ofUnion($value);

            return $key !== self::NONE && $value->parent_nodes !== [] && $key[0] !== '~' ? '~' . $key : $key;
        }

        if ($value instanceof Atomic) {
            return $value->memo_key ??= self::ofAtomic($value);
        }

        if (is_string($value)) {
            return 's' . strlen($value) . ':' . $value;
        }

        if (is_array($value)) {
            $key = '[';
            $holds_flow = false;

            /** @psalm-suppress MixedAssignment */
            foreach ($value as $name => $item) {
                $part = self::ofValue($item);

                if ($part === self::NONE) {
                    return self::NONE;
                }

                $holds_flow = $holds_flow || $part[0] === '~';
                $key .= (is_int($name) ? $name : 's' . strlen($name) . ':' . $name) . '>' . $part . ',';
            }

            return ($holds_flow ? '~' : '') . $key . ']';
        }

        return match (true) {
            is_int($value) => 'i' . $value,
            $value === true => 't',
            $value === false => 'f',
            $value === null => 'n',
            is_float($value) => 'd' . hash('xxh3', serialize($value)),
            $value instanceof UnitEnum => 'e' . $value->name,
            default => self::NONE,
        };
    }

    private static function shorten(string $key, bool $holds_flow): string
    {
        if (strlen($key) > self::MAX_LENGTH) {
            $key = '#' . hash('xxh128', $key, true);
        }

        return $holds_flow ? '~' . $key : $key;
    }
}
