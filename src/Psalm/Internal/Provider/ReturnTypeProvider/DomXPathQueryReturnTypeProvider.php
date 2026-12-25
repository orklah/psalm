<?php

declare(strict_types=1);

namespace Psalm\Internal\Provider\ReturnTypeProvider;

use DOMNode;
use DOMNodeList;
use DOMXPath;
use Override;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Scalar\InterpolatedString;
use Psalm\Internal\Analyzer\StatementsAnalyzer;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Type\Atomic\TFalse;
use Psalm\Type\Atomic\TGenericObject;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Union;

use function preg_match;

/**
 * Only the namespace axis (`//namespace::*`) selects DOMNameSpaceNode
 *
 * @internal
 */
final class DomXPathQueryReturnTypeProvider implements MethodReturnTypeProviderInterface
{
    /**
     * @psalm-pure
     */
    #[Override]
    public static function getClassLikeNames(): array
    {
        return [DOMXPath::class];
    }

    /**
     * @psalm-capabilities read-props
     */
    #[Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        $source = $event->getSource();
        $expression = $event->getCallArgs()[0] ?? null;

        if ($event->getMethodNameLowercase() !== 'query'
            || !$source instanceof StatementsAnalyzer
            || $expression === null
            || $expression->unpack
            || ($expression->name !== null && $expression->name->name !== 'expression')
        ) {
            return null;
        }

        $literal_text = self::getLiteralText($source, $expression->value);

        if ($literal_text === '' || preg_match('/namespace\s*::/', $literal_text)) {
            return null;
        }

        return new Union([
            new TGenericObject(DOMNodeList::class, [new Union([new TNamedObject(DOMNode::class)])]),
            new TFalse(),
        ], [
            'ignore_falsable_issues' => $source->getCodebase()->config->ignore_internal_falsable_issues,
        ]);
    }

    /**
     * What is written in the expression: the values of variables of unknown content are left out
     *
     * @psalm-capabilities read-props
     */
    private static function getLiteralText(StatementsAnalyzer $source, Expr $expr): string
    {
        if ($expr instanceof Concat) {
            return self::getLiteralText($source, $expr->left) . self::getLiteralText($source, $expr->right);
        }

        $text = '';

        if ($expr instanceof InterpolatedString) {
            foreach ($expr->parts as $part) {
                $text .= $part instanceof InterpolatedStringPart
                    ? $part->value
                    : self::getLiteralText($source, $part);
            }

            return $text;
        }

        $type = $source->node_data->getType($expr);

        if ($type?->allStringLiterals()) {
            foreach ($type->getLiteralStrings() as $literal) {
                $text .= $literal->value;
            }
        }

        return $text;
    }
}
