<?php
// LOOP_DF_RULE: '' (master), off (no data flow pass), used (skipped when every new node is already used),
// linked (skipped when an earlier pass of the loops around linked them), both
$dir = $argv[1] . '/src/Psalm/Internal/';
$rep = function (string $f, string $a, string $b): void {
    $s = file_get_contents($f);
    if (substr_count($s, $a) !== 1) { fwrite(STDERR, "anchor found " . substr_count($s, $a) . " times: $a\n"); exit(1); }
    file_put_contents($f, str_replace($a, $b, $s));
};
$l = $dir . 'Analyzer/Statements/Block/LoopAnalyzer.php';
$rep($dir . 'Scope/LoopScope.php', "    public array \$inner_loop_start_vars = [];\n", "    public array \$inner_loop_start_vars = [];\n\n    /** @var array<int, array<string, true>> */\n    public array \$linked_nodes = [];\n");
$rep($l, "&& self::hasNewParentNodes(\$vars_at_pass_start, \$continue_context->vars_in_scope)\n",
    "&& self::needsDataFlowPass(\$vars_at_pass_start, \$continue_context->vars_in_scope, \$statements_analyzer, \$outermost_loop_scope, \$first_node)\n");
$rep($l, "    private static function hasNewParentNodes(array \$before, array \$after): bool\n", <<<'P'
    private static function needsDataFlowPass(array $before, array $after, $statements_analyzer, $outermost, $first_node): bool
    {
        static $rule = null;
        $rule ??= (string) getenv('LOOP_DF_RULE');
        if ($rule === '') { return self::hasNewParentNodes($before, $after); }
        if ($rule === 'off') { return false; }
        $id = $first_node ? spl_object_id($first_node) : 0;
        $new = [];
        $needed = false;
        foreach ($after as $var_id => $type) {
            if (!isset($before[$var_id])) { continue; }
            foreach (array_diff_key($type->parent_nodes, $before[$var_id]->parent_nodes) as $node) {
                $new[$var_id . '|' . $node->id] = true;
                $needed = $needed || !(
                    ($rule !== 'used' && isset($outermost->linked_nodes[$id][$var_id . '|' . $node->id]))
                    || ($rule !== 'linked' && $statements_analyzer->variable_use_graph?->isVariableUsed($node))
                );
            }
        }
        if ($needed) { $outermost->linked_nodes[$id] = ($outermost->linked_nodes[$id] ?? []) + $new; }
        return $needed;
    }

    private static function hasNewParentNodes(array $before, array $after): bool

P);
