<?php
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use Psalm\Plugin\EventHandler\AddTaintsInterface;
use Psalm\Plugin\EventHandler\Event\AddRemoveTaintsEvent;
use Psalm\Type\TaintKind;

/** The properties of the objects of Gamma come from the users, as TaintActiveRecords does for its classes */
final class Plugin implements AddTaintsInterface
{
    public static function addTaints(AddRemoveTaintsEvent $event): int
    {
        $expr = $event->getExpr();
        if ($expr instanceof PropertyFetch && $expr->var instanceof Variable) {
            $type = $event->getStatementsSource()->getNodeTypeProvider()->getType($expr->var);
            if ($type !== null && $type->getId() === 'Gamma') {
                return TaintKind::ALL_INPUT;
            }
        }
        return 0;
    }
}
