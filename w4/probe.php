<?php
// Adds counters, times and a profile to the resolution of the taint graph. Usage: php probe.php <psalm dir>
$d = $argv[1] . '/src/Psalm/Internal/Codebase/';
$edit = function (string $f, array $changes) use ($d): void {
    $s = str_replace("\r\n", "\n", file_get_contents($d . $f));
    foreach ($changes as [$a, $b]) { if (substr_count($s, $a) !== 1) { fwrite(STDERR, "$f: " . substr_count($s, $a) . " x $a\n"); exit(1); } $s = str_replace($a, $b, $s); }
    file_put_contents($d . $f, $s);
};
$method = preg_replace('/(?<![\w\\\\>:$])(ceil|log|arsort|array_keys|array_slice)\(/', '\\\\$1(', str_replace("\r\n", "\n", file_get_contents(__DIR__ . '/method.txt')));
foreach (['TaintFlowResolution.php', '../../../../../w4/variants/bodiesc/TaintFlowResolution.php'] as $w4_file) $edit($w4_file, [
    ["        \$sink_reachable = \$this->prepareGraph();\n", "        \$t = [\\microtime(true)]; \$walks = 0; \$rounds = [];\n        \$sink_reachable = \$this->prepareGraph(); \$t['prepare'] = \\microtime(true);\n"],
    ["        \$this->contractPassThroughNodes();\n\n", "        \$this->contractPassThroughNodes(); \$t['contract'] = \\microtime(true);\n        \$w4_wanted = \$this->w4Wanted(); \$t['wanted (probe)'] = \\microtime(true);\n\n"],
    ["            \$queue = \$this->queue;\n            \$this->queue = [];\n\n            foreach (\$queue as \$state) {\n                unset(\$this->queued", "            \$queue = \$this->queue; \$walks += count(\$queue); \$rounds[] = count(\$queue);\n            \$this->queue = [];\n\n            foreach (\$queue as \$state) {\n                unset(\$this->queued"],
    ["        // the walks back to the origins of the flows (see buildTrace()) only need the states, how", "        \$t['walk'] = \\microtime(true); \$this->w4Dump(\$t, \$w4_wanted, \$walks, \$rounds); unset(\$w4_wanted); \$w4 = \\microtime(true);\n        // the walks back to the origins of the flows (see buildTrace()) only need the states, how"],
    ["        \$this->reportFlows();\n    }\n", "        \$this->reportFlows();\n        \\file_put_contents(\\getenv('W4_OUT') . '/report-' . \$GLOBALS['w4_n'] . '.txt', (string) (\\microtime(true) - \$w4));\n    }\n\n" . $method],
]);
$edit('TaintFlowGraph.php', [
    ["        \$progress->startPhase(Phase::TAINT_GRAPH_RESOLUTION);\n", "        \$progress->startPhase(Phase::TAINT_GRAPH_RESOLUTION);\n        \$w4 = \\microtime(true); \$w4x = new \\ExcimerProfiler(); \$w4x->setPeriod(0.005); \$w4x->setEventType(\\EXCIMER_REAL); \$w4x->start();\n"],
    ["        // Both resolutions take them: building them", "        \\file_put_contents(\\getenv('W4_OUT') . '/prepare.txt', (string) (\\microtime(true) - \$w4));\n        // Both resolutions take them: building them"],
    ["        \$this->reportTimingComparisons();\n\n        \$progress->taskDone(0);\n", "        \$this->reportTimingComparisons();\n        \$w4x->stop(); \\file_put_contents(\\getenv('W4_OUT') . '/profile.collapsed', \$w4x->getLog()->formatCollapsed());\n        \\file_put_contents(\\getenv('W4_OUT') . '/total.txt', (string) (\\microtime(true) - \$w4));\n\n        \$progress->taskDone(0);\n"],
]);

$edit('TaintFlowGraph.php', [
    ["    private array \$shared_state = [];\n", "    private array \$shared_state = [];\n\n    /** @var array<string, array{string, int, int}> */\n    public array \$bodies = [];\n"],
    ["        \$this->shared_state += \$other->shared_state;\n", "        \$this->shared_state += \$other->shared_state;\n        \$this->bodies += \$other->bodies;\n"],
]);
$edit('../Analyzer/FunctionLikeAnalyzer.php', [
    ["            ?? (\$this instanceof ClosureAnalyzer ? \$this->getClosureId() : null);\n\n        // what the function-like declares itself", "            ?? (\$this instanceof ClosureAnalyzer ? \$this->getClosureId() : null);\n\n        if (\$this->body_taint_id !== null && \$statements_analyzer->taint_flow_graph !== null) {\n            \$w4_id = \\strtolower(\$this->body_taint_id);\n            \$statements_analyzer->taint_flow_graph->bodies[\$w4_id . (DataFlowNode::\$method_suffixes[\$w4_id] ?? '')] = [\$statements_analyzer->getFilePath(), (int) \$this->function->getAttribute('startFilePos'), (int) \$this->function->getAttribute('endFilePos')];\n        }\n\n        // what the function-like declares itself"],
]);
$edit('TaintFlowGraph.php', [
    ["startPhase(Phase::TAINT_GRAPH_RESOLUTION);\n        \$w4 = ", "startPhase(Phase::TAINT_GRAPH_RESOLUTION);\n        require \\getenv('W4_DIR') . '/ab.php';\n        \$w4 = "],
    ["        \$w4x->stop(); \\file_put_contents(", "        if (isset(\$GLOBALS['w4_child'])) {\n            require \\getenv('W4_DIR') . '/ab-end.php';\n        }\n        \$w4x->stop(); \\file_put_contents("],
]);
// loaded by the children only, from their variant
foreach (['HardcodedSecretSearch', 'TaintFlowResolution', 'WrittenCode'] as $c) {
    $edit('../PreloaderList.php', [["        \\Psalm\\Internal\\Codebase\\$c::class,\n", '']]);
}
