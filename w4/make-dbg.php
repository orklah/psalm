<?php // make-dbg.php <src> <variant> <sink pattern>: how the flows of a sink come to it, by entry
[, $f, $v, $p] = $argv; $s = str_replace("\r\n", "\n", file_get_contents($f)); $marked = str_contains($s, 'converged_functions');
$a = "        // the walks back to the origins of the flows (see buildTrace()) only need the states, how";
if (substr_count($s, $a) !== 1) exit("anchor\n");
$m = $marked ? "isset(\$this->converged_functions[\$this->entry_bases[\$e]])" : 'null';
$past = $marked ? "\$this->filter_state_counts[\$this->entry_bases[\$e]] ?? 0" : '0';
$code = <<<PHP
        \$w = ['sinks' => [], 'entries' => []]; \$q = [];
        foreach (\$this->entry_sinks as \$e => \$sinks) foreach (\$sinks as \$k => \$x) if (preg_match('$p', \$x[0])) { \$w['sinks'][] = [\$e, \$k, count(\$x[3]), \$x[1], \$x[2]]; \$q[\$e] = 0; }
        \$seen = \$q;
        while (\$q && count(\$w['entries']) < 6000) {
            \$e = array_key_first(\$q); \$depth = \$q[\$e]; unset(\$q[\$e]); \$by = [];
            foreach (\$this->getCallerStates(\$e) as \$c) { \$ctx = (\$this->state_keys[\$c] >> 32) - 1; \$by[\$ctx] = (\$by[\$ctx] ?? 0) + 1; }
            \$w['entries'][\$e] = [\$depth, \$this->entry_bases[\$e], \$this->entry_kinds[\$e], \$this->entry_nodes[\$e], 'marked' => $m, 'past' => $past, 'shared' => array_keys(\$this->call_entries_reaching[\$this->entry_nodes[\$e]] ?? []), 'loc' => \$this->hasLocation(\$this->entry_nodes[\$e]), 'states' => count(\$this->state_ids[\$this->entry_nodes[\$e]] ?? []), 'taints' => \$this->entry_taints[\$e] ?? 0, 'callers' => array_slice(\$by, 0, 40, true)];
            foreach (\$by as \$ctx => \$_) if (\$ctx !== -1 && !isset(\$seen[\$ctx]) && \$depth < 12) { \$seen[\$ctx] = true; \$q[\$ctx] = \$depth + 1; }
        }
        \\file_put_contents(\\getenv('W4_OUT') . '/ab-' . \$GLOBALS['w4_child'][0] . "-$v.counts", \\json_encode(\$w, \\JSON_INVALID_UTF8_SUBSTITUTE));

PHP;
$s = str_replace($a, $code . $a, $s); @mkdir(__DIR__ . "/variants/$v"); file_put_contents(__DIR__ . "/variants/$v/TaintFlowResolution.php", $s);
