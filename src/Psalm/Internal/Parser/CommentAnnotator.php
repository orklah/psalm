<?php

declare(strict_types=1);

namespace Psalm\Internal\Parser;

use PhpParser\Comment;
use PhpParser\Node;
use PhpParser\Token;

use function array_reverse;
use function is_array;
use function is_object;

use const PHP_INT_MAX;
use const T_COMMENT;
use const T_DOC_COMMENT;
use const T_WHITESPACE;

/**
 * Does the work of PhpParser\NodeVisitor\CommentAnnotatingVisitor, from the positions of the comments the parser met
 *
 * @internal
 */
final class CommentAnnotator
{
    /** The position of the last node entered or left */
    private int $position = 0;

    private int $next = 0;

    /** The position of the next comment, that of no token when there is none left */
    private int $next_position;

    /**
     * @param array<int, Token> $tokens
     * @param non-empty-list<int> $comment_positions
     */
    public function __construct(private readonly array $tokens, private readonly array $comment_positions)
    {
        $this->next_position = $comment_positions[0];
    }

    /**
     * @param array<Node|null> $nodes
     */
    public function annotate(array $nodes): void
    {
        foreach ($nodes as $node) {
            // the names of the nodes in strings: `$node->props` holds nodes only
            if (!is_object($node)) {
                continue;
            }

            $this->annotateNode($node);
            if ($this->next_position === PHP_INT_MAX) {
                return;
            }
        }
    }

    private function annotateNode(Node $node): void
    {
        $attributes = $node->getAttributes();
        $previous = $this->position;
        /** @var int */
        $position = $attributes['startTokenPos'];
        $this->position = $position;
        if ($this->next_position > $previous && $this->next_position < $position) {
            $this->addComments($node, $previous, $position);
        }

        /** @var int */
        $end = $attributes['endTokenPos'];
        if ($this->next_position > $end) {
            $this->position = $end;

            return;
        }

        if (isset(NodeChildren::LEAVES[$node::class])) {
            return;
        }

        foreach (NodeChildren::$names[$node::class] ?? NodeChildren::getNames($node) as $name) {
            /** @var mixed */
            $child = $node->$name;
            if (is_array($child)) {
                $this->annotate($child);
            } elseif ($child instanceof Node) {
                $this->annotateNode($child);
            } else {
                continue;
            }

            if ($this->next_position === PHP_INT_MAX) {
                return;
            }
        }
    }

    private function addComments(Node $node, int $previous, int $position): void
    {
        $comments = [];
        for ($i = $position - 1; $i >= $previous; $i--) {
            $token = $this->tokens[$i];
            if ($token->id === T_DOC_COMMENT) {
                $comments[] = new Comment\Doc(
                    $token->text,
                    $token->line,
                    $token->pos,
                    $i,
                    $token->getEndLine(),
                    $token->getEndPos() - 1,
                    $i,
                );
            } elseif ($token->id === T_COMMENT) {
                $comments[] = new Comment(
                    $token->text,
                    $token->line,
                    $token->pos,
                    $i,
                    $token->getEndLine(),
                    $token->getEndPos() - 1,
                    $i,
                );
            } elseif ($token->id !== T_WHITESPACE) {
                break;
            }
        }

        if ($comments !== []) {
            $node->setAttribute('comments', array_reverse($comments));
        }

        do {
            $this->next_position = $this->comment_positions[++$this->next] ?? PHP_INT_MAX;
        } while ($this->next_position < $position);
    }
}
