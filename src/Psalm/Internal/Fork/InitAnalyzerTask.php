<?php

declare(strict_types=1);

namespace Psalm\Internal\Fork;

use Amp\Cancellation;
use Amp\Parallel\Worker\Task;
use Amp\Sync\Channel;
use Override;
use Psalm\Codebase;
use Psalm\Internal\Analyzer\ProjectAnalyzer;
use Psalm\Internal\Codebase\TaintFlowGraph;
use Psalm\Internal\Perf;

/**
 * @internal
 * @implements Task<null, void, void>
 */
final class InitAnalyzerTask implements Task
{
    #[Override]
    public function run(Channel $channel, Cancellation $cancellation): mixed
    {
        \Psalm\Internal\RssMarks::mark('worker_analysis_start');
        Perf\Collector::workerStart('analysis');
        $codebase = ProjectAnalyzer::getInstance()->getCodebase();
        self::reset($codebase);
        \Psalm\Internal\RssMarks::mark('worker_after_reset');
        if (\Psalm\Internal\RssMarks::enabled('TOUCH')) {
            $n = \Psalm\Internal\RssMarks::touch(\Psalm\Internal\Provider\ClassLikeStorageProvider::getAll());
            \Psalm\Internal\RssMarks::mark('worker_after_touch_classlikes', $n);
            $n = \Psalm\Internal\RssMarks::touch(\Psalm\Internal\Provider\FileStorageProvider::getAll());
            \Psalm\Internal\RssMarks::mark('worker_after_touch_files', $n);
        }

        return null;
    }

    public static function reset(Codebase $codebase): void
    {
        $file_reference_provider = $codebase->file_reference_provider;
        if (\Psalm\Internal\RssMarks::enabled('KEEP')) {
            \Psalm\Internal\RssMarks::$kept[] = $codebase->taint_flow_graph;
            \Psalm\Internal\RssMarks::$kept[] = (array) $codebase->code_use_graph;
            \Psalm\Internal\RssMarks::$kept[] = $codebase->use_referencing_locations;
            \Psalm\Internal\RssMarks::$kept[] = $file_reference_provider->getAllMethodDependencies();
            \Psalm\Internal\RssMarks::$kept[] = $file_reference_provider->getAllMethodParamUses();
            \Psalm\Internal\RssMarks::$kept[] = $file_reference_provider->getAllReferencesToMixedMemberNames();
        }

        if ($codebase->taint_flow_graph) {
            $codebase->taint_flow_graph = new TaintFlowGraph();
        }

        // workers only report the references they found themselves
        $codebase->code_use_graph->clear();
        $codebase->use_referencing_locations = [];

        $file_reference_provider->setMethodDependencies([]);
        $file_reference_provider->setReferencesToMixedMemberNames([]);
        $file_reference_provider->setMethodParamUses([]);
    }
}
