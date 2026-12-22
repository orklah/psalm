<?php
// patch.php <psalm dir> <variant>: exports the taint graph before its resolution, and undoes one part of the PR
[, $dir, $variant] = $argv;
function replaceOnce(string $file, string $from, string $to, int $nth = 0): void {
    $code = file_get_contents($file);
    $pos = -1;
    for ($i = 0; $i <= $nth; $i++) {
        $pos = strpos($code, $from, $pos + 1);
        if ($pos === false) { fwrite(STDERR, "not found: $from\n"); exit(1); }
    }
    file_put_contents($file, substr_replace($code, $to, $pos, strlen($from)));
}
$graph = "$dir/src/Psalm/Internal/Codebase/TaintFlowGraph.php";
replaceOnce($graph, "        Perf\\Collector::step('taint.resolve');", <<<'PHP'
        $tg = \fopen(\dirname(__DIR__, 4) . '/tg.txt', 'w');
        foreach ($this->forward_edges as $tg_from => $tg_paths) {
            foreach ($tg_paths as $tg_to => $tg_path) {
                \fwrite($tg, "E\t$tg_from\t$tg_to\t$tg_path->type\t$tg_path->added_taints\t$tg_path->removed_taints\n");
            }
        }
        foreach ($this->sources as $tg_id => $_) { \fwrite($tg, "S\t$tg_id\n"); }
        foreach ($this->sinks as $tg_id => $_) { \fwrite($tg, "K\t$tg_id\n"); }
        foreach ($this->specializations as $tg_id => $tg_map) {
            foreach ($tg_map as $tg_key => $_) { \fwrite($tg, "P\t$tg_id\t$tg_key\n"); }
        }
        \fclose($tg);

        Perf\Collector::step('taint.resolve');
PHP);
$rec = "$dir/src/Psalm/Internal/Type/SimpleAssertionReconciler.php";
$cond = '$existing_var_type->hasMixed() || self::hasNestedTemplate($existing_var_type)';
$old = '$existing_var_type->hasMixed() || $existing_var_type->hasTemplate()';
switch ($variant) {
    case 'none': break;
    case 'no-countable': replaceOnce($rec, $cond, $old, 0); break;
    case 'no-iterable': replaceOnce($rec, $cond, $old, 1); break;
    case 'no-traversable': replaceOnce($rec, $cond, $old, 2); break;
    case 'no-list': replaceOnce($rec, 'if (!$existing_var_type->hasTemplate()', 'if (true || !$existing_var_type->hasTemplate()'); break;
    case 'no-objects': replaceOnce("$dir/src/Psalm/Internal/Analyzer/Statements/Expression/Call/FunctionCallAnalyzer.php", '            if ($atomic instanceof TTemplateParam) {
                if (!self::isOnlyObjects', '            if (false && $atomic instanceof TTemplateParam) {
                if (!self::isOnlyObjects'); break;
    default: exit(1);
}
