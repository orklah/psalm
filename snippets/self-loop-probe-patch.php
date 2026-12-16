<?php
// Logs why each extra pass of a loop is made (LOOP_PROBE_OUT); LOOP_NO_DF=1 drops the pass added for the data flow.
$f = $argv[1] . '/src/Psalm/Internal/Analyzer/Statements/Block/LoopAnalyzer.php';
$s = file_get_contents($f);
$start = strpos($s, 'for ($i = 0; $i < $max_passes; ++$i) {');
$head = substr($s, 0, $start);
$body = substr($s, $start);
$n = 0;
$rep = function (string $a, string $b) use (&$body): void {
    if (substr_count($body, $a) !== 1) { fwrite(STDERR, "anchor found " . substr_count($body, $a) . " times: $a\n"); exit(1); }
    $body = str_replace($a, $b, $body);
};
$end = strpos($body, '// the check before a pass adds what the previous one possibly defined');
$loop = preg_replace_callback('/\$has_changes = true;/', function () use (&$n) {
    $n++;
    return '$has_changes = true; $GLOBALS["lp"][] = "S' . $n . ':" . ($var_id ?? "");';
}, substr($body, 0, $end));
$body = $loop . substr($body, $end);
$rep("\$vars_to_remove = [];\n", "\$vars_to_remove = []; \$GLOBALS['lp'] = [];\n");
$rep("                \$force_pass = false;\n\n                foreach (\$next_pass_types", "                if (getenv('LOOP_PROBE_OUT')) {
                    \$depth = 0;
                    for (\$p = \$loop_scope; \$p->loop_parent_context->loop_scope; \$p = \$p->loop_parent_context->loop_scope) { \$depth++; }
                    file_put_contents(getenv('LOOP_PROBE_OUT'), implode(\"\\t\", [
                        (\$stmts[0] ?? null)?->getStartLine() ?? 0, \$depth, \$i + 2, \$assignment_depth,
                        \$has_changes ? 'change' : (\$data_flow_pass_added ? 'dataflow-only' : 'forced-other'),
                        implode(',', array_unique(\$GLOBALS['lp'])),
                    ]) . \"\\n\", FILE_APPEND);
                }
                \$force_pass = false;\n\n                foreach (\$next_pass_types");
$rep("&& !\$data_flow_pass_added\n", "&& !\$data_flow_pass_added && !getenv('LOOP_NO_DF')\n");
file_put_contents($f, $head . $body);
echo "patched, $n triggers\n";
