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
        Identifier::class => true,
        VarLikeIdentifier::class => true,
        Name::class => true,
        Name\FullyQualified::class => true,
        Name\Relative::class => true,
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
