<?php

declare(strict_types=1);

namespace Psalm\Internal\Analyzer\Statements\Block;

use PhpParser\Node;
use PhpParser\Node\Expr;
use Psalm\CodeLocation;
use Psalm\Context;
use Psalm\Internal\Analyzer\StatementsAnalyzer;
use Psalm\Internal\DataFlow\DataFlowNode;
use Psalm\Type;
use Psalm\Type\Atomic\TIntRange;
use Psalm\Type\Atomic\TLiteralInt;
use Psalm\Type\Union;

use function in_array;
use function is_string;

/**
 * Tells from the code of a loop what its variables may hold where an iteration starts, before its body is analysed: one
 * pass over the body is then enough.
 *
 * @internal
 */
final class LoopStartTypes
{
    /**
     * The variables being predicted: what a copy of one of them adds is added by its other writes
     *
     * @var array<string, true>
     */
    private array $visited = [];

    /** @var array<string, DataFlowNode> */
    private array $nodes = [];

    /**
     * @param array<string, list<array{Expr, Expr|null}>> $writes
     */
    private function __construct(
        private readonly StatementsAnalyzer $statements_analyzer,
        private readonly Context $context,
        private readonly array $writes,
    ) {
    }

    /**
     * @param array<string, list<array{Expr, Expr|null}>> $writes what the loop writes to each variable
     * @return Union|null null if the code doesn't tell
     */
    public static function predict(
        StatementsAnalyzer $statements_analyzer,
        Context $context,
        array $writes,
        string $name,
    ): ?Union {
        $self = new self($statements_analyzer, $context, $writes);

        return $self->getTypeOfVar($name)?->addParentNodes($self->nodes);
    }

    private function getTypeOfVar(string $name): ?Union
    {
        if (isset($this->visited[$name])) {
            return Type::getNever();
        }

        $this->visited[$name] = true;
        $type = $this->context->vars_in_scope['$' . $name] ?? null;
        $writes = $this->writes[$name] ?? [];

        if ($type === null) {
            if ($writes === []) {
                return null;
            }

            // the iteration assigns it before anything copies it
            $type = Type::getNever();
        }

        foreach ($writes as [$target, $value]) {
            $written = $value !== null ? $this->getWrittenType($type, $target, $value) : null;

            if ($written === null) {
                return null;
            }

            $type = Type::combineUnionTypes($type, $written);

            if ($this->statements_analyzer->data_flow_graph && $target instanceof Expr\Variable) {
                $node = DataFlowNode::getForAssignment(
                    '$' . $name,
                    new CodeLocation($this->statements_analyzer, $target),
                );
                $this->nodes[$node->id] = $node;
            }
        }

        return $type;
    }

    private function getWrittenType(Union $type, Expr $target, Expr $value): ?Union
    {
        if (!$target instanceof Expr\Variable) {
            return null;
        }

        if ($value instanceof Expr\AssignOp\Concat) {
            return Type::getString();
        }

        $step = match (true) {
            $value instanceof Expr\PreInc, $value instanceof Expr\PostInc => 1,
            $value instanceof Expr\PreDec, $value instanceof Expr\PostDec => -1,
            $value instanceof Expr\AssignOp\Plus && $value->expr instanceof Node\Scalar\Int_ => $value->expr->value,
            $value instanceof Expr\AssignOp\Minus && $value->expr instanceof Node\Scalar\Int_ => -$value->expr->value,
            default => null,
        };

        if ($step !== null) {
            return self::getTypeOfCounter($type, $step);
        }

        return $value instanceof Expr\AssignOp ? null : $this->getTypeOf($value);
    }

    /**
     * @psalm-pure
     */
    private static function getTypeOfCounter(Union $type, int $step): ?Union
    {
        if (!$type->isInt()) {
            return null;
        }

        $bound = null;

        foreach ($type->types as $atomic) {
            $atomic_bound = match (true) {
                $atomic instanceof TLiteralInt => $atomic->value,
                $atomic instanceof TIntRange => $step > 0 ? $atomic->min_bound : $atomic->max_bound,
                default => null,
            };

            if ($atomic_bound === null) {
                return Type::getInt();
            }

            $bound = $bound === null || ($step > 0 ? $atomic_bound < $bound : $atomic_bound > $bound)
                ? $atomic_bound
                : $bound;
        }

        return new Union([$step > 0 ? new TIntRange($bound, null) : new TIntRange(null, $bound)]);
    }

    private function getTypeOf(Expr $expr): ?Union
    {
        if ($expr instanceof Node\Scalar\Int_) {
            return Type::getInt(false, $expr->value);
        }

        if ($expr instanceof Node\Scalar\String_) {
            return new Union([Type::getAtomicStringFromLiteral($expr->value)]);
        }

        if ($expr instanceof Expr\ConstFetch) {
            return match ($expr->name->toLowerString()) {
                'true' => Type::getTrue(),
                'false' => Type::getFalse(),
                'null' => Type::getNull(),
                default => null,
            };
        }

        if ($expr instanceof Expr\Array_ && $expr->items === []) {
            return Type::getEmptyArray();
        }

        if ($expr instanceof Expr\Variable && is_string($expr->name) && $expr->name !== 'this') {
            // what this iteration assigned to it may not be what it starts with
            return $this->getTypeOfVar($expr->name);
        }

        if ($expr instanceof Expr\Ternary && $expr->if !== null) {
            $if = $this->getTypeOf($expr->if);
            $else = $if !== null ? $this->getTypeOf($expr->else) : null;

            return $else !== null ? Type::combineUnionTypes($if, $else) : null;
        }

        if ($expr instanceof Expr\Assign) {
            return $expr->var instanceof Expr\Variable ? $this->getTypeOf($expr->expr) : null;
        }

        return match (true) {
            $expr instanceof Expr\BooleanNot, $expr instanceof Expr\Isset_, $expr instanceof Expr\Empty_,
            $expr instanceof Expr\Instanceof_, $expr instanceof Expr\Cast\Bool_,
            $expr instanceof Expr\BinaryOp && in_array($expr->getOperatorSigil(), [
                '==', '!=', '===', '!==', '<', '<=', '>', '>=', '&&', '||', 'and', 'or', 'xor',
            ], true) => Type::getBool(),
            $expr instanceof Expr\Cast\Int_ => Type::getInt(),
            $expr instanceof Expr\Cast\Double => Type::getFloat(),
            $expr instanceof Expr\Cast\String_ => Type::getString(),
            $expr instanceof Expr\BinaryOp\Concat, $expr instanceof Node\Scalar\InterpolatedString
                => self::isNeverEmpty($expr) ? Type::getNonEmptyString() : Type::getString(),
            default => null,
        };
    }

    /**
     * @psalm-mutation-free
     */
    private static function isNeverEmpty(Expr $expr): bool
    {
        if ($expr instanceof Expr\BinaryOp\Concat) {
            return self::isNeverEmpty($expr->left) || self::isNeverEmpty($expr->right);
        }

        if ($expr instanceof Node\Scalar\InterpolatedString) {
            foreach ($expr->parts as $part) {
                if ($part instanceof Node\InterpolatedStringPart) {
                    return true;
                }
            }
        }

        return $expr instanceof Node\Scalar\String_ && $expr->value !== '';
    }
}