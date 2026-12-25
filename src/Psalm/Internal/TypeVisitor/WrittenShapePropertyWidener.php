<?php

declare(strict_types=1);

namespace Psalm\Internal\TypeVisitor;

use Override;
use Psalm\Codebase;
use Psalm\Internal\Type\Comparator\UnionTypeComparator;
use Psalm\Type;
use Psalm\Type\Atomic;
use Psalm\Type\Atomic\TCallable;
use Psalm\Type\Atomic\TClosure;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TObjectWithProperties;
use Psalm\Type\MutableTypeVisitor;
use Psalm\Type\TypeNode;
use Psalm\Type\Union;

use function array_any;
use function array_diff_key;
use function count;

/**
 * Adds the type written to a property of an object that `(object) [...]` gave to the shapes that may be of the same
 * object
 *
 * @internal
 */
final class WrittenShapePropertyWidener extends MutableTypeVisitor
{
    public function __construct(
        private readonly Codebase $codebase,
        private readonly TObjectWithProperties $written_shape,
        private readonly string $property_name,
        private readonly Union $written_type,
    ) {
    }

    /**
     * The shape `(object) [...]` gave, if it has the property
     *
     * @psalm-capabilities read-props
     */
    public static function getCreationShape(
        Codebase $codebase,
        Union $object_type,
        string $property_name,
    ): ?TObjectWithProperties {
        foreach ($object_type->getAtomicTypes() as $atomic) {
            if ($atomic instanceof TObjectWithProperties
                && isset($atomic->properties[$property_name])
                && self::isCreationShape($codebase, $atomic, $property_name)
            ) {
                return $atomic;
            }
        }

        return null;
    }

    /** @psalm-capabilities read-props */
    private static function isCreationShape(
        Codebase $codebase,
        TObjectWithProperties $shape,
        string $property_name,
    ): bool {
        return array_any(
            $shape->getIntersectionTypes(),
            static fn(Atomic $type): bool => $type instanceof TNamedObject
                && $codebase->classlikes->isUniversalObjectCrate($type->value, $property_name),
        );
    }

    #[Override]
    protected function enterNode(TypeNode &$type): ?int
    {
        // what a callable takes and returns is no value it holds
        if ($type instanceof TClosure || $type instanceof TCallable) {
            return self::DONT_TRAVERSE_CHILDREN;
        }

        if (!$type instanceof TObjectWithProperties || !$this->mayBeTheWrittenObject($type)) {
            return null;
        }

        $properties = $type->properties;
        $properties[$this->property_name] = Type::combineUnionTypes(
            $properties[$this->property_name],
            $this->written_type,
            $this->codebase,
        );
        $type = $type->setProperties($properties);

        return self::DONT_TRAVERSE_CHILDREN;
    }

    private function mayBeTheWrittenObject(TObjectWithProperties $shape): bool
    {
        return isset($shape->properties[$this->property_name])
            && count($shape->properties) === count($this->written_shape->properties)
            && array_diff_key($shape->properties, $this->written_shape->properties) === []
            && self::isCreationShape($this->codebase, $shape, $this->property_name)
            && UnionTypeComparator::canExpressionTypesBeIdentical(
                $this->codebase,
                $shape->properties[$this->property_name],
                $this->written_shape->properties[$this->property_name],
            );
    }
}
