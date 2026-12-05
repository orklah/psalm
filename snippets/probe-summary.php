<?php
// probe-summary.php <dir>: markdown of the probe counters, from <dir>/<project>/probe/*.json (largest psalm-head file)
// and <dir>/<project>/out/{base,head}/<project>.json (run-shard).
[, $dir] = $argv;

$pct = static fn(float $a, float $b): string => $b > 0 ? sprintf('%.1f %%', 100 * $a / $b) : '–';
$ms = static fn(float $v): string => sprintf('%.0f ms', $v);

foreach (glob("$dir/*", GLOB_ONLYDIR) as $pdir) {
    $project = basename($pdir);
    $files = glob("$pdir/probe/psalm-head-*.json") ?: [];
    usort($files, static fn($a, $b) => filesize($b) <=> filesize($a));
    echo "## $project\n\n";
    if (!$files) {
        echo "No probe output.\n\n";
        continue;
    }
    $d = json_decode(file_get_contents($files[0]), true);
    $c = $d['counters'] + array_fill_keys([
        'mut_calls', 'mut_top_ms', 'mut_repeat', 'mut_repeat_same', 'mut_repeat_diff', 'mut_saved_ms', 'mut_loose_same',
        'mut_loose_diff', 'mut_loose_saved_ms', 'gen_sends', 'gen_ms', 'gen_total_ms', 'gen_searched', 'gen_links',
        'gen_repeat', 'gen_repeat_ms', 'gen_repeat_same', 'gen_repeat_same_ms', 'node_calls', 'node_ms', 'node_present',
        'node_present_same', 'node_present_same_ms', 'compact_calls', 'compact_ms', 'compact_repeat',
        'compact_repeat_same', 'compact_repeat_same_ms', 'mut_nothis_same', 'mut_nothis_diff', 'mut_nothis_saved_ms',
        'gen_ids_sum', 'node_same_object', 'node_same_object_same', 'node_same_object_ms',
    ], 0);
    $cpu = (float) $d['cpu_ms'];

    $side = static function (string $s) use ($pdir, $project): string {
        $f = "$pdir/out/$s/$project.json";
        if (!is_file($f)) {
            return '–';
        }
        $j = json_decode(file_get_contents($f), true);
        $run = $j['runs'][0] ?? $j;
        return json_encode(array_intersect_key($run, array_flip(['wall', 'cpu', 'psalm_mb', 'rss_mb', 'status'])));
    };
    echo "Process CPU (probed run): {$ms($cpu)}. run-shard base: `{$side('base')}`, probed head: `{$side('head')}`.\n\n";

    echo "| Candidate | Calls | Time (% CPU) | Same input again | … and same output | Time of those (% CPU) |\n";
    echo "|---|---:|---:|---:|---:|---:|\n";
    printf("| Method mutations, strict key | %d | %s (%s) | %d | %d (%d differ) | %s (%s) |\n",
        $c['mut_calls'], $ms($c['mut_top_ms']), $pct($c['mut_top_ms'], $cpu), $c['mut_repeat'], $c['mut_repeat_same'],
        $c['mut_repeat_diff'], $ms($c['mut_saved_ms']), $pct($c['mut_saved_ms'], $cpu));
    printf("| Method mutations, key without \$this-> inputs (same delta) | %d | | | %d (%d differ) | %s (%s) |\n",
        $c['mut_calls'], $c['mut_loose_same'], $c['mut_loose_diff'], $ms($c['mut_loose_saved_ms']),
        $pct($c['mut_loose_saved_ms'], $cpu));
    printf("| Method mutations, key without the type of this nor its inputs (same delta) | %d | | | %d (%d differ) | %s (%s) |\n",
        $c['mut_calls'], $c['mut_nothis_same'], $c['mut_nothis_diff'], $ms($c['mut_nothis_saved_ms']),
        $pct($c['mut_nothis_saved_ms'], $cpu));
    printf("| linkGeneratorSends walks (per send, same generator set) | %d | %s (%s), whole: %s | %d | %d | %s (%s) |\n",
        $c['gen_sends'], $ms($c['gen_ms']), $pct($c['gen_ms'], $cpu), $ms($c['gen_total_ms']), $c['gen_repeat'],
        $c['gen_repeat_same'], $ms($c['gen_repeat_same_ms']), $pct($c['gen_repeat_same_ms'], $cpu));
    printf("| addNode (node already there) | %d | %s (%s) | %d | %d | %s (%s) |\n",
        $c['node_calls'], $ms($c['node_ms']), $pct($c['node_ms'], $cpu), $c['node_present'], $c['node_present_same'],
        $ms($c['node_present_same_ms']), $pct($c['node_present_same_ms'], $cpu));
    printf("| addNode (same DataFlowNode object again) | %d | | %d | %d | %s (%s) |\n",
        $c['node_calls'], $c['node_same_object'], $c['node_same_object_same'], $ms($c['node_same_object_ms']),
        $pct($c['node_same_object_ms'], $cpu));
    printf("| getCompactState (same CodeLocation object) | %d | %s (%s) | %d | %d | %s (%s) |\n\n",
        $c['compact_calls'], $ms($c['compact_ms']), $pct($c['compact_ms'], $cpu), $c['compact_repeat'],
        $c['compact_repeat_same'], $ms($c['compact_repeat_same_ms']), $pct($c['compact_repeat_same_ms'], $cpu));
    printf("linkGeneratorSends: %d nodes searched in all, %d links; %d generator ids over the sends, %d distinct, at most %d sends per id.\n\n",
        $c['gen_searched'], $c['gen_links'], $c['gen_ids_sum'], $d['gen_distinct_ids'] ?? 0, $d['gen_max_sends_per_id'] ?? 0);
    echo 'Distinct types of this per mutated method (top): `' . json_encode($d['this_types'] ?? []) . "`\n\n";

    $methods = $d['by_method'];
    uasort($methods, static fn($a, $b) => $b['ms'] <=> $a['ms']);
    echo "Mutation calls by method (inclusive time, top 15):\n\n";
    echo "| Method | Calls | Time | Repeats | Same output | Saved (strict) | Saved (loose) | Saved (no this type) | Differ (no this type) |\n|---|---:|---:|---:|---:|---:|---:|---:|---:|\n";
    foreach (array_slice($methods, 0, 15, true) as $label => $m) {
        printf("| `%s` | %d | %s | %d | %d | %s | %s |\n", $label, $m['calls'], $ms($m['ms']), $m['repeat'],
            $m['repeat_same'], $ms($m['saved_ms']), $ms($m['loose_saved_ms']), $ms($m['nothis_saved_ms'] ?? 0),
            $m['nothis_diff'] ?? 0);
    }
    echo "\n";
}
