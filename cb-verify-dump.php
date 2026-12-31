<?php
// included in Codebase\Analyzer before the resolution of the taint graph
(static function ($codebase): void {
    $o = getenv('CB_OUT');
    @mkdir($o, 0777, true);
    $sections = (array) $codebase->taint_flow_graph->__serialize();
    $sections['mutation_info'] = array_map(
        static fn(array $i): array => [...$i, 'location' => $i['location']->file_path . $i['location']->raw_file_start],
        $codebase->code_use_graph->getMutationInfo(),
    );
    $sections['param_types'] = array_map(
        static fn(array $t): array => array_map(static fn($u): string => $u->getId(), $t),
        $codebase->analyzer->getPossibleMethodParamTypes(),
    );
    $sections['mixed'] = $codebase->analyzer->getMixedCounts();
    foreach ($sections as $name => $v) {
        $s = serialize($v);
        file_put_contents("$o/hashes.txt", md5($s) . ' ' . strlen($s) . " $name\n", FILE_APPEND);
        $h = gzopen("$o/$name.gz", 'wb1');
        gzwrite($h, $s);
        gzclose($h);
    }
    $r = \Psalm\Internal\Analyzer\TraitBodyReplays::class;
    $j = (new ReflectionProperty($r, 'journals'))->getValue();
    $q = \Psalm\Internal\Analyzer\InheritedBodySummaries::class;
    $l = "replays " . ($r::$replay_count + (class_exists($q) ? $q::$replay_count : 0)) . "\n";
    foreach ($j as $k => [$journal, $count, $confirmed]) {
        $l .= "journal $count " . (int) $confirmed . ' ' . (int) $journal?->is_incomplete . " $k\n";
    }
    foreach ($GLOBALS['cb_no_key'] ?? [] as $k => $n) {
        $l .= "nokey $n $k\n";
    }
    foreach ($GLOBALS['cb_why'] ?? [] as $k => $n) {
        $l .= "why $n $k\n";
    }
    foreach ($GLOBALS['cb_seconds'] ?? [] as $k => $n) {
        $l .= sprintf("seconds %.2f %s\n", $n / 1e9, $k);
    }
    $l .= 'hooks ' . implode(' ', $codebase->plugin_hooks) . "\n";
    file_put_contents("$o/stats.txt", $l);
})($codebase);
