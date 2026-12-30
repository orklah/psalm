<?php

declare(strict_types=1);

namespace PackedProperties;

use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;

/** Logs the type of $x in each `$x->name` for the names of the FETCH_NAMES environment variable */
final class TypesOfFetches implements AfterExpressionAnalysisInterface
{
    /** @var array<string, int>|null */
    private static ?array $names = null;

    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        self::$names ??= array_flip(explode(',', (string) getenv('FETCH_NAMES')));
        $expr = $event->getExpr();

        foreach ([$expr, $expr instanceof Expr\Assign || $expr instanceof Expr\AssignOp ? $expr->var : null] as $fetch) {
            if (($fetch instanceof Expr\PropertyFetch || $fetch instanceof Expr\NullsafePropertyFetch)
                && $fetch->name instanceof Identifier
                && isset(self::$names[$fetch->name->name])
            ) {
                $source = $event->getStatementsSource();
                $type = $source->getNodeTypeProvider()->getType($fetch->var);
                file_put_contents(
                    getenv('FETCH_LOG') . '.' . getmypid(),
                    $source->getFilePath() . "\t" . $fetch->getStartFilePos() . "\t" . $fetch->getEndFilePos() . "\t"
                        . $fetch->name->name . "\t" . ($type ? $type->getId(false) : '?') . "\n",
                    FILE_APPEND,
                );
            }
        }

        return null;
    }
}
