<?php

// auto_prepend_file: writes "unix_time used_bytes real_bytes stage step" of the main process to $TIMELINE_HEAP every
// 100 ms. The stage and step come from the call stack, for the versions of Psalm without --debug-performance=PATH.
// Timers are not inherited by fork(): the workers are only seen by sampler.php.
(static function (): void {
    $path = getenv('TIMELINE_HEAP');
    if ($path === false || $path === '') {
        return;
    }
    $out = fopen($path, 'ab');
    $pid = getmypid();
    fwrite($out, sprintf("# %.3f %d\n", $_SERVER['REQUEST_TIME_FLOAT'], $pid));

    $analyzer = 'Psalm\Internal\Codebase\Analyzer';
    $project = 'Psalm\Internal\Analyzer\ProjectAnalyzer';
    $steps = [
        'Psalm\Config::visitPreloadedStubFiles' => 'stubs.preloaded',
        'Psalm\Config::visitStubFiles' => 'stubs',
        "$project::visitAutoloadFiles" => 'autoload',
        'Psalm\Config::initializePlugins' => 'plugins.init',
    ];
    $merge_line = null;
    $forks = (int) getenv('THREADS') > 1;
    $last = ['bootstrap', '-'];
    $locate = static function (array $trace) use ($analyzer, $project, $steps, $forks, &$merge_line, &$last): array {
        $seen = [];
        $step = '-';
        $merge = false;
        foreach ($trace as $i => $frame) {
            $name = ($frame['class'] ?? '') . '::' . $frame['function'];
            $seen[$name] = true;
            $step = $steps[$name] ?? $step;
            // with several processes, what doAnalysis() runs from the end of the workers on is the merge
            if ($forks && $name === "$analyzer::doAnalysis" && $i > 0) {
                if ($merge_line === null) {
                    $lines = preg_grep('/new ShutdownAnalyzerTask/', file((new ReflectionClass($analyzer))->getFileName()));
                    $merge_line = $lines ? array_key_first($lines) + 1 : PHP_INT_MAX;
                }
                $merge = ($trace[$i - 1]['line'] ?? 0) >= $merge_line;
            }
        }
        if (isset($seen['Psalm\Internal\Codebase\TaintFlowGraph::connectSinksAndSources'])) {
            return ['taint', '-'];
        }
        if (isset($seen["$analyzer::doAnalysis"])) {
            return [$merge ? 'analysis.merge' : 'analysis.files', '-'];
        }
        foreach ([
            'Psalm\Internal\Codebase\Populator::populateCodebase' => 'scan.populate',
            'Psalm\Internal\Codebase\Scanner::scanFiles' => 'scan.files',
            "$analyzer::analyzeFiles" => str_starts_with($last[0], 'scan.') || $last[0] === 'analysis.setup'
                ? 'analysis.setup'
                : 'analysis.finish',
            'Psalm\IssueBuffer::finish' => 'report',
            "$project::consolidateAnalyzedData" => 'post',
            "$project::check" => 'scan.setup',
            "$project::checkPaths" => 'scan.setup',
        ] as $name => $stage) {
            if (isset($seen[$name])) {
                return [$stage, $step];
            }
        }
        if (isset($seen['Psalm\Internal\Cli\Psalm::run']) && $last[0] !== 'bootstrap') {
            return ['post', '-'];
        }
        // a fiber whose caller is not in its stack
        return $last;
    };

    $timer = new ExcimerTimer();
    $timer->setEventType(EXCIMER_REAL);
    $timer->setPeriod(0.1);
    $timer->setCallback(static function () use ($out, $pid, $locate, &$last): void {
        if (getmypid() !== $pid) {
            return;
        }
        $used = memory_get_usage();
        $real = memory_get_usage(true);
        $last = $locate(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS));
        fwrite($out, sprintf("%.3f %d %d %s %s\n", microtime(true), $used, $real, $last[0], $last[1]));
    });
    $timer->start();
    $GLOBALS['__timeline_timer'] = $timer;
})();
