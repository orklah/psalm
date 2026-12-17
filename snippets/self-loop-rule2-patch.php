<?php
// LOOP_DF_RULE: '' (master), used, unread (skipped when nothing read the value the pass started with), unread2 (the
// same, not counting what the new node itself was made of)
$dir = $argv[1] . '/src/Psalm/Internal/';
$rep = function (string $f, string $a, string $b): void {
    $s = str_replace("\r\n", "\n", file_get_contents($f));
    if (substr_count($s, $a) !== 1) { fwrite(STDERR, "anchor found " . substr_count($s, $a) . " times: $a\n"); exit(1); }
    file_put_contents($f, str_replace($a, $b, $s));
};
$l = $dir . 'Analyzer/Statements/Block/LoopAnalyzer.php';
$rep($dir . 'Codebase/DataFlowGraph.php', "    protected array \$forward_edges = [];\n", "    protected array \$forward_edges = [];\n    public static int \$tick = 0;\n    public static array \$reads = [];\n");
$rep($dir . 'Codebase/VariableUseGraph.php', "        if (\$this->taint_flow_graph) {\n            \$from = ", "        self::\$reads[\$from->id][\$to->id] = self::\$tick;\n        if (\$this->taint_flow_graph) {\n            \$from = ");
$rep($dir . 'Codebase/TaintFlowGraph.php', "        if (\$removed_taints === TaintKind::ALL\n            || \$to->id === DataFlowNode::getForVariableUse()->id\n", "        \\Psalm\\Internal\\Codebase\\DataFlowGraph::\$reads[\$from->id][\$to->id] = \\Psalm\\Internal\\Codebase\\DataFlowGraph::\$tick;\n        if (\$removed_taints === TaintKind::ALL\n            || \$to->id === DataFlowNode::getForVariableUse()->id\n");
$rep($l, "                \$pass_start_types = \$vars_at_iteration_start;\n", "                \$pass_start_types = \$vars_at_iteration_start;\n                \$pass_tick = ++\\Psalm\\Internal\\Codebase\\DataFlowGraph::\$tick;\n");
$rep($l, "&& self::hasNewParentNodes(\$vars_at_pass_start, \$continue_context->vars_in_scope)\n",
    "&& self::needsDataFlowPass(\$vars_at_pass_start, \$continue_context->vars_in_scope, \$statements_analyzer, \$vars_at_iteration_start, \$pass_tick)\n");
$rep($l, "    private static function hasNewParentNodes(array \$before, array \$after): bool\n", <<<'P'
    private static function needsDataFlowPass(array $before, array $after, $statements_analyzer, array $start, int $tick): bool
    {
        $rule = (string) getenv('LOOP_DF_RULE');
        if ($rule === '') { return self::hasNewParentNodes($before, $after); }
        if ($rule === 'off') { return false; }
        foreach ($after as $var_id => $type) {
            if (!isset($before[$var_id])) { continue; }
            foreach (array_diff_key($type->parent_nodes, $before[$var_id]->parent_nodes) as $node) {
                if ($rule === 'used') {
                    if (!$statements_analyzer->variable_use_graph?->isVariableUsed($node)) { return true; }
                    continue;
                }
                $start_nodes = isset($start[$var_id]) ? $start[$var_id]->parent_nodes : [];
                $unread = false;
                foreach ($start_nodes as $start_node) {
                    $read = false;
                    foreach (\Psalm\Internal\Codebase\DataFlowGraph::$reads[$start_node->id] ?? [] as $to => $read_tick) {
                        if ($read_tick >= $tick && ($rule === 'unread' || $to !== $node->id)) { $read = true; break; }
                    }
                    if (!$read) {
                        foreach ($after as $other_id => $other_type) {
                            if ($other_id !== $var_id && isset($other_type->parent_nodes[$start_node->id])
                                && !isset($before[$other_id]->parent_nodes[$start_node->id])) { $read = true; break; }
                        }
                    }
                    if (!$read) { $unread = true; break; }
                }
                if (!$unread) { return true; }
            }
        }
        return false;
    }

    private static function hasNewParentNodes(array $before, array $after): bool

P);
