<?php

declare(strict_types=1);

namespace Psalm\Internal\Fork;

use Amp\Cancellation;
use Amp\Sync\Channel;
use Generator;
use Override;
use Psalm\Codebase;
use Psalm\Internal\Analyzer\ProjectAnalyzer;
use Psalm\Internal\Codebase\Analyzer;
use Psalm\Internal\Codebase\TaintFlowGraph;
use Psalm\Internal\FileManipulation\FileManipulationBuffer;
use Psalm\Internal\FileManipulation\FunctionDocblockManipulator;
use Psalm\Internal\Perf;
use Psalm\IssueBuffer;

use function array_keys;
use function count;

/**
 * @internal
 * @psalm-import-type WorkerData from Analyzer
 * @implements SectionedTask<array{string, mixed}, WorkerData>
 */
final class ShutdownAnalyzerTask implements SectionedTask
{
    private const ISSUES_PER_SECTION = 500;

    /**
     * @return WorkerData
     */
    #[Override]
    public function run(Channel $channel, Cancellation $cancellation): mixed
    {
        $project_analyzer = ProjectAnalyzer::getInstance();
        $project_analyzer->progress->debug('Gathering data for forked process'."\n");

        return self::collect($project_analyzer->getCodebase());
    }

    /**
     * The small data first, so that what it frees holds the taint graph, the largest by far, while it is sent.
     */
    #[Override]
    public function sections(): Generator
    {
        $project_analyzer = ProjectAnalyzer::getInstance();
        $project_analyzer->progress->debug('Gathering data for forked process'."\n");

        $codebase = $project_analyzer->getCodebase();
        $taint_flow_graph = $codebase->taint_flow_graph;
        $codebase->taint_flow_graph = null;

        $data = self::collect($codebase);
        $issues = $data['issues'];
        $code_use_graph = $data['code_use_data'];
        unset($data['issues'], $data['code_use_data']);
        IssueBuffer::clear();

        yield ['data', $data];
        unset($data);

        yield ['code_use_data', $code_use_graph];
        $code_use_graph->clear();

        $section = [];
        $count = 0;

        foreach (array_keys($issues) as $file_path) {
            $section[$file_path] = $issues[$file_path];
            $count += count($issues[$file_path]);
            unset($issues[$file_path]);

            if ($count >= self::ISSUES_PER_SECTION) {
                yield ['issues', $section];
                $section = [];
                $count = 0;
            }
        }

        yield ['issues', $section];
        unset($section);

        if ($taint_flow_graph !== null) {
            foreach ($taint_flow_graph->takeParts() as $part) {
                yield ['taint_data', $part];
            }
        }
    }

    /**
     * @return WorkerData
     */
    #[Override]
    public function join(Generator $sections): mixed
    {
        $data = [];
        $issues = [];

        while ($sections->valid()) {
            [$name, $value] = $sections->current();

            if ($name === 'taint_data') {
                $data['taint_data'] = TaintFlowGraph::fromParts(self::parts($sections));

                break;
            }

            if ($name === 'data') {
                $data = $value;
            } elseif ($name === 'issues') {
                $issues += $value;
            } else {
                $data[$name] = $value;
            }

            unset($value);
            $sections->next();
        }

        $data['issues'] = $issues;

        /** @var WorkerData */
        return $data;
    }

    /**
     * The remaining sections, all of the taint graph
     */
    private static function parts(Generator $sections): Generator
    {
        while ($sections->valid()) {
            yield $sections->current()[1];
            $sections->next();
        }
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
