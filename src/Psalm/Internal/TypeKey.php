<?php

declare(strict_types=1);

namespace Psalm\Internal;

use Psalm\Type\Atomic;
use Psalm\Type\Atomic\TTypeVariable;
use Psalm\Type\RecursiveUnion;
use Psalm\Type\Union;
use UnitEnum;
use WeakMap;

use function hash;
use function is_array;
use function is_object;
use function is_string;
use function spl_object_id;
use function strlen;

/** Everything a type is made of, but the data flow, as a string */
final class TypeKey
{
    public static ?WeakMap $keys = null;

    public static ?WeakMap $with_nodes = null;

    /** @var array<class-string, int> */
    private static array $classes = [];

    public static array $refused = [];

    /** Null if it may not be kept. A '~' starts the key of a type that holds data flow */
    public static function ofAtomic(Atomic $atomic): ?string
    {
        self::$keys ??= new WeakMap();
        $key = self::$keys[$atomic] ?? null;
        if ($key !== null) {
            return $key === '' ? null : $key;
        }
        $nodes = false;
        $class = $atomic::class;
        $key = (string) (self::$classes[$class] ??= count(self::$classes)) . ':';
        if ($atomic instanceof TTypeVariable) {
            $key = null;
        } else {
            foreach ((array) $atomic as $name => $value) {
                if ($name === 'offset_start' || $name === 'offset_end' || $name === 'text' || $value === null || $value === false || $value === []) {
                    continue;
                }
                $part = self::ofValue($value);
                if ($part === null) {
                    self::$refused[$class . '::' . $name] = (self::$refused[$class . '::' . $name] ?? 0) + 1;
                    $key = null;
                    break;
                }
                if ($part[0] === '~') {
                    $nodes = true;
                    $part = substr($part, 1);
                }
                $key .= $name . '=' . $part . ';';
            }
        }
        if ($key !== null) {
            if (strlen($key) > 64) {
                $key = '#' . hash('xxh128', $key, true);
            }
            if ($nodes) {
                $key = '~' . $key;
            }
        }
        self::$keys[$atomic] = $key ?? '';
        return $key;
    }

    public static function ofUnion(Union $union, bool $inner = true): ?string
    {
        if ($union instanceof RecursiveUnion || $union->initialized_class !== null || $union->int_mask_bits !== null) {
            return null;
        }
        $key = $union->flags . '(';
        $nodes = $inner && $union->parent_nodes !== [];
        foreach ($union->types as $type) {
            $part = self::ofAtomic($type);
            if ($part === null) {
                return null;
            }
            if ($part[0] === '~') {
                $nodes = true;
            }
            $key .= $part . '|';
        }
        return $nodes ? '~' . $key . ')' : $key . ')';
    }

    private static function ofValue(mixed $value): ?string
    {
        if ($value === true) {
            return 't';
        }
        if (is_string($value)) {
            return strlen($value) . '"' . $value;
        }
        if (is_array($value)) {
            $nodes = false;
            $key = '[';
            foreach ($value as $name => $item) {
                $part = self::ofValue($item);
                if ($part === null) {
                    return null;
                }
                if ($part[0] === '~') {
                    $nodes = true;
                }
                $key .= (is_string($name) ? strlen($name) . '"' . $name : $name) . '>' . $part . ',';
            }
            return $nodes ? '~' . $key . ']' : $key . ']';
        }
        if (is_object($value)) {
            return $value instanceof Union
                ? self::ofUnion($value)
                : ($value instanceof Atomic ? self::ofAtomic($value) : ($value instanceof UnitEnum ? 'e' . spl_object_id($value) : null));
        }
        return $value === null ? 'n' : ($value === false ? 'f' : (string) $value);
    }
}
