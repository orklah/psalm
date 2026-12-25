<?php

declare(strict_types=1);

namespace Psalm\Internal\Type;

use Psalm\Type\Atomic\TGenericObject;
use Psalm\Type\Atomic\TTypeVariable;
use Psalm\Type\Union;

use function array_all;
use function array_any;
use function count;

/**
 * @internal
 */
final class EmptyObjects
{
    /**
     * Where two paths meet, an object built from nothing (`new Collection`) that nothing has been added to since says
     * nothing more, like `never`, if the type arguments of another object of the same class are set. Those still open
     * to widening say what both objects are given later.
     *
     * @psalm-mutation-free
     */
    public static function withoutThoseOfAKnownClass(Union $type): Union
    {
        $atomic_types = $type->getAtomicTypes();

        if (count($atomic_types) < 2) {
            return $type;
        }

        $known_classes = [];

        foreach ($atomic_types as $atomic_type) {
            if ($atomic_type instanceof TGenericObject
                && !array_any(
                    $atomic_type->type_params,
                    static fn(Union $type_param): bool => self::getTypeVariable($type_param) !== null,
                )
            ) {
                $known_classes[$atomic_type->value] = true;
            }
        }

        if ($known_classes === []) {
            return $type;
        }

        $kept_types = [];

        foreach ($atomic_types as $atomic_type) {
            if (!$atomic_type instanceof TGenericObject
                || !isset($known_classes[$atomic_type->value])
                || !self::isEmpty($atomic_type)
            ) {
                $kept_types[] = $atomic_type;
            }
        }

        return $kept_types !== [] && count($kept_types) < count($atomic_types) ? $type->setTypes($kept_types) : $type;
    }

    /**
     * @psalm-mutation-free
     */
    private static function isEmpty(TGenericObject $type): bool
    {
        return $type->extra_types === []
            && array_all(
                $type->type_params,
                static fn(Union $type_param): bool => self::getTypeVariable($type_param)?->isNeverBound() === true,
            );
    }

    /**
     * @psalm-mutation-free
     */
    private static function getTypeVariable(Union $type): ?TTypeVariable
    {
        $atomic_type = $type->isSingleAtomic() ? $type->getSingleAtomic() : null;

        return $atomic_type instanceof TTypeVariable ? $atomic_type : null;
    }
}
