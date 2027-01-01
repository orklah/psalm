<?php

declare(strict_types=1);

namespace Psalm\Internal\Analyzer\Statements\Block;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;

use function array_fill_keys;
use function array_intersect_key;
use function array_splice;
use function count;
use function in_array;
use function is_array;
use function is_string;
use function preg_match_all;
use function str_contains;

/**
 * Finds the variables an iteration of a loop may read before it assigns them: what the previous iteration left in the
 * other ones is never seen.
 *
 * The states are the variables assigned on every path to a point, null where it isn't reached.
 *
 * @internal
 */
final class LoopCarriedVars
{
    /**
     * Whether each variable is read otherwise than to add to it (`$a[] = 1`, `$a .= "b"`, `$a++`)
     *
     * @var array<string, bool>
     */
    public array $read = [];

    /**
     * The levels at which each variable is pushed to (1 for `$a[] = 1`, 2 for `$a[$k][] = 1`), where it is only added
     * to; none for `$a[$k] = 1` or `$a++`
     *
     * @var array<string, array<int, true>>
     */
    public array $pushed_levels = [];

    /**
     * The variables with an item written to (`$a[$k]['b'] = 1`)
     *
     * @var array<string, true>
     */
    public array $written_items = [];

    /**
     * The variables and properties each one is a copy of
     *
     * @var array<string, array<string, true>>
     */
    public array $copies = [];

    /**
     * What is written to each variable or property of one (`this->a`), where it is written: the value of an expression,
     * `$a++` or `$a .= 'b'` itself, or null for another value.
     *
     * @var array<string, list<array{Expr, Expr|null}>>
     */
    public array $writes = [];

    /**
     * The variables and properties given to a call, which may take them by reference
     *
     * @var array<string, true>
     */
    public array $given = [];

    /**
     * The variables in a condition, which may narrow them
     *
     * @var array<string, true>
     */
    public array $tested = [];

    /**
     * The variables every break leaves with what its own iteration assigned, null without a break
     *
     * @var array<string, true>|null
     */
    public ?array $assigned_at_breaks = null;

    /**
     * Whether a jump leaves a statement around the loop too (`break 2`)
     */
    public bool $leaves_outer_statement = false;

    private bool $reads_any = false;

    /**
     * The number of jumps seen, which another iteration may follow
     */
    private int $continues = 0;

    /**
     * The states where each loop or switch around the current statement is left
     *
     * @var list<list<array<string, true>>>
     */
    private array $breaks = [];

    /**
     * @param list<Expr> $conditions
     * @param list<Stmt> $stmts
     * @param array<Expr> $post_expressions
     * @param list<string> $assigned_var_ids what the loop assigns before the conditions
     * @param bool $reads_at_breaks whether a break leaves the loop with what the previous iteration left in a variable
     * @return self|null null when any variable may be read: through its name, a reference...
     */
    public static function collect(
        array $conditions,
        array $stmts,
        array $post_expressions,
        array $assigned_var_ids,
        bool $is_do,
        bool $reads_at_breaks,
    ): ?self {
        $self = new self();
        $state = array_fill_keys($assigned_var_ids, true);

        foreach ($is_do ? [] : $conditions as $condition) {
            [$state] = $self->condition($condition, $state);
        }

        $self->breaks[] = [];
        $self->stmts($stmts, $state);
        $self->assigned_at_breaks = $reads_at_breaks ? self::merge($self->breaks[0]) : null;
        $self->breaks = [];

        // a `continue` gets there without what the rest of the body assigns
        foreach ($is_do ? $conditions : [] as $condition) {
            $self->condition($condition, $state);
        }

        foreach ($post_expressions as $expr) {
            $self->statement($expr, $state);
        }

        foreach ($self->writes as $name => $writes) {
            // what is added to an int another iteration assigned (`$a -= 3; if ($b) { $a = 5; }`)
            if (($self->read[$name] ?? null) === false && self::isCountedAndAssigned($writes)) {
                $self->read[$name] = true;
            }
        }

        return $self->reads_any ? null : $self;
    }

    /**
     * @param list<array{Expr, Expr|null}> $writes
     * @psalm-mutation-free
     */
    private static function isCountedAndAssigned(array $writes): bool
    {
        $is_counted = false;
        $is_assigned = false;

        foreach ($writes as [$target, $value]) {
            if ($value instanceof Expr\PreInc || $value instanceof Expr\PreDec
                || $value instanceof Expr\PostInc || $value instanceof Expr\PostDec
                || ($value instanceof Expr\AssignOp && !$value instanceof Expr\AssignOp\Concat)
            ) {
                $is_counted = true;
            } elseif ($target instanceof Expr\Variable && !$value instanceof Expr\AssignOp) {
                $is_assigned = true;
            }
        }

        return $is_counted && $is_assigned;
    }

    /**
     * @param array<Stmt> $stmts
     * @param array<string, true>|null $state
     * @return array<string, true>|null
     */
    private function stmts(array $stmts, ?array $state): ?array
    {
        $writes = $this->writes;
        $continues = $this->continues;

        foreach ($stmts as $stmt) {
            // what follows a jump isn't reached
            if ($state === null) {
                return null;
            }

            $comment = $stmt->getDocComment()?->getText() ?? '';

            if (str_contains($comment, '@psalm-trace') || str_contains($comment, '@psalm-check-type')) {
                preg_match_all('/\$(\w+)/', $comment, $matches);

                foreach ($matches[1] as $name) {
                    if (!isset($state[$name])) {
                        $this->read[$name] = true;
                    }
                }
            }

            $state = $this->stmt($stmt, $state);

            if ($state === null && $this->leavesTheLoop($stmt)) {
                // no iteration follows what is written right before
                $this->writes = $writes;
            } elseif ($this->continues !== $continues) {
                $writes = $this->writes;
                $continues = $this->continues;
            }
        }

        return $state;
    }

    /**
     * @psalm-mutation-free
     */
    private function leavesTheLoop(Stmt $stmt): bool
    {
        if ($stmt instanceof Stmt\Break_ || $stmt instanceof Stmt\Continue_) {
            $levels = $stmt->num instanceof Node\Scalar\Int_ ? $stmt->num->value : 1;

            return $levels - count($this->breaks) >= ($stmt instanceof Stmt\Break_ ? 0 : 1);
        }

        return $stmt instanceof Stmt\Return_ || $stmt instanceof Stmt\Expression;
    }

    /**
     * @param array<string, true> $state
     * @return array<string, true>|null
     */
    private function stmt(Stmt $stmt, array $state): ?array
    {
        if ($stmt instanceof Stmt\Expression) {
            $state = $this->statement($stmt->expr, $state);

            return $stmt->expr instanceof Expr\Throw_ || $stmt->expr instanceof Expr\Exit_ ? null : $state;
        }

        if ($stmt instanceof Stmt\Block) {
            return $this->stmts($stmt->stmts, $state);
        }

        if ($stmt instanceof Stmt\If_) {
            [$if_true, $if_false] = $this->condition($stmt->cond, $state);
            $ends = [$this->stmts($stmt->stmts, $if_true)];

            foreach ($stmt->elseifs as $elseif) {
                [$if_true, $if_false] = $this->condition($elseif->cond, $if_false);
                $ends[] = $this->stmts($elseif->stmts, $if_true);
            }

            $ends[] = $this->stmts($stmt->else->stmts ?? [], $if_false);

            return self::merge($ends);
        }

        if ($stmt instanceof Stmt\Foreach_) {
            $state = $this->expr($stmt->expr, $state);
            $in_body = $state;

            foreach ([$stmt->keyVar, $stmt->valueVar] as $target) {
                $in_body = $target !== null ? $this->assign($target, $in_body) : $in_body;
            }

            if ($stmt->byRef) {
                $this->readAll($stmt->expr);
                $this->readAll($stmt->valueVar);
            }

            $this->loopBody($stmt->stmts, $in_body);

            return $state;
        }

        if ($stmt instanceof Stmt\While_) {
            [$if_true, $if_false] = $this->condition($stmt->cond, $state);
            $breaks = $this->loopBody($stmt->stmts, $if_true)[1];

            return self::merge([$if_false, ...$breaks]);
        }

        if ($stmt instanceof Stmt\Do_) {
            [$at_end, $breaks, $has_continue] = $this->loopBody($stmt->stmts, $state);
            [, $if_false] = $this->condition($stmt->cond, $has_continue ? $state : $at_end ?? $state);

            return self::merge([$if_false, ...$breaks]);
        }

        if ($stmt instanceof Stmt\For_) {
            foreach ($stmt->init as $expr) {
                $state = $this->expr($expr, $state);
            }

            $if_true = $if_false = $state;

            foreach ($stmt->cond as $condition) {
                [$if_true, $if_false] = $this->condition($condition, $if_true);
            }

            [$at_end, $breaks, $has_continue] = $this->loopBody($stmt->stmts, $if_true);
            $at_end = $has_continue ? $if_true : $at_end;

            foreach ($at_end !== null ? $stmt->loop : [] as $expr) {
                $at_end = $this->statement($expr, $at_end);
            }

            return self::merge([$if_false, ...$breaks]);
        }

        if ($stmt instanceof Stmt\Switch_) {
            return $this->switchStmt($stmt, $state);
        }

        if ($stmt instanceof Stmt\TryCatch) {
            $ends = [$this->stmts($stmt->stmts, $state)];

            foreach ($stmt->catches as $catch) {
                $ends[] = $this->stmts(
                    $catch->stmts,
                    $catch->var !== null ? $this->assign($catch->var, $state) : $state,
                );
            }

            $end = self::merge($ends);

            if ($stmt->finally !== null) {
                // it runs with what the try had assigned so far, and what it leaves after an exception is only found by
                // the next pass
                $this->reads_any = true;
            }

            return $end;
        }

        if ($stmt instanceof Stmt\Break_ || $stmt instanceof Stmt\Continue_) {
            $this->continues++;
            $levels = $stmt->num instanceof Node\Scalar\Int_ ? $stmt->num->value : 1;
            $target = count($this->breaks) - $levels;

            if (isset($this->breaks[$target])) {
                $this->breaks[$target][] = $state;
            } else {
                $this->leaves_outer_statement = true;
            }

            return null;
        }

        if ($stmt instanceof Stmt\Return_) {
            if ($stmt->expr !== null) {
                $this->expr($stmt->expr, $state);
            }

            return null;
        }

        if ($stmt instanceof Stmt\Echo_) {
            foreach ($stmt->exprs as $expr) {
                $state = $this->expr($expr, $state);
            }

            return $state;
        }

        if ($stmt instanceof Stmt\Unset_) {
            foreach ($stmt->vars as $var) {
                if ($var instanceof Expr\Variable && is_string($var->name)) {
                    // gone where the next iteration starts too, but this one may be the first to define it
                    $state = $this->expr($var, $state);
                    $state[$var->name] = true;
                } else {
                    $state = $this->expr($var, $state);
                }
            }

            return $state;
        }

        if ($stmt instanceof Stmt\Nop || $stmt instanceof Stmt\InlineHTML) {
            return $state;
        }

        // static, global, goto, declare...
        $this->reads_any = true;

        return $state;
    }

    /**
     * @param array<Stmt> $stmts
     * @param array<string, true> $state
     * @return array{array<string, true>|null, list<array<string, true>>, bool} what the end of the body and the jumps
     *                                                                         out of it have assigned
     */
    private function loopBody(array $stmts, array $state): array
    {
        $this->breaks[] = [];
        $at_end = $this->stmts($stmts, $state);
        $jumps = $this->breaks[count($this->breaks) - 1];
        array_splice($this->breaks, -1);

        // the continues are in there too, which only leaves out of the states what they don't assign
        return [$at_end, $jumps, $jumps !== []];
    }

    /**
     * @param array<string, true> $state
     * @return array<string, true>|null
     */
    private function switchStmt(Stmt\Switch_ $stmt, array $state): ?array
    {
        $this->addTested($stmt->cond);
        $state = $this->expr($stmt->cond, $state);
        $this->breaks[] = [];
        $previous_end = null;
        $has_default = false;

        foreach ($stmt->cases as $case) {
            if ($case->cond !== null) {
                $this->expr($case->cond, $state);
            } else {
                $has_default = true;
            }

            $previous_end = $this->stmts(
                $case->stmts,
                $previous_end !== null ? array_intersect_key($state, $previous_end) : $state,
            );
        }

        $ends = [$previous_end, ...$this->breaks[count($this->breaks) - 1]];
        array_splice($this->breaks, -1);

        return self::merge($has_default ? $ends : [$state, ...$ends]);
    }

    /**
     * @param array<string, true> $state
     * @return array{array<string, true>, array<string, true>} once the condition is true, and once it is false
     */
    private function condition(Expr $expr, array $state): array
    {
        if ($expr instanceof Expr\BooleanNot) {
            [$if_true, $if_false] = $this->condition($expr->expr, $state);

            return [$if_false, $if_true];
        }

        if ($expr instanceof Expr\BinaryOp\BooleanAnd || $expr instanceof Expr\BinaryOp\LogicalAnd) {
            [$left_true, $left_false] = $this->condition($expr->left, $state);
            [$if_true, $right_false] = $this->condition($expr->right, $left_true);

            return [$if_true, array_intersect_key($left_false, $right_false)];
        }

        if ($expr instanceof Expr\BinaryOp\BooleanOr || $expr instanceof Expr\BinaryOp\LogicalOr) {
            [$left_true, $left_false] = $this->condition($expr->left, $state);
            [$right_true, $if_false] = $this->condition($expr->right, $left_false);

            return [array_intersect_key($left_true, $right_true), $if_false];
        }

        $this->addTested($expr);
        $state = $this->expr($expr, $state);

        return [$state, $state];
    }

    /**
     * @param array<string, true> $state
     * @return array<string, true>
     */
    private function expr(Expr $expr, array $state): array
    {
        if ($expr instanceof Expr\Variable) {
            if (is_string($expr->name)) {
                if (!isset($state[$expr->name])) {
                    $this->read[$expr->name] = true;
                }
            } else {
                $this->reads_any = true;
            }

            return $state;
        }

        if ($expr instanceof Expr\Assign) {
            $name = self::getName($expr->var);

            if ($name !== null) {
                $this->addCopies($name, $expr->expr);
            }

            return $this->assign($expr->var, $this->expr($expr->expr, $state), [], $expr->expr);
        }

        if ($expr instanceof Expr\AssignRef) {
            $state = $this->expr($expr->expr, $state);
            $this->readAll($expr->var);
            $this->readAll($expr->expr);

            return $state;
        }

        if ($expr instanceof Expr\PreInc || $expr instanceof Expr\PreDec
            || $expr instanceof Expr\PostInc || $expr instanceof Expr\PostDec
        ) {
            $this->addWrite($expr->var, $expr);

            return $this->expr($expr->var, $state);
        }

        if ($expr instanceof Expr\AssignOp) {
            $this->addWrite($expr->var, $expr);

            return $this->expr($expr->var, $this->expr($expr->expr, $state));
        }

        if ($expr instanceof Expr\BinaryOp\BooleanAnd || $expr instanceof Expr\BinaryOp\LogicalAnd
            || $expr instanceof Expr\BinaryOp\BooleanOr || $expr instanceof Expr\BinaryOp\LogicalOr
        ) {
            [$if_true, $if_false] = $this->condition($expr, $state);

            return array_intersect_key($if_true, $if_false);
        }

        if ($expr instanceof Expr\BinaryOp\Coalesce) {
            $state = $this->expr($expr->left, $state);
            $this->expr($expr->right, $state);

            return $state;
        }

        if ($expr instanceof Expr\Ternary) {
            [$if_true, $if_false] = $this->condition($expr->cond, $state);
            $if_true = $expr->if !== null ? $this->expr($expr->if, $if_true) : $if_true;

            return array_intersect_key($if_true, $this->expr($expr->else, $if_false));
        }

        if ($expr instanceof Expr\Match_) {
            $this->addTested($expr->cond);
            $state = $this->expr($expr->cond, $state);

            foreach ($expr->arms as $arm) {
                $in_arm = $state;

                foreach ($arm->conds ?? [] as $i => $condition) {
                    $at_condition = $this->expr($condition, $state);
                    $in_arm = $i === 0 ? $at_condition : $state;
                }

                $this->expr($arm->body, $in_arm);
            }

            return $state;
        }

        if ($expr instanceof Expr\Closure) {
            foreach ($expr->uses as $use) {
                $this->expr($use->var, $state);

                if ($use->byRef) {
                    $this->readAll($use->var);
                }
            }

            return $state;
        }

        if ($expr instanceof Expr\ArrowFunction) {
            $this->expr($expr->expr, $state);

            return $state;
        }

        if ($expr instanceof Expr\Include_ || $expr instanceof Expr\Eval_
            || ($expr instanceof Expr\FuncCall
                && $expr->name instanceof Node\Name
                && in_array($expr->name->toLowerString(), ['compact', 'extract', 'get_defined_vars', 'parse_str'], true))
        ) {
            $this->reads_any = true;

            return $state;
        }

        if ($expr instanceof Expr\FuncCall
            && $expr->name instanceof Node\Name
            && in_array($expr->name->toLowerString(), ['preg_match', 'preg_match_all'], true)
            && !$expr->isFirstClassCallable()
        ) {
            foreach ($expr->getArgs() as $i => $arg) {
                // the matches are only written
                $state = $i === 2 && $arg->name === null
                    ? $this->assign($arg->value, $state)
                    : $this->expr($arg->value, $state);
            }

            return $state;
        }

        if ($expr instanceof Expr\FuncCall
            && $expr->name instanceof Node\Name
            && $expr->name->toLowerString() === 'assert'
        ) {
            $this->addTested($expr);
        }

        if ($expr instanceof Expr\NullsafeMethodCall || $expr instanceof Expr\NullsafePropertyFetch) {
            $state = $this->expr($expr->var, $state);
            $this->children($expr, $state);

            return $state;
        }

        return $this->children($expr, $state);
    }

    /**
     * @param array<string, true> $state
     * @return array<string, true>
     */
    private function statement(Expr $expr, array $state): array
    {
        if (($expr instanceof Expr\AssignOp && !$expr instanceof Expr\AssignOp\Coalesce)
            || $expr instanceof Expr\PreInc || $expr instanceof Expr\PreDec
            || $expr instanceof Expr\PostInc || $expr instanceof Expr\PostDec
        ) {
            if ($expr->var instanceof Expr\Variable) {
                $this->addWrite($expr->var, $expr);

                return $this->addTo(
                    $expr->var,
                    $expr instanceof Expr\AssignOp ? $this->expr($expr->expr, $state) : $state,
                    [],
                );
            }
        }

        return $this->expr($expr, $state);
    }

    private function addCopies(string $to, Expr $expr): void
    {
        $name = self::getName($expr);

        if ($name !== null) {
            $this->copies[$to][$name] = true;
        } elseif ($expr instanceof Expr\Ternary) {
            $this->addCopies($to, $expr->if ?? $expr->cond);
            $this->addCopies($to, $expr->else);
        } elseif ($expr instanceof Expr\BinaryOp\Coalesce) {
            $this->addCopies($to, $expr->left);
            $this->addCopies($to, $expr->right);
        } elseif ($expr instanceof Expr\Assign) {
            $this->addCopies($to, $expr->expr);
        }
    }

    /**
     * @param array<string, true> $state
     * @return array<string, true>
     */
    private function children(Node $node, array $state): array
    {
        foreach ($node->getSubNodeNames() as $name) {
            /** @var mixed $child */
            $child = $node->$name;

            foreach (is_array($child) ? $child : [$child] as $item) {
                if ($item instanceof Node\Arg) {
                    $this->addGiven($item->value);
                }

                if ($item instanceof Expr) {
                    $state = $this->expr($item, $state);
                } elseif ($item instanceof Stmt\Class_) {
                    $state = $this->children(new Expr\Array_($item->getAttribute('args') ?? []), $state);
                } elseif ($item instanceof Node && !$item instanceof Stmt) {
                    $state = $this->children($item, $state);
                }
            }
        }

        return $state;
    }

    /**
     * @param array<string, true> $state
     * @param list<Expr|null> $offsets those of the target assigned to
     * @return array<string, true>
     */
    private function assign(Expr $target, array $state, array $offsets = [], ?Expr $value = null): array
    {
        if ($target instanceof Expr\Variable && is_string($target->name)) {
            $this->addWrite($target, $value);
            $state[$target->name] = true;

            return $state;
        }

        if ($target instanceof Expr\List_ || $target instanceof Expr\Array_) {
            foreach ($target->items as $item) {
                if ($item === null) {
                    continue;
                }

                if ($item->byRef) {
                    $this->readAll($item->value);
                }

                $state = $item->key !== null ? $this->expr($item->key, $state) : $state;
                $state = $this->assign($item->value, $state);
            }

            return $state;
        }

        if ($target instanceof Expr\ArrayDimFetch) {
            $this->addWrite($target, $offsets === [] ? $value : null);
            $state = $target->dim !== null ? $this->expr($target->dim, $state) : $state;

            return $this->addTo($target->var, $state, [$target->dim, ...$offsets]);
        }

        $this->addWrite($target, $value);

        return $this->expr($target, $state);
    }

    private function addWrite(Expr $target, ?Expr $value): void
    {
        $written = $target;

        while ($written instanceof Expr\ArrayDimFetch) {
            $written = $written->var;
        }

        $name = self::getName($written);

        if ($name !== null) {
            $this->writes[$name][] = [$target, $value];
        } elseif ($written instanceof Expr\PropertyFetch) {
            $this->addWrite($written->var, null);
        }
    }

    private function addTested(Expr $expr): void
    {
        foreach ((new NodeFinder)->findInstanceOf([$expr], Expr\Variable::class) as $variable) {
            if (is_string($variable->name)) {
                $this->tested[$variable->name] = true;
            }
        }
    }

    private function addGiven(Expr $expr): void
    {
        while ($expr instanceof Expr\ArrayDimFetch || $expr instanceof Expr\PropertyFetch) {
            if (($name = self::getName($expr)) !== null) {
                $this->given[$name] = true;
            }

            $expr = $expr->var;
        }

        if (($name = self::getName($expr)) !== null) {
            $this->given[$name] = true;
        }
    }

    /**
     * @return string|null `a` for `$a`, `a->b` for `$a->b`
     * @psalm-mutation-free
     */
    private static function getName(Expr $expr): ?string
    {
        if ($expr instanceof Expr\Variable && is_string($expr->name)) {
            return $expr->name;
        }

        return $expr instanceof Expr\PropertyFetch
            && $expr->var instanceof Expr\Variable && is_string($expr->var->name)
            && $expr->name instanceof Node\Identifier
            ? $expr->var->name . '->' . $expr->name->name
            : null;
    }

    /**
     * @param array<string, true> $state
     * @param list<Expr|null> $offsets those of the target assigned to
     * @return array<string, true>
     */
    private function addTo(Expr $target, array $state, array $offsets): array
    {
        if ($target instanceof Expr\Variable && is_string($target->name)) {
            if (!isset($state[$target->name])) {
                $this->read[$target->name] ??= false;
                $this->pushed_levels[$target->name] ??= [];

                if (count($offsets) > 1) {
                    $this->written_items[$target->name] = true;
                }

                foreach ($offsets as $level => $offset) {
                    if ($offset === null) {
                        $this->pushed_levels[$target->name][$level + 1] = true;
                    }
                }
            }

            return $state;
        }

        return $target instanceof Expr\ArrayDimFetch ? $this->assign($target, $state, $offsets) : $this->expr($target, $state);
    }

    private function readAll(Expr $expr): void
    {
        $this->expr($expr, []);

        if ($expr instanceof Expr\Variable && is_string($expr->name)) {
            $this->read[$expr->name] = true;
        }
    }

    /**
     * @param list<array<string, true>|null> $states
     * @return array<string, true>|null
     */
    private static function merge(array $states): ?array
    {
        $merged = null;

        foreach ($states as $state) {
            if ($state !== null) {
                $merged = $merged === null ? $state : array_intersect_key($merged, $state);
            }
        }

        return $merged;
    }
}
