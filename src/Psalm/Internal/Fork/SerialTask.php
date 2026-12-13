<?php

declare(strict_types=1);

namespace Psalm\Internal\Fork;

use Amp\Cancellation;
use Amp\DeferredFuture;
use Amp\Future;
use Amp\Parallel\Worker\Task;
use Amp\Sync\Channel;
use Override;

/**
 * Runs a task once the task its worker received before it is done.
 *
 * The pool sends a worker its next task while the worker still runs the current one. A worker starts each task it
 * receives at once, so a task that waits for a reply of the parent would otherwise let the next one run meanwhile.
 *
 * @internal
 * @template TResult
 * @template TReceive
 * @template TSend
 * @implements Task<TResult, TReceive, TSend>
 */
final class SerialTask implements Task
{
    private static ?Future $previous = null;

    /**
     * @param Task<TResult, TReceive, TSend> $task
     */
    public function __construct(private readonly Task $task)
    {
    }

    #[Override]
    public function run(Channel $channel, Cancellation $cancellation): mixed
    {
        $previous = self::$previous;
        $done = new DeferredFuture();
        self::$previous = $done->getFuture();

        try {
            $previous?->await();

            return $this->task->run($channel, $cancellation);
        } finally {
            $done->complete();
        }
    }
}
