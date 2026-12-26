<?php

declare(strict_types=1);

namespace Psalm\Internal\Provider\ReturnTypeProvider;

use Override;
use Psalm\Internal\Analyzer\StatementsAnalyzer;
use Psalm\Internal\Codebase\DatabaseTaints;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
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
    /**
     * @psalm-pure
     */
    #[Override]
    public static function getClassLikeNames(): array
    {
        return ['DOMXPath', 'Dom\XPath'];
    }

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

        $holes = [];

        // the function name, then its arguments: quoted strings and balanced parentheses, up to the end
        if (preg_match(
            '/^\s*([a-z-]+)\s*(\((?:[^()"\']++|"[^"]*+"|\'[^\']*+\'|(?2))*+\))\s*$/D',
            DatabaseTaints::getText($source, $argument->value, $holes),
            $matches,
        ) !== 1) {
            return null;
        }

        // false is for an expression that is not valid
        $types = match ($matches[1] ?? '') {
            'concat', 'local-name', 'name', 'namespace-uri', 'normalize-space', 'string', 'substring',
            'substring-after', 'substring-before', 'translate' => [new TString(), new TFalse()],
            'ceiling', 'count', 'floor', 'last', 'number', 'position', 'round', 'string-length', 'sum'
                => [new TFloat(), new TFalse()],
            'boolean', 'contains', 'false', 'lang', 'not', 'starts-with', 'true' => [new TBool()],
            default => null,
        };

        return $types !== null ? new Union($types, ['ignore_falsable_issues' => true]) : null;
    }
}
