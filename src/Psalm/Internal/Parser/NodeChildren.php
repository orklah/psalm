<?php

declare(strict_types=1);

namespace Psalm\Internal\Parser;

use PhpParser\Node;
use PhpParser\Node\DeclareItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt;
use PhpParser\Node\UseItem;
use PhpParser\Node\VarLikeIdentifier;

use function array_diff;
use function array_values;

/**
 * Which properties of the nodes may hold other nodes, for the code that goes through a whole file
 *
 * @internal
 */
final class NodeChildren
{
    /** The nodes that hold no other node */
    public const LEAVES = [
        Identifier::class => true,
        VarLikeIdentifier::class => true,
        Name::class => true,
        Name\FullyQualified::class => true,
        Name\Relative::class => true,
        InterpolatedStringPart::class => true,
        Scalar\Int_::class => true,
        Scalar\Float_::class => true,
        Scalar\String_::class => true,
        Stmt\Nop::class => true,
        Stmt\InlineHTML::class => true,
    ];

    /** The names and the identifiers */
    public const NAMES = [
        Identifier::class => self::NAME,
        VarLikeIdentifier::class => self::NAME,
        Name::class => self::NAME,
        Name\FullyQualified::class => self::NAME,
        Name\Relative::class => self::NAME,
    ];

    /** What NodeWalker does with a node: it skips the names, */
    public const NAME = 1;

    /** only goes through the children, */
    public const CHILDREN = 2;

    /** or only does so if a variable has a name, */
    public const NAMED_VARIABLE = 3;

    /** or if an argument or an item is given by value, and is no closure */
    public const PLAIN_ITEM = 4;

    /** The expressions and their parts that say nothing by themselves for most visitors, unlike what they hold */
    public const PLAIN = self::NAMES + [
        Node\Arg::class => self::PLAIN_ITEM,
        Node\ArrayItem::class => self::PLAIN_ITEM,
        Node\MatchArm::class => self::CHILDREN,
        InterpolatedStringPart::class => self::CHILDREN,
        Scalar\Int_::class => self::CHILDREN,
        Scalar\Float_::class => self::CHILDREN,
        Scalar\InterpolatedString::class => self::CHILDREN,
        Expr\Array_::class => self::CHILDREN,
        Expr\ArrayDimFetch::class => self::CHILDREN,
        Expr\BooleanNot::class => self::CHILDREN,
        Expr\Isset_::class => self::CHILDREN,
        Expr\Match_::class => self::CHILDREN,
        Expr\Ternary::class => self::CHILDREN,
        Expr\UnaryMinus::class => self::CHILDREN,
        Expr\Cast\Array_::class => self::CHILDREN,
        Expr\Cast\Bool_::class => self::CHILDREN,
        Expr\Cast\Double::class => self::CHILDREN,
        Expr\Cast\Int_::class => self::CHILDREN,
        Expr\Cast\String_::class => self::CHILDREN,
        Expr\BinaryOp\BitwiseAnd::class => self::CHILDREN,
        Expr\BinaryOp\BitwiseOr::class => self::CHILDREN,
        Expr\BinaryOp\BitwiseXor::class => self::CHILDREN,
        Expr\BinaryOp\Coalesce::class => self::CHILDREN,
        Expr\BinaryOp\Concat::class => self::CHILDREN,
        Expr\BinaryOp\Div::class => self::CHILDREN,
        Expr\BinaryOp\Equal::class => self::CHILDREN,
        Expr\BinaryOp\Greater::class => self::CHILDREN,
        Expr\BinaryOp\GreaterOrEqual::class => self::CHILDREN,
        Expr\BinaryOp\Identical::class => self::CHILDREN,
        Expr\BinaryOp\LogicalXor::class => self::CHILDREN,
        Expr\BinaryOp\Minus::class => self::CHILDREN,
        Expr\BinaryOp\Mod::class => self::CHILDREN,
        Expr\BinaryOp\Mul::class => self::CHILDREN,
        Expr\BinaryOp\NotEqual::class => self::CHILDREN,
        Expr\BinaryOp\NotIdentical::class => self::CHILDREN,
        Expr\BinaryOp\Plus::class => self::CHILDREN,
        Expr\BinaryOp\Pow::class => self::CHILDREN,
        Expr\BinaryOp\ShiftLeft::class => self::CHILDREN,
        Expr\BinaryOp\ShiftRight::class => self::CHILDREN,
        Expr\BinaryOp\Smaller::class => self::CHILDREN,
        Expr\BinaryOp\SmallerOrEqual::class => self::CHILDREN,
        Expr\BinaryOp\Spaceship::class => self::CHILDREN,
    ];

    /** The properties holding a flag or a kind in all the nodes that have them */
    private const SCALARS = ['flags', 'byRef', 'static', 'unpack', 'variadic', 'remaining'];

    /** @var array<class-string<Node>, list<string>> */
    public static array $names = [
        Expr\Variable::class => ['name'],
        Stmt\Use_::class => ['uses'],
        Stmt\GroupUse::class => ['prefix', 'uses'],
        UseItem::class => ['name', 'alias'],
        DeclareItem::class => ['key', 'value'],
    ];

    /**
     * @return list<string>
     */
    public static function getNames(Node $node): array
    {
        return self::$names[$node::class]
            ??= array_values(array_diff($node->getSubNodeNames(), self::SCALARS));
    }
}
