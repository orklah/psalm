<?php

declare(strict_types=1);

namespace Psalm\Internal\Fork;

use Amp\Parallel\Worker\Task;
use Generator;

/**
 * The final task of a worker whose result goes to the main process in sections, each serialized on its own: the worker
 * frees each one once it is sent, so that it never holds its whole result twice.
 *
 * @internal
 * @template TSection
 * @template TResult
 * @extends Task<TResult, void, void>
 */
interface SectionedTask extends Task
{
    /**
     * Runs in the worker, which is of no use afterwards. A section is sent when the next one is asked for, so what it
     * is made of can be freed from then on.
     *
     * @return Generator<int, TSection, mixed, void>
     */
    public function sections(): Generator;

    /**
     * Runs in the main process
     *
     * @param Generator<int, TSection, mixed, void> $sections
     * @return TResult
     */
    public function join(Generator $sections): mixed;
}
