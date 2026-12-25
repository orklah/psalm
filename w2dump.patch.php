<?php // prints what the states of the taint resolution are, at a few counts of states
$f = $argv[1] . '/src/Psalm/Internal/Codebase/TaintFlowResolution.php';
$s = file_get_contents($f);
$a = "            \$this->state_nodes[] = \$node_id;\n";
substr_count($s, $a) === 1 or exit('anchor ' . substr_count($s, $a));
$s = str_replace($a, $a . "            if (\$state === 1000000 || (\$state % 5000000) === 0 && \$state > 0) { \$this->w2dump(\$state); }\n", $s);
$m = <<<'M'

    private function w2dump(int $states): void
    {
        $o = "\nW2 $states states, " . count($this->state_ids) . ' nodes, ' . count($this->entry_nodes) . ' entries, '
            . count($this->open_assignments) . ' open assignments, ' . count($this->links) . ' links, queue ' . count($this->queue)
            . ', ' . intdiv(memory_get_usage(), 1048576) . " MB\n";
        $n = [];
        foreach ($this->state_ids as $id => $ids) { $n[$id] = count($ids); }
        arsort($n);
        foreach (array_slice($n, 0, 25, true) as $id => $c) { $o .= "W2 node $c " . substr((string) $id, 0, 160) . "\n"; }
        $by = [0 => 0]; foreach ($n as $c) { $k = $c < 10 ? 10 : ($c < 100 ? 100 : ($c < 1000 ? 1000 : ($c < 10000 ? 10000 : 100000))); $by[$k] = ($by[$k] ?? 0) + $c; }
        ksort($by); $o .= 'W2 states on nodes having fewer states than: ' . json_encode($by) . "\n";
        $fn = []; $kinds = []; $assign = []; $empty = 0;
        for ($i = 0; $i < $states; $i += 7) {
            $context = ($this->state_keys[$i] >> 32) - 1; $open = $this->state_keys[$i] & 0xffffffff;
            $k = $context === -1 ? 'none' : ($this->entry_kinds[$context] . ' ' . (is_scalar($x = $this->entry_functions[$this->entry_bases[$context]] ?? '?') ? (string) $x : 'x'));
            $fn[$k] = ($fn[$k] ?? 0) + 1; $assign[$open] = ($assign[$open] ?? 0) + 1;
        }
        arsort($fn); arsort($assign);
        foreach (array_slice($fn, 0, 25, true) as $id => $c) { $o .= 'W2 context ' . 7 * $c . ' ' . substr((string) $id, 0, 160) . "\n"; }
        $o .= 'W2 distinct open assignments used ' . count($assign) . ', the ten first ' . json_encode(array_map(static fn(int $c): int => 7 * $c, array_slice($assign, 0, 10, true))) . "\n";
        $e = []; foreach ($this->entry_nodes as $i => $id) { $k = $this->entry_kinds[$i] . ' ' . (is_scalar($x = $this->entry_functions[$i] ?? '?') ? (string) $x : 'x'); $e[$k] = ($e[$k] ?? 0) + 1; }
        arsort($e); foreach (array_slice($e, 0, 25, true) as $id => $c) { $o .= "W2 entries $c " . substr((string) $id, 0, 160) . "\n"; }
        foreach (get_object_vars($this) as $k => $v) { if (is_array($v) && count($v) > 200000) { $o .= "W2 array $k " . count($v) . "\n"; } }
        file_put_contents(getenv('W2_OUT') ?: '/tmp/w2.txt', $o, FILE_APPEND);
        fwrite(STDERR, $o);
    }
}
M;
$s = substr(rtrim($s), 0, -1) . ltrim($m, "\n");
file_put_contents($f, $s);
