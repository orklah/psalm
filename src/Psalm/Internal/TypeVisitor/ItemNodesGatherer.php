<?php

declare(strict_types=1);

namespace Psalm\Internal\TypeVisitor;

use Override;
use Psalm\CodeLocation;
use Psalm\Internal\Codebase\DataFlowGraph;
use Psalm\Internal\DataFlow\DataFlowNode;
use Psalm\Type\MutableTypeVisitor;
use Psalm\Type\TypeNode;
use Psalm\Type\Union;

use function array_keys;
use function count;
use function hash;
use function implode;

/**
 * Makes the data flow nodes of the items of an array flow into a single one where there are many: the type of the
 * items has those of every value written, and each write to the array makes a new type
 *
 * @internal
 */
final class ItemNodesGatherer extends MutableTypeVisitor
{
    private const MAX_NODES = 16;

    public function __construct(
        private readonly DataFlowGraph $graph,
        private readonly CodeLocation $location,
    ) {
    }

    #[Override]
    protected function enterNode(TypeNode &$type): ?int
    {
        if ($type instanceof Union && count($type->parent_nodes) > self::MAX_NODES) {
            $node = DataFlowNode::getForAssignment(
                'array items ' . hash('xxh128', implode("\n", array_keys($type->parent_nodes))),
                $this->location,
                label: 'array items',
            );
            $this->graph->addNode($node);

            foreach ($type->parent_nodes as $parent_node) {
                $this->graph->addPath($parent_node, $node, '=');
            }

            $type = $type->setParentNodes([$node->id => $node]);
        }

        return null;
    }
}
