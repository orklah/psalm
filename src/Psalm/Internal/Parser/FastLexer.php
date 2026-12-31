<?php

declare(strict_types=1);

namespace Psalm\Internal\Parser;

use Override;
use PhpParser\Error;
use PhpParser\ErrorHandler;
use PhpParser\Lexer\Emulative;
use PhpParser\Token;

use function count;
use function str_ends_with;
use function str_starts_with;
use function strcspn;
use function strlen;

use const T_COMMENT;
use const T_DOC_COMMENT;

/**
 * Leaves to FastParser what the lexer of nikic/php-parser reads all the tokens for
 *
 * @internal
 */
final class FastLexer extends Emulative
{
    /** PHP makes a bad character of these, outside of strings and comments */
    private const CONTROL_CHARACTERS = "\x00\x01\x02\x03\x04\x05\x06\x07\x08\x0b\x0c\x0e\x0f\x10\x11\x12\x13\x14\x15"
        . "\x16\x17\x18\x19\x1a\x1b\x1c\x1d\x1e\x1f\x7f";

    private bool $may_have_bad_characters = true;

    /** @return Token[] */
    #[Override]
    public function tokenize(string $code, ?ErrorHandler $errorHandler = null): array
    {
        $this->may_have_bad_characters = strcspn($code, self::CONTROL_CHARACTERS) !== strlen($code);

        return parent::tokenize($code, $errorHandler);
    }

    /**
     * @param list<Token> $tokens
     */
    #[Override]
    protected function postprocessTokens(array &$tokens, ErrorHandler $errorHandler): void
    {
        if ($this->may_have_bad_characters || $tokens === []) {
            parent::postprocessTokens($tokens, $errorHandler);

            return;
        }

        $last_token = $tokens[count($tokens) - 1];
        if (($last_token->id === T_COMMENT || $last_token->id === T_DOC_COMMENT)
            && str_starts_with($last_token->text, '/*')
            && !str_ends_with($last_token->text, '*/')
        ) {
            $errorHandler->handleError(new Error('Unterminated comment', [
                'startLine' => $last_token->line,
                'endLine' => $last_token->getEndLine(),
                'startFilePos' => $last_token->pos,
                'endFilePos' => $last_token->getEndPos(),
            ]));
        }

        $tokens[] = new Token(0, "\0", $last_token->getEndLine(), $last_token->getEndPos());
    }
}
