<?php

declare(strict_types=1);

namespace Psalm\Internal\Parser;

use Override;
use PhpParser\Error;
use PhpParser\ErrorHandler;
use PhpParser\ErrorHandler\Throwing;
use PhpParser\Lexer;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt;
use PhpParser\ParserAbstract;
use PhpParser\PhpVersion;
use PhpParser\Token;
use RangeException;
use SplObjectStorage;

use function ord;
use function sprintf;

use const T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG;
use const T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG;
use const T_COMMENT;
use const T_DOC_COMMENT;
use const T_ELLIPSIS;
use const T_VARIABLE;
use const T_WHITESPACE;

/**
 * The parsers of nikic/php-parser, which make the same nodes and find the same errors, but faster:
 * bin/parser/generate.php writes their semantic actions in the loop of the parser, which finds what a state does with
 * a symbol in one read.
 *
 * It does the work the parser does around the loop too: the tokens are read once, for their symbols, the kind of their
 * `&` and the comments.
 *
 * @internal
 */
abstract class FastParser extends ParserAbstract
{
    /** @var array<int, true> */
    protected const UNIT_RULES = [];

    protected const UNKNOWN_SYMBOL = -9;

    /** see getAction() */
    protected const RENAMING = -1_048_576;

    private const DROPPED = -1;
    private const COMMENT = -2;
    private const AMPERSAND = -3;

    /**
     * The symbol of each kind of token, negative for a token that is not one
     *
     * @var array<int, int>
     */
    protected array $symbols = [];

    /** @var array<int, int> see getAction() */
    protected array $actions = [];

    /** @var array<int, int> see getGoto() */
    protected array $gotos = [];

    /** @var array<int, int> see getRenaming() */
    protected array $renamings = [];

    /** @var list<int> the positions of the comments in the tokens */
    private array $comment_positions = [];

    public function __construct(Lexer $lexer, ?PhpVersion $phpVersion = null)
    {
        parent::__construct($lexer, $phpVersion);

        $this->symbols = $this->phpTokenToSymbol;
        foreach ($this->dropTokens as $token_id => $_) {
            $this->symbols[$token_id] = self::DROPPED;
        }

        $this->symbols[T_COMMENT] = self::COMMENT;
        $this->symbols[T_DOC_COMMENT] = self::COMMENT;
        $this->symbols[ord('&')] = self::AMPERSAND;
    }

    /** @return Stmt[]|null */
    #[Override]
    public function parse(string $code, ?ErrorHandler $errorHandler = null): ?array
    {
        $this->errorHandler = $errorHandler ?? new Throwing();
        /** @var SplObjectStorage<Expr\Array_, null> */
        $this->createdArrays = new SplObjectStorage();
        /** @var SplObjectStorage<Expr\ArrowFunction, null> */
        $this->parenthesizedArrowFunctions = new SplObjectStorage();
        $this->comment_positions = [];
        $this->tokens = [];
        $this->tokens = $this->lexer->tokenize($code, $this->errorHandler);
        $result = $this->doParse();

        foreach ($this->createdArrays as $node) {
            foreach ($node->items as $item) {
                if ($item->value instanceof Expr\Error) {
                    $this->errorHandler->handleError(
                        new Error('Cannot use empty array elements in arrays', $item->getAttributes()),
                    );
                }
            }
        }

        $this->tokenStartStack = [];
        $this->tokenEndStack = [];
        $this->createdArrays = null;
        $this->parenthesizedArrowFunctions = null;

        if ($result !== null && $this->comment_positions !== []) {
            (new CommentAnnotator($this->tokens, $this->comment_positions))->annotate($result);
        }

        return $result;
    }

    /**
     * The symbol of a token that isn't always the same symbol, or none
     */
    protected function readSpecialToken(Token $token, int $position, int $symbol): int
    {
        if ($symbol === self::COMMENT) {
            $this->comment_positions[] = $position;

            return self::DROPPED;
        }

        if ($symbol === self::AMPERSAND) {
            do {
                $next = $this->tokens[++$position] ?? null;
            } while ($next?->id === T_WHITESPACE);

            $token->id = $next?->id === T_VARIABLE || $next?->id === T_ELLIPSIS
                ? T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG
                : T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG;

            return $this->symbols[$token->id];
        }

        if ($symbol === self::UNKNOWN_SYMBOL) {
            throw new RangeException(sprintf(
                'The lexer returned an invalid token (id=%d, value=%s)',
                $token->id,
                $token->text,
            ));
        }

        return $symbol;
    }

    /**
     * What a state does when it reads a symbol: the code of the state it goes to (see getStateCode()) when it takes the
     * symbol, RENAMING when it reduces by a rule that only renames a symbol, and the opposite of the rule otherwise
     */
    protected function getAction(int $state, int $symbol): int
    {
        $action = $this->findAction($state, $symbol) ?? -$this->actionDefault[$state];
        if ($action > 0) {
            return $this->getStateCode($state, $action);
        }

        return isset(static::UNIT_RULES[-$action]) ? self::RENAMING : $action;
    }

    /**
     * Where the rules that only rename the last symbol lead, one after the other, before the given one is read: to a
     * state, and in the bits above the lower 12 what it does then, as getAction() gives it
     */
    protected function getRenaming(int $previous_state, int $state, int $symbol): int
    {
        while (($code = $this->getAction($state, $symbol)) === self::RENAMING) {
            $rule = -($this->findAction($state, $symbol) ?? -$this->actionDefault[$state]);
            $code = $this->getGoto($rule, $previous_state);
            $state = $code & 4095;
            if ($code >= 4096) {
                $code = 1 - ($code >> 12);

                break;
            }
        }

        return $code << 12 | $state;
    }

    /**
     * The code of the state the parser goes to after reducing by a rule, above the given state
     */
    protected function getGoto(int $rule, int $previous_state): int
    {
        return $this->getStateCode($previous_state, $this->getGotoState($rule, $previous_state));
    }

    /**
     * The state the parser goes to, above the given state, and in its upper bits the rule it reduces by there, plus 1,
     * when that doesn't depend on the next symbol. The rules that only rename a symbol are applied already.
     */
    protected function getStateCode(int $previous_state, int $state): int
    {
        while (true) {
            if ($state >= $this->numNonLeafStates) {
                $rule = $state - $this->numNonLeafStates;
            } elseif ($this->actionBase[$state] === 0) {
                $rule = $this->actionDefault[$state];
            } else {
                return $state;
            }

            if (!isset(static::UNIT_RULES[$rule])) {
                return $state | ($rule + 1) << 12;
            }

            $state = $this->getGotoState($rule, $previous_state);
        }
    }

    protected function getErrorAction(int $state): ?int
    {
        return $this->findAction($state, $this->errorSymbol);
    }

    private function getGotoState(int $rule, int $previous_state): int
    {
        $non_terminal = $this->ruleToNonTerminal[$rule];
        $index = $this->gotoBase[$non_terminal] + $previous_state;

        return ($this->gotoCheck[$index] ?? -1) === $non_terminal
            ? $this->goto[$index]
            : $this->gotoDefault[$non_terminal];
    }

    private function findAction(int $state, int $symbol): ?int
    {
        $index = $this->actionBase[$state] + $symbol;
        if (($this->actionCheck[$index] ?? -1) !== $symbol) {
            if ($state >= $this->YY2TBLSTATE) {
                return null;
            }

            $index = $this->actionBase[$state + $this->numNonLeafStates] + $symbol;
            if (($this->actionCheck[$index] ?? -1) !== $symbol) {
                return null;
            }
        }

        $action = $this->action[$index];

        return $action === $this->defaultAction ? null : $action;
    }
}
