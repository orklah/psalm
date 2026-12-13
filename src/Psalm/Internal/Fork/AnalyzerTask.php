<?php

declare(strict_types=1);

namespace Psalm\Internal\Fork;

use Amp\Cancellation;
use Amp\Parallel\Worker\Task;
use Amp\Sync\Channel;
use Override;
use Psalm\Internal\Analyzer\ProjectAnalyzer;
use Psalm\Internal\Codebase\Analyzer;
use Psalm\Internal\Crash\CrashContext;
use Throwable;

/**
 * @internal
 * @implements Task<int, void, void>
 */
final class AnalyzerTask implements Task
{
    /**
     * @psalm-suppress PossiblyUnusedMethod
     * @psalm-mutation-free
     */
    public function __construct(private string $file)
    {
    }
    #[Override]
    public function run(Channel $channel, Cancellation $cancellation): int
    {
        $pa = ProjectAnalyzer::getInstance();

        // diagnostic (r3 threads-order): PSALM_GAP_DIAG=<dir> writes, per worker, the time between tasks
        // (amphp + IPC) and inside run() outside the analysis of the file
        static $last_exit = 0, $between = 0, $inside = 0, $n = 0;
        $enter = \hrtime(true);
        try {
            $result = 0;
            foreach (\explode("\0", $this->file) as $file) {
                $result = \max($result, Analyzer::analysisWorker($pa->getConfig(), $pa->progress, $file));
            }

            return $result;
        } catch (Throwable $e) {
            throw CrashContext::forParent($e);
        } finally {
            $exit = \hrtime(true);
            if ($last_exit > 0) {
                $between += $enter - $last_exit;
            }
            $inside += $exit - $enter;
            $last_exit = $exit;
            if (++$n % 50 === 0 && \getenv('PSALM_GAP_DIAG')) {
                \file_put_contents(
                    \getenv('PSALM_GAP_DIAG') . '/gap.' . \getmypid(),
                    \sprintf("n=%d between_us=%d inside_run_us=%d\n", $n, \intdiv($between, 1000), \intdiv($inside, 1000)),
                );
            }
        }
    }
}
