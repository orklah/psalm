<?php
// php apply.php <psalm dir>: adds the census to a checkout of Psalm
$d = $argv[1];
copy(__DIR__ . '/MemCensus.php', "$d/src/Psalm/Internal/MemCensus.php");
$r = function (string $f, string $a, string $b) use ($d): void {
    $s = file_get_contents("$d/$f");
    if (substr_count($s, $a) !== 1) { fwrite(STDERR, "$f: not once: $a\n"); exit(1); }
    file_put_contents("$d/$f", str_replace($a, $b, $s));
};
$r('src/Psalm/Internal/Fork/ShutdownAnalyzerTask.php', "return self::collect(\$project_analyzer->getCodebase());", <<<'P'
        $data = self::collect($project_analyzer->getCodebase());
        if (\Psalm\Internal\MemCensus::mode() === 'worker') {
            \Psalm\Internal\MemCensus::sizes($data);
            unset($data);
            \Psalm\Internal\MemCensus::free($project_analyzer->getCodebase());
            posix_kill(posix_getpid(), SIGKILL);
        }
        return $data;
P);
$r('src/Psalm/Internal/Fork/InitAnalyzerTask.php', "\$file_reference_provider->setMethodParamUses([]);\n", "\$file_reference_provider->setMethodParamUses([]);\n        \\Psalm\\Internal\\MemCensus::mark('start');\n");
$r('src/Psalm/Internal/Codebase/Analyzer.php', "\$codebase->taint_flow_graph->connectSinksAndSources(\$codebase->progress);", <<<'P'
if (\Psalm\Internal\MemCensus::mode() === 'main') {
                \Psalm\Internal\MemCensus::sizes(\Psalm\Internal\Fork\ShutdownAnalyzerTask::collect($codebase));
                \Psalm\Internal\MemCensus::free($codebase);
                exit(0);
            }
            $codebase->taint_flow_graph->connectSinksAndSources($codebase->progress);
P);
