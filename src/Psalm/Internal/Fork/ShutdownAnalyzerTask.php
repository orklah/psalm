<?php

declare(strict_types=1);

namespace Psalm\Internal\Fork;

use Amp\Cancellation;
use Amp\Parallel\Worker\Task;
use Amp\Sync\Channel;
use Override;
use Psalm\Codebase;
use Psalm\Internal\Analyzer\ProjectAnalyzer;
use Psalm\Internal\Codebase\Analyzer;
use Psalm\Internal\FileManipulation\FileManipulationBuffer;
use Psalm\Internal\FileManipulation\FunctionDocblockManipulator;
use Psalm\Internal\Perf;
use Psalm\IssueBuffer;

/**
 * @internal
 * @psalm-import-type WorkerData from Analyzer
 * @implements Task<WorkerData, void, void>
 */
final class ShutdownAnalyzerTask implements Task
{
    /**
     * @return WorkerData
     */
    #[Override]
    public function run(Channel $channel, Cancellation $cancellation): mixed
    {
        $project_analyzer = ProjectAnalyzer::getInstance();
        $project_analyzer->progress->debug('Gathering data for forked process'."\n");

        $data = self::collect($project_analyzer->getCodebase());
        $out = getenv("PSALM_DIAG");
        if ($out !== false) {
            $ser = Pool::createSerializer();
            $lines = [$ser::class];
            $measure = static function (string $name, mixed $v) use ($ser, &$lines): void {
                \gc_mem_caches();
                \memory_reset_peak_usage();
                $m = \memory_get_usage();
                $t = \hrtime(true);
                $x = $ser->serialize($v);
                $ms = (\hrtime(true) - $t) / 1e6;
                $peak = \memory_get_peak_usage() - $m;
                $size = \strlen($x);
                $m = \memory_get_usage();
                $u = $ser->unserialize($x);
                $lines[] = \sprintf("%-40s ser=%.2fMB peak=+%.2fMB heap=%.2fMB %dms n=%d", $name, $size / 1048576, $peak / 1048576,
                    (\memory_get_usage() - $m) / 1048576, $ms, \is_array($v) ? \count($v) : 0);
            };
            $lines[] = \sprintf("usage=%.1f real=%.1f", \memory_get_usage() / 1048576, \memory_get_usage(true) / 1048576);
            foreach ($data as $k => $v) {
                $measure($k, $v);
            }
            foreach ([$data["taint_data"], $data["code_use_data"]] as $g) {
                if ($g === null) {
                    continue;
                }
                foreach ((array) $g as $k => $v) {
                    $measure("  raw " . \substr((string) \strrchr("\0" . $k, "\0"), 1), $v);
                }
            }
            if ($data["taint_data"] !== null) {
                foreach ($data["taint_data"]->__serialize() as $k => $v) {
                    $measure("  packed " . $k, $v);
                }
            }
            $measure("ALL", $data);
            \file_put_contents($out . \getmypid(), \implode("\n", $lines) . "\n");
        }

        return $data;
    }

    /**
     * @return WorkerData
     */
    public static function collect(Codebase $codebase): array
    {
        $analyzer                = $codebase->analyzer;
        $file_reference_provider = $codebase->file_reference_provider;

        $perf = Perf\Collector::workerData();

        // @codingStandardsIgnoreStart
        return [
            'issues'                                     => IssueBuffer::getAllIssuesData(),
            'fixable_issue_counts'                       => IssueBuffer::getFixableIssues(),
            'method_dependencies'                        => $file_reference_provider->getAllMethodDependencies(),
            'method_param_uses'                          => $file_reference_provider->getAllMethodParamUses(),
            'mixed_member_names'                         => $analyzer->getMixedMemberNames(),
            'file_manipulations'                         => FileManipulationBuffer::getAll(),
            'mixed_counts'                               => $analyzer->getMixedCounts(),
            'analyzed_methods'                           => $analyzer->getAnalyzedMethods(),
            'file_maps'                                  => $analyzer->getFileMaps(),
            'possible_method_param_types'                => $analyzer->getPossibleMethodParamTypes(),
            'code_use_data'                              => $codebase->code_use_graph,
            'use_referencing_locations'                  => $codebase->use_referencing_locations,
            'taint_data'                                 => $codebase->taint_flow_graph,
            'unused_suppressions'                        => $codebase->track_unused_suppressions ? IssueBuffer::getUnusedSuppressions() : [],
            'used_suppressions'                          => $codebase->track_unused_suppressions ? IssueBuffer::getUsedSuppressions() : [],
            'function_docblock_manipulators'             => FunctionDocblockManipulator::getManipulators(),
            'mutable_classes'                            => $codebase->analyzer->mutable_classes,
            'issue_handlers'                             => $codebase->config->getIssueHandlerSuppressions()
        ] + ($perf !== null ? ['perf' => $perf] : []);
        // @codingStandardsIgnoreEnd
    }
}
