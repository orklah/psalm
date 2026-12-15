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

use function array_keys;
use function gc_mem_caches;
use function strlen;
use function substr;

/**
 * Runs a task, serializes its result, sends it over the task channel in chunks once the main process asks for it, and
 * returns how many bytes it sent.
 *
 * The workers end at about the same time, while they still hold their analysis state. A worker sends its result in
 * chunks, as one sent whole is copied several times on its way out, and the sections of the result of a SectionedTask
 * take the place of what they are made of. The main process takes the results one after another, so that it holds only
 * one more before it can kill a worker. It receives strings, and kills the worker before it unpacks them.
 *
 * @internal
 * @template TResult
 * @implements Task<int, true, true|array{list<string>, bool}>
 */
final class ChunkedResultTask implements Task
{
    private const CHUNK_SIZE = 1 << 20;

    /** How many bytes of sections are serialized before the pages their data left are made usable for the next ones */
    private const RECLAIM_SIZE = 8 << 20;

    /**
     * @param Task<TResult, void, void> $task
     */
    public function __construct(private readonly Task $task)
    {
    }

    #[Override]
    public function run(Channel $channel, Cancellation $cancellation): int
    {
        $sections = $this->serialize($cancellation);

        $channel->send(true);
        $channel->receive();

        $length = 0;
        $batch = [];
        $batch_length = 0;

        foreach (array_keys($sections) as $i) {
            $section = $sections[$i];
            unset($sections[$i]);
            $section_length = strlen($section);
            $length += $section_length;

            if ($section_length <= self::CHUNK_SIZE) {
                $batch[] = $section;
                $batch_length += $section_length;

                if ($batch_length >= self::CHUNK_SIZE) {
                    $channel->send([$batch, true]);
                    $batch = [];
                    $batch_length = 0;
                }

                continue;
            }

            $channel->send([$batch, true]);
            $batch = [];
            $batch_length = 0;

            for ($offset = 0; $offset < $section_length; $offset += self::CHUNK_SIZE) {
                $channel->send([
                    [substr($section, $offset, self::CHUNK_SIZE)],
                    $offset + self::CHUNK_SIZE >= $section_length,
                ]);
            }
        }

        $channel->send([$batch, true]);

        return $length;
    }

    /**
     * @return list<string>
     */
    private function serialize(Cancellation $cancellation): array
    {
        $serializer = Pool::createSerializer();

        if (!$this->task instanceof SectionedTask) {
            /**
             * Only the result goes over the channel
             *
             * @var StreamChannel<void, void> $closed
             */
            $closed = new StreamChannel(new ReadableBuffer(), new WritableBuffer());
            $closed->close();

            return [$serializer->serialize($this->task->run($closed, $cancellation))];
        }

        $serialized = [];
        $fresh = 0;
        $sections = $this->task->sections();

        while ($sections->valid()) {
            $section = $serializer->serialize($sections->current());
            $serialized[] = $section;
            $fresh += strlen($section);
            $sections->next();

            if ($fresh >= self::RECLAIM_SIZE) {
                gc_mem_caches();
                $fresh = 0;
            }
        }

        return $serialized;
    }
}
