<?php

declare(strict_types=1);

namespace Psalm\Internal\TypeVisitor;

use Override;
use Psalm\Type\Atomic\TTypeVariable;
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

        // a union that was not asked yet is visited here: a visitor of its own would unfold the recursive unions endlessly
        if ($this->name === null && $type instanceof Union) {
            return match ($type->getKnownTypeVariableUse()) {
                true => self::STOP_TRAVERSAL,
                false => self::DONT_TRAVERSE_CHILDREN,
                null => null,
            };
        }

        return null;
    }
}
