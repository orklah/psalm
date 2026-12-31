<?php
// Usage: php xhprof-summary.php raw.ser out.json > summary.md
// Aggregates xhprof's parent==>child edges per function: calls, inclusive and exclusive wall time,
// with the top callers and callees of each function (Blackfire-style), and prints markdown tables.
$raw = unserialize(file_get_contents($argv[1]));
$fn = [];
$edges = [];
$total = $raw['main()']['wt'];
$base = static fn(string $f): string => preg_replace('/@\d+$/', '', $f);
$init = static fn(): array => ['ct' => 0, 'incl' => 0, 'excl' => 0, 'mem' => 0];

foreach ($raw as $key => $m) {
    if ($key === 'main()') {
        $parent = null;
        $child = 'main()';
    } else {
        [$parent, $child] = explode('==>', $key);
    }
    $c = $base($child);
    $fn[$c] ??= $init();
    $fn[$c]['ct'] += $m['ct'];
    $fn[$c]['excl'] += $m['wt'];
    // A recursive call (f@1) is nested in an outer call of f: count its time once.
    if ($c === $child) {
        $fn[$c]['incl'] += $m['wt'];
        $fn[$c]['mem'] += $m['mu'] ?? 0;
    }
    if ($parent !== null) {
        $p = $base($parent);
        $fn[$p] ??= $init();
        $fn[$p]['excl'] -= $m['wt'];
        if ($p !== $c) {
            $edges[$p][$c] ??= ['ct' => 0, 'wt' => 0];
            $edges[$p][$c]['ct'] += $m['ct'];
            if ($c === $child) {
                $edges[$p][$c]['wt'] += $m['wt'];
            }
        }
    }
}

$callers = [];
foreach ($edges as $p => $cs) {
    foreach ($cs as $c => $e) {
        $callers[$c][$p] = $e;
    }
}
$top = static function (array $list, int $n): array {
    uasort($list, static fn($a, $b) => $b['wt'] <=> $a['wt']);
    return array_slice($list, 0, $n, true);
};
$out = [];
foreach ($fn as $name => $s) {
    $out[] = $s + [
        'name' => $name,
        'callers' => $top($callers[$name] ?? [], 8),
        'callees' => $top($edges[$name] ?? [], 12),
    ];
}
usort($out, static fn($a, $b) => $b['incl'] <=> $a['incl']);
// Keep the functions that matter; the long tail of tiny ones only bloats the file.
$kept = array_values(array_filter($out, static fn($s) => $s['incl'] >= $total / 10000 || $s['excl'] >= $total / 20000));
file_put_contents($argv[2], json_encode(['total_us' => $total, 'functions' => $kept], JSON_UNESCAPED_SLASHES));

$short = static fn(string $f): string => str_replace('Psalm\\Internal\\', '', $f);
$table = static function (string $title, string $key, int $n) use ($out, $total, $short): void {
    usort($out, static fn($a, $b) => $b[$key] <=> $a[$key]);
    echo "## $title\n\n| Excl. % | Incl. % | Excl. (s) | Incl. (s) | Calls | Function |\n|---:|---:|---:|---:|---:|---|\n";
    foreach (array_slice($out, 0, $n) as $s) {
        printf(
            "| %.1f | %.1f | %.2f | %.2f | %s | `%s` |\n",
            100 * $s['excl'] / $total,
            100 * $s['incl'] / $total,
            $s['excl'] / 1e6,
            $s['incl'] / 1e6,
            number_format($s['ct'], 0, '.', ' '),
            $short($s['name']),
        );
    }
    echo "\n";
};
printf("Total wall time under xhprof: %.1f s, %d functions\n\n", $total / 1e6, count($fn));
$table('Top 60 by exclusive time', 'excl', 60);
$table('Top 60 by inclusive time', 'incl', 60);
$table('Top 40 by call count', 'ct', 40);
