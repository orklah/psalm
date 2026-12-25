<?php

declare(strict_types=1);

namespace Psalm\Internal\TypeVisitor;

use Override;
use Psalm\Codebase;
use Psalm\Internal\Type\Comparator\TypeComparisonResult;
use Psalm\Internal\Type\Comparator\UnionTypeComparator;
use Psalm\Type;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\MutableTypeVisitor;
use Psalm\Type\TypeNode;
use Psalm\Type\Union;

/**
 * Replaces the types that name a class Psalm does not know by mixed: what the class extends and implements is unknown
 *
 * @internal
 */
final class UnknownClassReplacer extends MutableTypeVisitor
{
    private bool $has_replaced = false;

    /**
     * @psalm-mutation-free
     */
    public function __construct(
        private readonly Codebase $codebase,
    ) {
    }

    /**
     * Whether a value that does not fit the expected type could fit it, depending on what its unknown classes are
     */
    public static function canFit(Codebase $codebase, Union $value_type, Union $expected_type): bool
    {
        $visitor = new self($codebase);
        $visitor->traverse($value_type);
        $visitor->traverse($expected_type);

        if (!$visitor->has_replaced) {
            return false;
        }

        $result = new TypeComparisonResult();

        return UnionTypeComparator::isContainedBy($codebase, $value_type, $expected_type, true, true, $result)
            || $result->type_coerced;
    }

    #[Override]
    protected function enterNode(TypeNode &$type): ?int
    {
        if (!$type instanceof Union) {
            return null;
        }

        foreach ($type->getAtomicTypes() as $atomic_type) {
            if ($atomic_type instanceof TNamedObject && $this->namesUnknownClass($atomic_type)) {
                $type = Type::getMixed()->setProperties(['possibly_undefined' => $type->possibly_undefined]);
                $this->has_replaced = true;

                return self::DONT_TRAVERSE_CHILDREN;
            }
        }

        return null;
    }

    private function namesUnknownClass(TNamedObject $type): bool
    {
        if (!$this->codebase->classOrInterfaceOrEnumExists($type->value)) {
            return true;
        }

        foreach ($type->extra_types as $extra_type) {
            if ($extra_type instanceof TNamedObject && $this->namesUnknownClass($extra_type)) {
                return true;
            }
        }

        return false;
    }
}
