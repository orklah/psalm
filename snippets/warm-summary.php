<?php
// warm-summary.php <dir with <project>/runs.jsonl>: base vs head per scenario (best of its runs).
echo "# Warm-cache A/B (merge-base vs PR head, --threads=1)\n\n";
echo "cold = first run, fills the cache; warm = best of 3 unchanged re-runs; changed = best of 2 runs after one"
    . " analysed file changed. CPU = user + sys s; MB = Psalm's own peak; RSS = /usr/bin/time; cache = size after.\n";
$pct = static fn($b, $h): string => !$b ? '' : sprintf(' (%+.1f%%)', 100 * ($h - $b) / $b);
foreach (glob($argv[1] . '/*/runs.jsonl') ?: [] as $f) {
    $project = basename(dirname($f));
    $runs = array_map(static fn(string $l) => json_decode($l, true), file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
    $by = [];
    foreach ($runs as $r) {
        $scenario = preg_replace('/\d+$/', '', $r['label']);
        $by[$scenario][$r['side']][] = $r;
    }
    echo "\n## $project\n\n| Scenario | wall s base → head | CPU s base → head | Psalm MB base → head | RSS MB base → head | cache MB base → head | exit codes |\n";
    echo "|:--|--:|--:|--:|--:|--:|:--|\n";
    foreach ($by as $scenario => $sides) {
        $best = static function (array $rs): array {
            usort($rs, static fn($a, $b) => $a['cpu'] <=> $b['cpu']);
            return $rs[0];
        };
        $b = $best($sides['base'] ?? [[]]);
        $h = $best($sides['head'] ?? [[]]);
        $rss = static fn($r) => isset($r['max_rss_kb']) ? round($r['max_rss_kb'] / 1024) : null;
        $cache = static fn($r) => isset($r['cache_kb']) ? round($r['cache_kb'] / 1024, 1) : null;
        $codes = implode(',', array_map(static fn($r) => $r['rc'], array_merge($sides['base'] ?? [], $sides['head'] ?? [])));
        printf("| %s | %s → %s%s | %s → %s%s | %s → %s%s | %s → %s%s | %s → %s%s | %s |\n", $scenario,
            $b['wall'] ?? '–', $h['wall'] ?? '–', $pct($b['wall'] ?? 0, $h['wall'] ?? 0),
            $b['cpu'] ?? '–', $h['cpu'] ?? '–', $pct($b['cpu'] ?? 0, $h['cpu'] ?? 0),
            $b['psalm_mb'] ?? '–', $h['psalm_mb'] ?? '–', $pct($b['psalm_mb'] ?? 0, $h['psalm_mb'] ?? 0),
            $rss($b) ?? '–', $rss($h) ?? '–', $pct($rss($b), $rss($h)),
            $cache($b) ?? '–', $cache($h) ?? '–', $pct($cache($b), $cache($h)), $codes);
    }
}
