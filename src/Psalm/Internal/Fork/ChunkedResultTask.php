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
 * Runs a task, sends its serialized result over the task channel in chunks and returns how many bytes it sent.
 *
 * A result returned whole is copied several times on its way out of the worker, and every worker sends at the same
 * time, while it still holds its analysis state. In chunks, a worker holds only one chunk more than the result, or
 * than the current section of it (see SectionedTask).
 * The parent also receives strings, so it can kill the worker before it unpacks the result.
 *
 * @internal
 * @template TResult
 * @implements Task<int, void, array{string, bool}>
 */
final class ChunkedResultTask implements Task
{
    private const CHUNK_SIZE = 1 << 20;

    /**
     * @param Task<TResult, void, void> $task
     */
    public function __construct(private readonly Task $task)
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

        $serializer = Pool::createSerializer();

        if (!$this->task instanceof SectionedTask) {
            return self::send($channel, $serializer->serialize($this->task->run($closed, $cancellation)));
        }

        $length = 0;
        $sections = $this->task->sections();

        while ($sections->valid()) {
            $length += self::send($channel, $serializer->serialize($sections->current()));
            $sections->next();
        }

        return $length;
    }

    /**
     * Each message is a chunk and whether it is the last one of its section
     *
     * @param Channel<void, array{string, bool}> $channel
     */
    private static function send(Channel $channel, string $serialized): int
    {
        $length = strlen($serialized);

        if ($length <= self::CHUNK_SIZE) {
            $channel->send([$serialized, true]);

            return $length;
        }

        for ($offset = 0; $offset < $length; $offset += self::CHUNK_SIZE) {
            $channel->send([substr($serialized, $offset, self::CHUNK_SIZE), $offset + self::CHUNK_SIZE >= $length]);
        }

        return $length;
    }
}
