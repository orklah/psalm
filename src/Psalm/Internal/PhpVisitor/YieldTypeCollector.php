<?php

declare(strict_types=1);

namespace Psalm\Internal\PhpVisitor;

use Override;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\LogicalAnd;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\YieldFrom;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\If_;
use PhpParser\NodeVisitorAbstract;
use Psalm\Internal\Provider\NodeDataProvider;
use Psalm\Type;
use Psalm\Type\Atomic\TGenericObject;
use Psalm\Type\Union;

use function spl_object_id;

/**
 * @internal
 */
final class YieldTypeCollector extends NodeVisitorAbstract
{
    /** @var list<Union> */
    private array $yield_types = [];

    /** @var array<int, true> the code under a literal `false`, by object id */
    private array $dead_nodes = [];

    /**
     * @psalm-mutation-free
     */
    public function __construct(
        private readonly NodeDataProvider $nodes,
        private readonly bool $has_unanalyzed_code,
    ) {
    }

    /**
     * @psalm-capabilities read-props|write-this-props|write-refs
     */
    #[Override]
    public function enterNode(Node $node): ?int
    {
        if (isset($this->dead_nodes[spl_object_id($node)])) {
            return self::DONT_TRAVERSE_CHILDREN;
        }

        // `if (false) { yield; }` and `false && yield;` make a generator that yields nothing
        if ($node instanceof If_ && self::isFalse($node->cond)) {
            foreach ($node->stmts as $stmt) {
                $this->dead_nodes[spl_object_id($stmt)] = true;
            }
        } elseif (($node instanceof BooleanAnd || $node instanceof LogicalAnd) && self::isFalse($node->left)) {
            $this->dead_nodes[spl_object_id($node->right)] = true;
        }

        if (($node instanceof Yield_ || $node instanceof YieldFrom)
            && !$this->has_unanalyzed_code
            && !$this->nodes->getType($node)
        ) {
            // it never runs
            return null;
        }

        if ($node instanceof Yield_) {
            $key_type = null;

            if ($node->key && $node_key_type = $this->nodes->getType($node->key)) {
                $key_type = $node_key_type;
            }

            // a yield without a value yields null
            $value_type = $node->value ? $this->nodes->getType($node->value) : Type::getNull();

            if ($value_type) {
                $generator_type = new TGenericObject(
                    'Generator',
                    [
                        $key_type ?: Type::getInt(),
                        $value_type,
                        Type::getMixed(),
                        Type::getMixed(),
                    ],
                );

                $this->yield_types []= new Union([$generator_type]);
                return null;
            }

            $this->yield_types []= Type::getMixed();
        } elseif ($node instanceof YieldFrom) {
            if ($node_expr_type = $this->nodes->getType($node->expr)) {
                $this->yield_types []= $node_expr_type;
                return null;
            }

            $this->yield_types []= Type::getMixed();
        } elseif ($node instanceof FunctionLike) {
            return self::DONT_TRAVERSE_CHILDREN;
        }

        return null;
    }

    /**
     * @psalm-capabilities read-props
     */
    private static function isFalse(Expr $expr): bool
    {
        return $expr instanceof ConstFetch && $expr->name->toLowerString() === 'false';
    }

    /**
     * @return list<Union>
     */
    public function getYieldTypes(): array
    {
        return $this->yield_types;
    }
}
