<?php

declare(strict_types=1);

namespace Psalm\Internal\Parser;

use LogicException;
use PhpParser\Node;
use PhpParser\NodeVisitor;

use function array_splice;
use function count;
use function get_debug_type;
use function is_array;
use function is_object;

/**
 * Does what PhpParser\NodeTraverser does, for one visitor that has nothing to do for the names and the identifiers,
 * except for those with a comment when $visits_commented_names is true
 *
 * @internal
 */
final class NodeWalker
{
    private bool $stopped = false;

    public function __construct(
        private readonly NodeVisitor $visitor,
        private readonly bool $visits_commented_names = false,
    ) {
    }

    /**
     * @param array<Node> $nodes
     * @return array<Node>
     */
    public function traverse(array $nodes): array
    {
        $this->stopped = false;
        $nodes = $this->visitor->beforeTraverse($nodes) ?? $nodes;
        $nodes = $this->walkArray($nodes);

        return $this->visitor->afterTraverse($nodes) ?? $nodes;
    }

    private function walkChildren(Node $node): void
    {
        foreach (NodeChildren::$names[$node::class] ?? NodeChildren::getNames($node) as $name) {
            /** @var mixed */
            $child = $node->$name;

            if (is_object($child)) {
                if (isset(NodeChildren::NAMES[$child::class])
                    && (!$this->visits_commented_names || $child->getAttribute('comments') === null)
                ) {
                    continue;
                }

                /** @var Node $child */
                $result = $this->visitor->enterNode($child);
                $walks_children = true;
                $leaves = true;
                if ($result !== null) {
                    if ($result instanceof Node) {
                        $node->$name = $child = $result;
                    } elseif ($result === NodeVisitor::DONT_TRAVERSE_CHILDREN) {
                        $walks_children = false;
                    } elseif ($result === NodeVisitor::DONT_TRAVERSE_CURRENT_AND_CHILDREN) {
                        // php-parser leaves the node for the visitors that entered it: this one did
                        $walks_children = false;
                    } elseif ($result === NodeVisitor::STOP_TRAVERSAL) {
                        $this->stopped = true;

                        return;
                    } elseif ($result === NodeVisitor::REPLACE_WITH_NULL) {
                        $node->$name = null;
                        $walks_children = false;
                        $leaves = false;
                    } else {
                        throw new LogicException('Unexpected ' . get_debug_type($result) . ' from enterNode()');
                    }
                }

                if ($walks_children) {
                    $this->walkChildren($child);
                    if ($this->stopped) {
                        return;
                    }
                }

                $result = $leaves ? $this->visitor->leaveNode($child) : null;
                if ($result !== null) {
                    if ($result instanceof Node) {
                        $node->$name = $result;
                    } elseif ($result === NodeVisitor::STOP_TRAVERSAL) {
                        $this->stopped = true;

                        return;
                    } elseif ($result === NodeVisitor::REPLACE_WITH_NULL) {
                        $node->$name = null;
                    } else {
                        throw new LogicException('Unexpected ' . get_debug_type($result) . ' from leaveNode()');
                    }
                }
            } elseif (is_array($child) && $child !== []) {
                /** @var array<Node> $child */
                $walked = $this->walkArray($child);
                if ($walked !== $child) {
                    $node->$name = $walked;
                }

                if ($this->stopped) {
                    return;
                }
            }
        }
    }

    /**
     * @param array<Node> $nodes
     * @return array<Node>
     */
    private function walkArray(array $nodes): array
    {
        $replaced = [];
        foreach ($nodes as $i => $node) {
            if (!is_object($node)
                || (isset(NodeChildren::NAMES[$node::class])
                    && (!$this->visits_commented_names || $node->getAttribute('comments') === null))
            ) {
                continue;
            }

            $result = $this->visitor->enterNode($node);
            $walks_children = true;
            if ($result !== null) {
                if ($result instanceof Node) {
                    $nodes[$i] = $node = $result;
                } elseif (is_array($result)) {
                    $replaced[] = [$i, $result];

                    continue;
                } elseif ($result === NodeVisitor::REMOVE_NODE) {
                    $replaced[] = [$i, []];

                    continue;
                } elseif ($result === NodeVisitor::DONT_TRAVERSE_CHILDREN
                    || $result === NodeVisitor::DONT_TRAVERSE_CURRENT_AND_CHILDREN
                ) {
                    $walks_children = false;
                } elseif ($result === NodeVisitor::STOP_TRAVERSAL) {
                    $this->stopped = true;

                    break;
                } else {
                    throw new LogicException('Unexpected ' . get_debug_type($result) . ' from enterNode()');
                }
            }

            if ($walks_children) {
                $this->walkChildren($node);
                if ($this->stopped) {
                    break;
                }
            }

            $result = $this->visitor->leaveNode($node);
            if ($result !== null) {
                if ($result instanceof Node) {
                    $nodes[$i] = $result;
                } elseif (is_array($result)) {
                    $replaced[] = [$i, $result];
                } elseif ($result === NodeVisitor::REMOVE_NODE) {
                    $replaced[] = [$i, []];
                } elseif ($result === NodeVisitor::STOP_TRAVERSAL) {
                    $this->stopped = true;

                    break;
                } else {
                    throw new LogicException('Unexpected ' . get_debug_type($result) . ' from leaveNode()');
                }
            }
        }

        for ($i = count($replaced) - 1; $i >= 0; $i--) {
            array_splice($nodes, (int) $replaced[$i][0], 1, $replaced[$i][1]);
        }

        return $nodes;
    }
}
