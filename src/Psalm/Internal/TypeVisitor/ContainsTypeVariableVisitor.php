<?php

declare(strict_types=1);

namespace Psalm\Internal\TypeVisitor;

use Override;
use Psalm\Type\Atomic\TTypeVariable;
use Psalm\Type\RecursiveUnion;
use Psalm\Type\TypeNode;
use Psalm\Type\Union;

/**
 * @internal
 */
final class ContainsTypeVariableVisitor extends TypeFinder
{
    /**
     * @param string|null $name the variable to look for, any variable when null
     * @psalm-mutation-free
     */
    public function __construct(private readonly ?string $name = null)
    {
    }

    /**
     * @psalm-capabilities read-props
     */
    #[Override]
    protected function enterNode(TypeNode $type): ?int
    {
        if ($type instanceof TTypeVariable && ($this->name === null || $type->name === $this->name)) {
            return self::STOP_TRAVERSAL;
        }

        if ($this->name === null && $type instanceof Union && !$type instanceof RecursiveUnion) {
            return $type->holdsTypeVariable() ? self::STOP_TRAVERSAL : self::DONT_TRAVERSE_CHILDREN;
        }

        return null;
    }
}
