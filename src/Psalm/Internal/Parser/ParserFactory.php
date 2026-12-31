<?php

declare(strict_types=1);

namespace Psalm\Internal\Parser;

use PhpParser\Parser;
use PhpParser\PhpVersion;

/**
 * @internal
 */
final class ParserFactory
{
    /** Does what PhpParser\ParserFactory::createForVersion() does */
    public static function create(PhpVersion $version): Parser
    {
        // emulates nothing for the version PHP runs in
        $lexer = new FastLexer($version);

        return $version->id >= 8_00_00 ? new Php8($lexer, $version) : new Php7($lexer, $version);
    }
}
