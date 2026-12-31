<?php

declare(strict_types=1);

namespace Psalm\Internal\Analyzer\StatementMemo;

use PhpParser\Node\Stmt\Break_;
use PhpParser\Node\Stmt\Continue_;

/**
 * Where a statement is left before its end
 *
 * @internal
 */
final class StatementExit
{
    /** @var array{array<string, mixed>, array<string, array{array<string, mixed>, list<string>}>} */
    public array $changes = [[], []];

    /**
     * @param Break_|Continue_|null $jump null for a return
     * @param array<string, mixed>|null $state the properties of the context, null when the exit can't be replayed
     */
    public function __construct(
        public readonly Break_|Continue_|null $jump,
        public readonly ?array $state,
    ) {
    }
}
