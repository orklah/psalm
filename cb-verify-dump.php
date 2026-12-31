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
    $sections['uses'] = [
        $codebase->code_use_graph->getCacheData()['edges'],
        $codebase->code_use_graph->getCacheData()['node_files'],
        $codebase->analyzer->getMixedMemberNames(),
        $codebase->file_reference_provider->getAllMethodParamUses(),
    ];
    $sections['mixed'] = $codebase->analyzer->getMixedCounts();
    foreach ($sections as $name => $v) {
        $s = serialize($v);
        file_put_contents("$o/hashes.txt", md5($s) . ' ' . strlen($s) . " $name\n", FILE_APPEND);
        $h = gzopen("$o/$name.gz", 'wb1');
        gzwrite($h, $s);
        gzclose($h);
    }
    $q = property_exists(\Psalm\Internal\Analyzer\TraitBodyReplays::class, "replay_count")
        ? \Psalm\Internal\Analyzer\TraitBodyReplays::class
        : "Psalm\\Internal\\Analyzer\\InheritedBodySummaries";
    $l = 'replays ' . $q::$replay_count . "\n";
    $why = $GLOBALS['cb_why'] ?? [];
    uasort($why, static fn(array $a, array $b): int => $b[1] <=> $a[1]);
    foreach ($why as $k => [$n, $ns, $methods]) {
        arsort($methods);
        $l .= sprintf("why %7.2f s %6d bodies  %s\n", $ns / 1e9, $n, $k);
        foreach (array_slice($methods, 0, 12) as $m => $t) {
            $l .= sprintf("      %7.2f s  %s\n", $t / 1e9, $m);
        }
    }
    $l .= 'hooks ' . implode(' ', $codebase->plugin_hooks) . "\n";
    file_put_contents("$o/stats.txt", $l);
})($codebase);
