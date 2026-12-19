<?php
// Patches a Psalm checkout (argv[1]) so that LoopAnalyzer can skip the data flow pass of loops by LOOP_DF_RULE:
//   ''     master          off    never run it
//   fresh  the variables a foreach assigns before each iteration don't ask for it: the pass starts them over
//   linked a variable doesn't ask for it when its type is the one the pass started with and each new node already has
//          the paths of each node the pass started with (but to itself)
//   fl     both            fa     both, the paths of one of the nodes being enough
// LOOP_DF_CENSUS=<file>: logs each pass master runs with what each rule says, its time and the paths it added.
$dir = $argv[1] . '/src/Psalm/Internal/';
$rep = function (string $f, string $a, string $b): void {
    $s = str_replace("\r\n", "\n", file_get_contents($f));
    if (substr_count($s, $a) !== 1) { fwrite(STDERR, "anchor found " . substr_count($s, $a) . " times: $a\n"); exit(1); }
    file_put_contents($f, str_replace($a, $b, $s));
};
$l = $dir . 'Analyzer/Statements/Block/LoopAnalyzer.php';
$g = $dir . 'Codebase/DataFlowGraph.php';
$rep($g, "    protected array \$forward_edges = [];\n", <<<'P'
    protected array $forward_edges = [];
    public static bool $track = false;
    public static int $new_edges = 0;

    public function hasPathsOf(string $node_id, string $other_id): bool
    {
        foreach ($this->forward_edges[$other_id] ?? [] as $to_id => $_) {
            if ($to_id !== $node_id && !isset($this->forward_edges[$node_id][$to_id])) { return false; }
        }
        return true;
    }

P);
$rep($g, "        \$this->forward_edges[\$from_id][\$to_id] = \$this->getPath(\n            \$path_type,\n", <<<'P'
        if (self::$track && !isset($this->forward_edges[$from_id][$to_id])) { ++self::$new_edges; }
        $this->forward_edges[$from_id][$to_id] = $this->getPath(
            $path_type,

P);
$rep($l, "                    && self::hasNewParentNodes(\$vars_at_pass_start, \$continue_context->vars_in_scope)\n",
    "                    && self::needsDataFlowPass(\$vars_at_pass_start, \$continue_context->vars_in_scope, \$statements_analyzer, \$pre_conditions ? [] : array_flip(\$always_assigned_before_loop_body_vars), \$stmts, \$census_id)\n");
$rep($l, "            // the check before a pass adds what the previous one possibly defined: the last pass has none after it\n",
    "            self::endCensus(\$census_id);\n            // the check before a pass adds what the previous one possibly defined: the last pass has none after it\n");
$rep($l, "            \$data_flow_pass_added = false;\n", "            \$data_flow_pass_added = false;\n            \$census_id = null;\n");
$rep($l, "    private static function hasNewParentNodes(array \$before, array \$after): bool\n", <<<'P'
    private static function isLinked($graph, string $new, string $old): bool
    {
        if ($graph instanceof \Psalm\Internal\Codebase\CombinedFlowGraph) {
            return $graph->variable_use_graph->hasPathsOf($new, $old) && $graph->taint_flow_graph->hasPathsOf($new, $old);
        }
        return $graph->hasPathsOf($new, $old);
    }

    private static array $census = [];
    private static array $census_stack = [];
    private static int $census_next = 0;

    private static function endCensus(?int $id): void
    {
        if ($id === null) { return; }
        $c = self::$census[$id];
        unset(self::$census[$id]);
        \array_pop(self::$census_stack);
        $c['ms'] = (\hrtime(true) - $c['t']) / 1e6;
        $c['edges'] = \Psalm\Internal\Codebase\DataFlowGraph::$new_edges - $c['e'];
        unset($c['t'], $c['e']);
        \file_put_contents((string) \getenv('LOOP_DF_CENSUS'), \json_encode($c, \JSON_PARTIAL_OUTPUT_ON_ERROR) . "\n", \FILE_APPEND);
    }

    private static function needsDataFlowPass(array $before, array $after, $statements_analyzer, array $fresh, array $stmts, ?int &$census_id): bool
    {
        static $rule = null, $census = null;
        $rule ??= (string) \getenv('LOOP_DF_RULE');
        $census ??= (string) \getenv('LOOP_DF_CENSUS');
        if ($rule === 'off') { return false; }
        if ($rule === '' && $census === '') { return self::hasNewParentNodes($before, $after); }
        $graph = $statements_analyzer->data_flow_graph;
        $vars = [];
        $needed = ['fresh' => false, 'linked' => false, 'fl' => false, 'fa' => false];
        foreach ($after as $var_id => $type) {
            if (!$type->parent_nodes || !isset($before[$var_id])) { continue; }
            $new = array_diff_key($type->parent_nodes, $before[$var_id]->parent_nodes);
            if (!$new) { continue; }
            $is_fresh = isset($fresh[$var_id]);
            if ($census === '' && $is_fresh && $rule !== 'linked') { continue; }
            if ($census === '' && $rule === 'fresh') { return true; }
            $start = $before[$var_id]->parent_nodes;
            $same_type = !self::differ(Type::combineUnionTypes($before[$var_id], $type), $before[$var_id]);
            $all = $same_type && $start;
            $any = false;
            if ($all) {
                foreach ($start as $start_id => $_) {
                    $linked = true;
                    foreach ($new as $new_id => $_) {
                        if (!self::isLinked($graph, (string) $new_id, (string) $start_id)) { $linked = false; break; }
                    }
                    // a variable taking the value as it is (no path) takes the new node too
                    if ($linked) {
                        foreach ($after as $other_id => $other) {
                            if ($other_id !== $var_id && isset($other->parent_nodes[$start_id])
                                && !isset($before[$other_id]->parent_nodes[$start_id])) { $linked = false; break; }
                        }
                    }
                    $all = $all && $linked;
                    $any = $any || $linked;
                }
            }
            if ($census === '') {
                if (!($rule === 'fa' ? $any : $all)) { return true; }
                continue;
            }
            if (!$is_fresh) { $needed['fresh'] = true; }
            if (!$all) { $needed['linked'] = true; }
            if (!$is_fresh && !$all) { $needed['fl'] = true; }
            if (!$is_fresh && !$any) { $needed['fa'] = true; }
            $vars[] = [$var_id, substr($type->getId(), 0, 80), $is_fresh, $same_type, $all, $any, count($new), count($start)];
        }
        if ($census !== '' && $vars) {
            $census_id = self::$census_next++;
            self::$census[$census_id] = ['id' => $census_id, 'in' => self::$census_stack[count(self::$census_stack) - 1] ?? null,
                'at' => $statements_analyzer->getFileName() . ':' . (isset($stmts[0]) ? $stmts[0]->getStartLine() : 0),
                'needed' => $needed, 'vars' => $vars, 't' => \hrtime(true), 'e' => \Psalm\Internal\Codebase\DataFlowGraph::$new_edges];
            self::$census_stack[] = $census_id;
            return true;
        }
        return false;
    }

    private static function hasNewParentNodes(array $before, array $after): bool

P);
$rep($l, "    ): ?bool {\n        \$traverser = new PhpParser\\NodeTraverser;\n", "    ): ?bool {\n        \\Psalm\\Internal\\Codebase\\DataFlowGraph::\$track = (bool) \\getenv('LOOP_DF_CENSUS');\n        \$traverser = new PhpParser\\NodeTraverser;\n");
