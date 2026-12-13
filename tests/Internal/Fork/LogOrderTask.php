<?php

declare(strict_types=1);

namespace Psalm\Tests\Internal\Fork;

use Amp\Cancellation;
use Amp\Parallel\Worker\Task;
use Amp\Sync\Channel;
use Amp\TimeoutCancellation;
use Override;

use function basename;
use function dirname;
use function file_put_contents;
use function getmypid;

use const FILE_APPEND;
use const LOCK_EX;

/**
 * Its input is a path: appends "<pid> received|start|end <file name>" to the file `log` of its directory when the
 * worker receives it, when it starts, and when it ends, after it sent its name and process id to the parent and got
 * the reply
 *
 * @internal
 * @psalm-api
 * @implements Task<string, true, array{string, int}>
 */
final class LogOrderTask implements Task
{
    /**
     * @psalm-mutation-free
     */
    public function __construct(private readonly string $input)
    {
    }

    public function __wakeup(): void
    {
        $this->log('received');
    }

    #[Override]
    public function run(Channel $channel, Cancellation $cancellation): string
    {
        $this->log('start');
        $channel->send([basename($this->input), (int) getmypid()]);
        $channel->receive(new TimeoutCancellation(5));
        $this->log('end');

        return basename($this->input);
    }

    private function log(string $event): void
    {
        file_put_contents(
            dirname($this->input) . '/log',
            getmypid() . ' ' . $event . ' ' . basename($this->input) . "\n",
            FILE_APPEND | LOCK_EX,
        );
    }
}
