<?php

declare(strict_types=1);

namespace Psalm\Internal\Provider\ReturnTypeProvider;

use Override;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use Psalm\Internal\Analyzer\StatementsAnalyzer;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Type;
use Psalm\Type\Atomic\TBool;
use Psalm\Type\Atomic\TFalse;
use Psalm\Type\Atomic\TFloat;
use Psalm\Type\Atomic\TString;
use Psalm\Type\Union;

use function preg_match;

/**
 * An XPath expression that is one call of a function (`string(//title)`) gives what the function returns
 *
 * @internal
 */
final class XPathEvaluateReturnTypeProvider implements MethodReturnTypeProviderInterface
{
    private const STRING_FUNCTIONS = [
        'concat' => true,
        'local-name' => true,
        'name' => true,
        'namespace-uri' => true,
        'normalize-space' => true,
        'string' => true,
        'substring' => true,
        'substring-after' => true,
        'substring-before' => true,
        'translate' => true,
    ];

    private const NUMBER_FUNCTIONS = [
        'ceiling' => true,
        'count' => true,
        'floor' => true,
        'last' => true,
        'number' => true,
        'position' => true,
        'round' => true,
        'string-length' => true,
        'sum' => true,
    ];

    private const BOOLEAN_FUNCTIONS = [
        'boolean' => true,
        'contains' => true,
        'false' => true,
        'lang' => true,
        'not' => true,
        'starts-with' => true,
        'true' => true,
    ];

    /**
     * @psalm-pure
     */
    #[Override]
    public static function getClassLikeNames(): array
    {
        return ['DOMXPath', 'Dom\XPath'];
    }

    /**
     * @psalm-capabilities read-props
     */
    #[Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        $source = $event->getSource();
        $argument = $event->getCallArgs()[0] ?? null;

        if ($event->getMethodNameLowercase() !== 'evaluate'
            || !$source instanceof StatementsAnalyzer
            || $argument === null
            || $argument->unpack
            || ($argument->name !== null && $argument->name->name !== 'expression')
        ) {
            return null;
        }

        $expression = self::getExpression($source, $argument->value);

        // the function name, then its arguments: quoted strings and balanced parentheses, up to the end
        if (preg_match(
            '/^\s*([a-z-]+)\s*(\((?:[^()"\']++|"[^"]*+"|\'[^\']*+\'|(?2))*+\))\s*$/D',
            $expression,
            $matches,
        ) !== 1) {
            return null;
        }

        $function = $matches[1] ?? '';

        $type = match (true) {
            isset(self::STRING_FUNCTIONS[$function]) => new TString(),
            isset(self::NUMBER_FUNCTIONS[$function]) => new TFloat(),
            isset(self::BOOLEAN_FUNCTIONS[$function]) => new TBool(),
            default => null,
        };

        if ($type === null) {
            return null;
        }

        // false is for an expression that is not valid
        return $type instanceof TBool
            ? new Union([$type])
            : new Union([$type, new TFalse()], ['ignore_falsable_issues' => true]);
    }

    /**
     * The text of the expression, with `_` for the parts that are not known
     *
     * @psalm-capabilities read-props
     */
    private static function getExpression(StatementsAnalyzer $source, Expr $expr): string
    {
        if ($expr instanceof String_) {
            return $expr->value;
        }

        if ($expr instanceof Concat) {
            return self::getExpression($source, $expr->left) . self::getExpression($source, $expr->right);
        }

        if ($expr instanceof InterpolatedString) {
            $expression = '';

            foreach ($expr->parts as $part) {
                $expression .= $part instanceof InterpolatedStringPart ? $part->value : '_';
            }

            return $expression;
        }

        $type = $source->node_data->getType($expr) ?? Type::getMixed();

        return $type->isSingleStringLiteral() ? $type->getSingleStringLiteral()->value : '_';
    }
}
