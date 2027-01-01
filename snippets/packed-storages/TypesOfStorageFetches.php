<?php

declare(strict_types=1);

namespace PackedStorages;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;

/** Logs the type of every expression that may hold one of the storages, to know on what each `$x->name` is read */
final class TypesOfStorageFetches implements AfterExpressionAnalysisInterface
{
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        $expr = $event->getExpr();
        $source = $event->getStatementsSource();
        $types = $source->getNodeTypeProvider();
        $lines = '';

        foreach ([$expr, ...self::holders($expr)] as $holder) {
            $type = $types->getType($holder)?->getId(false);
            if ($type !== null
                && preg_match('/\b(?:ClassLike|File|Property|ClassConstant|EnumCase|PropertyHook|Method|Function|FunctionLike)Storage\b|FunctionLikeParameter\b/', $type)
            ) {
                $lines .= $source->getFilePath() . "\t" . $holder->getStartFilePos() . "\t" . $holder->getEndFilePos() . "\t"
                    . str_replace(["\n", "\t"], ' ', $type) . "\n";
            }
        }

        if ($lines !== '') {
            file_put_contents(getenv('FETCH_LOG') . '.' . getmypid(), $lines, FILE_APPEND);
        }

        return null;
    }

    /** @return list<Expr> the objects of the fetches written or checked, which are not analysed as expressions */
    private static function holders(Node $node): array
    {
        $holders = [];
        $stack = match (true) {
            $node instanceof Expr\Assign, $node instanceof Expr\AssignOp, $node instanceof Expr\AssignRef => [$node->var],
            $node instanceof Expr\Isset_ => $node->vars,
            $node instanceof Expr\PropertyFetch, $node instanceof Expr\NullsafePropertyFetch, $node instanceof Expr\Empty_ => [$node],
            default => [],
        };

        while ($stack !== []) {
            $expr = array_pop($stack);
            if ($expr instanceof Expr\ArrayDimFetch) {
                $stack[] = $expr->var;
            } elseif ($expr instanceof Expr\Empty_) {
                $stack[] = $expr->expr;
            } elseif (($expr instanceof Expr\PropertyFetch || $expr instanceof Expr\NullsafePropertyFetch)
                && $expr->name instanceof Identifier
            ) {
                $holders[] = $expr->var;
                $stack[] = $expr->var;
            }
        }

        return $holders;
    }
}
