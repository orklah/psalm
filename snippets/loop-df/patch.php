<?php
// Patches a Psalm checkout (argv[1]) so that LoopAnalyzer can skip the data flow pass of loops by LOOP_DF_RULE:
//   ''      master          off     never run it (before vimeo/psalm#17469, taint-only)
//   unread  skipped for a variable when a node it started the pass with got no path of the taint graph in the pass
//   origin  skipped for a variable when its new nodes only come from the nodes it started the pass with and from
//           assignments nothing flows into (literals, `$i++`)
//   both    either
// LOOP_DF_CENSUS=<file>: logs each candidate pass with what each rule says, its time and the paths it added.
// Only meant for runs without the variable use graph.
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
    public static int $tick = 0;
    public static bool $track = false;
    public static array $last_path = [];
    public static array $back = [];
    public static int $new_edges = 0;

P);
$rep($g, "        \$this->forward_edges[\$from_id][\$to_id] = \$this->getPath(\n            \$path_type,\n", <<<'P'
        if (self::$track && $this instanceof TaintFlowGraph) {
            self::$last_path[$from_id] = self::$tick;
            self::$back[$to_id][$from_id] = true;
            if (!isset($this->forward_edges[$from_id][$to_id])) { ++self::$new_edges; }
        }
        $this->forward_edges[$from_id][$to_id] = $this->getPath(
            $path_type,

P);
$rep($l, "                \$pass_start_types = \$vars_at_iteration_start;\n", "                \$pass_start_types = \$vars_at_iteration_start;\n                \$pass_tick = ++\\Psalm\\Internal\\Codebase\\DataFlowGraph::\$tick;\n");
$rep($l, "                    && self::hasNewParentNodes(\$vars_at_pass_start, \$continue_context->vars_in_scope)\n",
    "                    && self::needsDataFlowPass(\$vars_at_pass_start, \$continue_context->vars_in_scope, \$statements_analyzer, \$pass_tick, \$stmts, \$census_id)\n");
$rep($l, "            // the check before a pass adds what the previous one possibly defined: the last pass has none after it\n",
    "            self::endCensus(\$census_id);\n            // the check before a pass adds what the previous one possibly defined: the last pass has none after it\n");
$rep($l, "            \$data_flow_pass_added = false;\n", "            \$data_flow_pass_added = false;\n            \$census_id = null;\n");
$rep($l, "     */\n    private static function hasNewParentNodes(array \$before, array \$after): bool\n", <<<'P'
     */
    private static function hasNewParentNodes(array $before, array $after): bool
    {
        foreach ($after as $var_id => $type) {
            if ($type->parent_nodes
                && isset($before[$var_id])
                && array_diff_key($type->parent_nodes, $before[$var_id]->parent_nodes)
            ) {
                return true;
            }
        }

        return false;
    }

    private static array $census = [];
    private static array $census_stack = [];
    private static int $census_next = 0;

    private static function endCensus(?int $id): void
    {
        if ($id === null) { return; }
        $c = self::$census[$id];
        unset(self::$census[$id]);
        array_pop(self::$census_stack);
        $c['ms'] = (\hrtime(true) - $c['t']) / 1e6;
        $c['edges'] = \Psalm\Internal\Codebase\DataFlowGraph::$new_edges - $c['e'];
        unset($c['t'], $c['e']);
        \file_put_contents((string) \getenv('LOOP_DF_CENSUS'), \json_encode($c, \JSON_PARTIAL_OUTPUT_ON_ERROR) . "\n", \FILE_APPEND);
    }

    /** null when the new node can't hold more than the start nodes, else what it comes from */
    private static function getForeignOrigin($node, array $start_nodes, $taint_graph): ?string
    {
        $todo = [$node->id => true];
        $seen = [];
        while ($todo) {
            $id = (string) \array_key_first($todo);
            unset($todo[$id]);
            if (isset($seen[$id]) || isset($start_nodes[$id])) { continue; }
            $seen[$id] = true;
            if (count($seen) > 500) { return 'too many'; }
            $from = \Psalm\Internal\Codebase\DataFlowGraph::$back[$id] ?? [];
            if (!str_contains($id, ' from ') || str_contains($id, ' specialized in ')) { return $id; }
            if (!$from && !str_starts_with($id, '$')) { return $id; }
            if ($taint_graph->isSourceId($id)) { return $id; }
            $todo += $from;
        }
        return null;
    }

    private static function needsDataFlowPass(array $before, array $after, $statements_analyzer, int $tick, array $stmts, ?int &$census_id): bool
    {
        static $rule = null, $census = null;
        $rule ??= (string) \getenv('LOOP_DF_RULE');
        $census ??= (string) \getenv('LOOP_DF_CENSUS');
        if ($rule === 'off') { return false; }
        if (!self::hasNewParentNodes($before, $after)) { return false; }
        if ($rule === '' && $census === '') { return true; }
        $taint_graph = $statements_analyzer->getCodebase()->taint_flow_graph;
        $vars = [];
        $needed = ['unread' => false, 'origin' => false, 'both' => false];
        foreach ($after as $var_id => $type) {
            if (!isset($before[$var_id])) { continue; }
            $new = array_diff_key($type->parent_nodes, $before[$var_id]->parent_nodes);
            if (!$new) { continue; }
            $start_nodes = $before[$var_id]->parent_nodes;
            $unread = false;
            foreach ($start_nodes as $start_id => $_) {
                if ((\Psalm\Internal\Codebase\DataFlowGraph::$last_path[$start_id] ?? -1) >= $tick) { continue; }
                foreach ($after as $other_id => $other_type) {
                    if ($other_id !== $var_id && isset($other_type->parent_nodes[$start_id])
                        && !isset($before[$other_id]->parent_nodes[$start_id])) { continue 2; }
                }
                $unread = true;
                break;
            }
            $origin = null;
            if ($census !== '' || ($rule !== 'unread' && !($rule === 'both' && $unread))) {
                foreach ($new as $node) {
                    $origin = self::getForeignOrigin($node, $start_nodes, $taint_graph);
                    if ($origin !== null) { break; }
                }
            }
            if (!$unread) { $needed['unread'] = true; }
            if ($origin !== null) { $needed['origin'] = true; }
            if (!$unread && $origin !== null) { $needed['both'] = true; }
            if ($census !== '') {
                $vars[] = [$var_id, substr($type->getId(), 0, 80), $unread, $origin, count($new), count($start_nodes)];
            } elseif ($needed[$rule]) {
                return true;
            }
        }
        if ($census !== '') {
            $census_id = self::$census_next++;
            self::$census[$census_id] = ['id' => $census_id, 'pid' => \getmypid(), 'in' => self::$census_stack[count(self::$census_stack) - 1] ?? null,
                'at' => $statements_analyzer->getFileName() . ':' . (isset($stmts[0]) ? $stmts[0]->getStartLine() : 0),
                'needed' => $needed, 'vars' => $vars, 't' => \hrtime(true), 'e' => \Psalm\Internal\Codebase\DataFlowGraph::$new_edges];
            self::$census_stack[] = $census_id;
            return true;
        }
        return false;
    }

    /**
     */
    private static function hasNewParentNodesUnused(array $before, array $after): bool

P);
$rep($l, "    ): ?bool {\n        \$traverser = new PhpParser\\NodeTraverser;\n", "    ): ?bool {\n        \\Psalm\\Internal\\Codebase\\DataFlowGraph::\$track = \\getenv('LOOP_DF_CENSUS') || !in_array((string) \\getenv('LOOP_DF_RULE'), ['', 'off'], true);\n        \$traverser = new PhpParser\\NodeTraverser;\n");
$rep($dir . 'Codebase/TaintFlowGraph.php', "    public function isSource(DataFlowNode \$node): bool\n", "    public function isSourceId(string \$id): bool { return isset(\$this->sources[\$id]); }\n    public function isSource(DataFlowNode \$node): bool\n");
