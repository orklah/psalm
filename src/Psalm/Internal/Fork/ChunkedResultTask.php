<?php

declare(strict_types=1);

namespace Psalm\Internal\Fork;

use Amp\ByteStream\ReadableBuffer;
use Amp\ByteStream\StreamChannel;
use Amp\ByteStream\WritableBuffer;
use Amp\Cancellation;
use Amp\Parallel\Worker\Task;
use Amp\Sync\Channel;
use Override;

use function strlen;
use function substr;

/**
 * Runs a task, sends its serialized result over the task channel in chunks and returns the result's length.
 *
 * A result returned whole is copied several times on its way out of the worker, and every worker sends at the same
 * time, while it still holds its analysis state. In chunks, a worker holds only one chunk more than the result.
 * The parent also receives a string, so it can kill the worker before it unpacks the result.
 *
 * @internal
 * @template TResult
 * @implements Task<int, void, string>
 */
final readonly class ChunkedResultTask implements Task
{
    private const CHUNK_SIZE = 1 << 20;

    /**
     * @param Task<TResult, void, void> $task
     */
    public function __construct(private Task $task)
    {
    }

    #[Override]
    public function run(Channel $channel, Cancellation $cancellation): int
    {
        /**
         * Only the result goes over the channel
         *
         * @var StreamChannel<void, void> $closed
         */
        $closed = new StreamChannel(new ReadableBuffer(), new WritableBuffer());
        $closed->close();

        $probe = \microtime(true);
        $probe_result = $this->task->run($closed, $cancellation);
        \file_put_contents('/tmp/taint-probe.log', \sprintf("%s %d worker.collect %.3f\n", \str_contains(__DIR__, 'psalm-head') ? 'head' : 'base', \getmypid(), \microtime(true) - $probe), FILE_APPEND);
        $probe = \microtime(true);
        $serialized = Pool::createSerializer()->serialize($probe_result);
        \file_put_contents('/tmp/taint-probe.log', \sprintf("%s %d worker.serialize_all %.3f\n", \str_contains(__DIR__, 'psalm-head') ? 'head' : 'base', \getmypid(), \microtime(true) - $probe), FILE_APPEND);
        $probe = \microtime(true);
        $length = strlen($serialized);

        for ($offset = 0; $offset < $length; $offset += self::CHUNK_SIZE) {
            $channel->send(substr($serialized, $offset, self::CHUNK_SIZE));
        }

        \file_put_contents('/tmp/taint-probe.log', \sprintf("%s %d worker.send %.3f\n", \str_contains(__DIR__, 'psalm-head') ? 'head' : 'base', \getmypid(), \microtime(true) - $probe), FILE_APPEND);

        return $length;
    }
}
