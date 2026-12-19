<?php
// On top of patch2.php: the census also keeps the paths added by the passes the rule `fresh` skips ('new')
$dir = $argv[1] . '/src/Psalm/Internal/';
$rep = function (string $f, string $a, string $b): void {
    $s = file_get_contents($f);
    if (substr_count($s, $a) !== 1) { fwrite(STDERR, "anchor found " . substr_count($s, $a) . " times: $a\n"); exit(1); }
    file_put_contents($f, str_replace($a, $b, $s));
};
$l = $dir . 'Analyzer/Statements/Block/LoopAnalyzer.php';
$g = $dir . 'Codebase/DataFlowGraph.php';
$rep($g, "{ ++self::\$new_edges; }", "{ self::\$added[++self::\$new_edges] = \"\$from_id =[\$path_type]=> \$to_id\"; }");
$rep($g, "    public static int \$new_edges = 0;\n", "    public static int \$new_edges = 0;\n    public static array \$added = [];\n");
$rep($l, "        unset(\$c['t'], \$c['e']);\n", <<<'P'
        if ($c['edges'] && !$c['needed']['fresh']) {
            for ($n = $c['e'] + 1; $n <= \Psalm\Internal\Codebase\DataFlowGraph::$new_edges; ++$n) { $c['new'][] = \Psalm\Internal\Codebase\DataFlowGraph::$added[$n]; }
        }
        if (!self::$census_stack) { \Psalm\Internal\Codebase\DataFlowGraph::$added = []; }
        unset($c['t'], $c['e']);

P);
