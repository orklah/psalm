<?php

declare(strict_types=1);

namespace Psalm\Type;

/**
 * @api
 */
interface TypeNode
{
    /**
     * @param TypeVisitor[_] $visitor
     * @internal Should only be used by the TypeVisitor
     * @psalm-capabilities read-props
     */
    public function visit(TypeVisitor $visitor): bool;

    /**
     * @param static $node
     * @param-out static $node
     * @internal Should only be used by the MutableTypeVisitor
     */
    public static function visitMutable(MutableTypeVisitor $visitor, &$node, bool $cloned): bool;
}
