<?php

declare(strict_types=1);

namespace Psalm\Internal\PhpVisitor;

use Closure;
use Override;
use PhpParser;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt;

use function array_any;
use function array_filter;
use function is_string;

/**
 * Whether a body only ever assigns `$this` to a variable, as `$result = parent::save();` does where the parent
 * returns `$this`. A write that is no plain assignment gives an unknown value.
 *
 * @internal
 */
final class ThisVariableVisitor extends PhpParser\NodeVisitorAbstract
{
    private bool $is_assigned = false;

    private bool $holds_only_this = true;

    /**
     * @param Closure(Expr): bool $is_this
     */
    private function __construct(
        private readonly string $var_name,
        private readonly Closure $is_this,
    ) {
    }

    /**
     * @param Closure(Expr): bool $is_this tells which assigned expressions are `$this`
     */
    public static function holdsOnlyThis(
        PhpParser\Node\FunctionLike $function,
        string $var_name,
        Closure $is_this,
    ): bool {
        $visitor = new self($var_name, $is_this);

        if (array_any(
            $function->getParams(),
            static fn(PhpParser\Node\Param $param): bool => $visitor->isVariable($param->var),
        )) {
            return false;
        }

        $traverser = new PhpParser\NodeTraverser();
        $traverser->addVisitor($visitor);
        $traverser->traverse($function->getStmts() ?? []);

        return $visitor->is_assigned && $visitor->holds_only_this;
    }

    #[Override]
    public function enterNode(PhpParser\Node $node): ?int
    {
        if ($node instanceof Expr\Assign && $this->isVariable($node->var)) {
            $this->is_assigned = true;
            $is_unknown_write = !($this->is_this)($node->expr);
        } else {
            $is_unknown_write = self::mayWriteAnyVariable($node)
                || array_any(self::getWrittenVariables($node), $this->isVariable(...));
        }

        if ($is_unknown_write) {
            $this->holds_only_this = false;

            return self::STOP_TRAVERSAL;
        }

        return ($node instanceof PhpParser\Node\FunctionLike && !$node instanceof Expr\ArrowFunction)
            || $node instanceof Stmt\ClassLike
                ? self::DONT_TRAVERSE_CHILDREN
                : null;
    }

    /**
     * What a node writes, or lets other code write by reference, other than by a plain assignment
     *
     * @return array<PhpParser\Node|null>
     * @psalm-mutation-free
     */
    private static function getWrittenVariables(PhpParser\Node $node): array
    {
        return match (true) {
            $node instanceof Expr\AssignRef => [$node->var, $node->expr],
            $node instanceof Expr\AssignOp,
            $node instanceof Stmt\Catch_,
            $node instanceof PhpParser\Node\StaticVar => [$node->var],
            $node instanceof Stmt\Foreach_ => [$node->keyVar, $node->valueVar],
            $node instanceof Expr\List_ => $node->items,
            $node instanceof Expr\Assign && $node->var instanceof Expr\Array_ => $node->var->items,
            $node instanceof Stmt\Global_ => $node->vars,
            $node instanceof Expr\Closure => array_filter(
                $node->uses,
                static fn(PhpParser\Node\ClosureUse $use): bool => $use->byRef,
            ),
            default => [],
        };
    }

    /**
     * Whether the names of the variables that the node writes are unknown: `$$name = ...`, `extract()`
     *
     * @psalm-mutation-free
     */
    private static function mayWriteAnyVariable(PhpParser\Node $node): bool
    {
        return $node instanceof Expr\Assign && $node->var instanceof Expr\Variable && !is_string($node->var->name)
            || $node instanceof Expr\FuncCall
                && $node->name instanceof PhpParser\Node\Name
                && $node->name->toLowerString() === 'extract';
    }

    /** @psalm-mutation-free */
    private function isVariable(?PhpParser\Node $node): bool
    {
        if ($node instanceof PhpParser\Node\ArrayItem) {
            $node = $node->value;
        } elseif ($node instanceof PhpParser\Node\ClosureUse) {
            $node = $node->var;
        }

        return $node instanceof Expr\Variable && $node->name === $this->var_name;
    }
}
