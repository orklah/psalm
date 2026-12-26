<?php
// order-variant.php <psalm dir> rev|log: rev analyses the files in the reverse order; log writes the edges replaced by one removing more taints
[, $dir, $what] = $argv;
if ($what === 'rev') { $f = "$dir/src/Psalm/Internal/Codebase/Analyzer.php"; $a = "        ksort(\$this->files_to_analyze);\n"; $b = "        krsort(\$this->files_to_analyze);\n"; }
else { $f = "$dir/src/Psalm/Internal/Codebase/TaintFlowGraph.php"; $a = "        \$this->keepEarlierPath(\$from->id, \$to->id);\n        parent::addPath("; $b = <<<'X'
        $old = $this->forward_edges[$from->id][$to->id] ?? null;
        if ($old !== null && ($removed_taints & ~$old->removed_taints & TaintKind::ALL_INPUT) !== 0) {
            $kind = $this->earlier_paths !== null && !array_key_exists($to->id, $this->earlier_paths[$from->id] ?? []) ? 'earlier analysis' : 'same analysis';
            file_put_contents((string) getenv('ORDER_LOG'), "$kind\t$path_type\t{$from->id}\t{$to->id}\t{$old->removed_taints}\t$removed_taints\n", FILE_APPEND);
        }
        $this->keepEarlierPath($from->id, $to->id);
        parent::addPath(
X; }
$s = file_get_contents($f); if (substr_count($s, $a) !== 1) { fwrite(STDERR, "no place for $what\n"); exit(1); }
file_put_contents($f, str_replace($a, $b, $s));
