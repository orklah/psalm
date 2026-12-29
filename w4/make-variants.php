<?php // make-variants.php <base src> <old src> <new src>: the variants, with counters (memory and time of each phase, entries past the limit)
[, $base, $old, $new] = $argv; $f = '/Internal/Codebase/TaintFlowResolution.php';
$files = ['base' => $base, 'old' => $old, 'new' => $new, 'any' => $new, 'all' => $new];
foreach ($files as $v => $dir) {
    $s = str_replace("\r\n", "\n", file_get_contents($dir . $f));
    $r = function (string $a, string $b) use (&$s, $v): void { if (substr_count($s, $a) !== 1) { fwrite(STDERR, "$v: " . substr_count($s, $a) . " x $a\n"); exit(1); } $s = str_replace($a, $b, $s); };
    if ($v === 'any' || $v === 'all') $r('if (!isset($this->impure_entries[$entry])) {'."\n            ".'$this->nodes_leading_to_exits', 'if (false) {'."\n            ".'$this->nodes_leading_to_exits');
    if ($v === 'all') $r("if (\$closed !== self::NO_CALL && \$closed !== self::FORGOTTEN) {\n                return false;", "if (\$closed === 99) {\n                return false;");
    $r("        // the walks back to the origins of the flows (see buildTrace()) only need the states, how", "        \$w4s = \\microtime(true); \$w4c = ['states' => count(\$this->state_nodes), 'entries' => count(\$this->entry_nodes), 'flows' => count(\$this->flows), 'peak_mb' => \\memory_get_peak_usage(true) >> 20];\n        foreach (\$this->filter_state_counts ?? [] as \$w4e => \$w4n) if (\$w4n > 5000) \$w4c['bounded'][] = [\$this->entry_nodes[\$w4e], 'filter states' => \$w4n, 'impure' => isset(\$this->impure_entries[\$w4e]), 'leading to exits' => count(\$this->nodes_leading_to_exits[\$w4e] ?? []), 'callers' => intdiv(\\strlen(\$this->entry_caller_states[\$w4e]), 4), 'filters' => \$this->entry_filter_counts[\$w4e] ?? 0];\n        // the walks back to the origins of the flows (see buildTrace()) only need the states, how");
    $r($v === 'base' || $v === 'old' ? "        \$this->reportFlows();\n    }\n" : "        \$this->reportFlows(\$bounded);\n    }\n", ($v === 'base' || $v === 'old' ? "        \$this->reportFlows();\n" : "        \$this->reportFlows(\$bounded);\n") . "        \$w4c += ['report seconds' => round(\\microtime(true) - \$w4s, 2), 'of the calls' => \$GLOBALS['w4_calls'] ?? null];\n        \\file_put_contents(\\getenv('W4_OUT') . '/ab-' . \$GLOBALS['w4_child'][0] . \"-$v.counts\", \\json_encode(\$w4c, \\JSON_PRETTY_PRINT | \\JSON_INVALID_UTF8_SUBSTITUTE));\n    }\n");
    if ($v === 'new' || $v === 'any' || $v === 'all') {
        $r("        foreach (\$bounded as \$entry => \$_) {\n", "        \$w4b = \\microtime(true); \$w4k = 0;\n        foreach (\$bounded as \$entry => \$_) {\n");
        $r("                \$this->reportRecordedFlow(\$sink_id, \$state, \$link, \$taint, \$this->sequence);\n            }\n        }\n", "                \$this->reportRecordedFlow(\$sink_id, \$state, \$link, \$taint, \$this->sequence); \$w4k++;\n            }\n        }\n        \$GLOBALS['w4_calls'] = ['seconds' => round(\\microtime(true) - \$w4b, 2), 'flows' => \$w4k, 'peak_mb' => \\memory_get_peak_usage(true) >> 20];\n");
    }
    if (in_array($v, ['new', 'any', 'all'], true)) {
        $r("            \$callers[\$context] = \$this->getOriginsOfCalls(\n                \$context,\n                \$sunk_taints,\n                \$known_givers,\n                \$inner_calls[\$context],\n            );\n", "            \$w4o = \\microtime(true); \$callers[\$context] = \$this->getOriginsOfCalls(\$context, \$sunk_taints, \$known_givers, \$inner_calls[\$context]); \$GLOBALS['w4_o'] = (\$GLOBALS['w4_o'] ?? 0) + \\microtime(true) - \$w4o; \$GLOBALS['w4_n'] = max(\$GLOBALS['w4_n'] ?? 0, count(\$callers[\$context]));\n");
        $r("\$GLOBALS['w4_calls'] = [", "\$GLOBALS['w4_calls'] = ['origins seconds' => round(\$GLOBALS['w4_o'] ?? 0, 2), 'most origins' => \$GLOBALS['w4_n'] ?? 0, ");
    }
    if ($v === 'base') $s = str_replace('$this->filter_state_counts ?? []', '[]', $s);
    @mkdir(__DIR__ . "/variants/$v", 0777, true); file_put_contents(__DIR__ . "/variants/$v/TaintFlowResolution.php", $s);
}
