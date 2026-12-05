<?php
// ab-summary.php <dir of ab-reduce json files>: markdown summary, one table per PR.
$rows = [];
foreach (glob($argv[1] . '/*.json') ?: [] as $f) {
    $r = json_decode(file_get_contents($f), true);
    if (isset($r['pr'])) {
        $rows[$r['pr']][$r['project']] = $r;
    }
}
ksort($rows);

$pct = static fn(?float $b, ?float $h): string
    => $b === null || $h === null || $b == 0.0 ? '' : sprintf(' (%+.1f%%)', 100 * ($h - $b) / $b);
$num = static fn(?float $v, int $d = 1): string => $v === null ? '–' : number_format($v, $d, '.', ' ');

echo "# Cache PRs: excimer A/B (merge-base vs PR head)\n\n";
echo "CPU = excimer samples of the analysis process (0.5 ms each). Target = samples whose stack contains the frames"
    . " the PR changes, so a drop there is the PR's own gain, independent of runner noise on the total.\n";
foreach ($rows as $pr => $projects) {
    ksort($projects);
    echo "\n## [#$pr](https://github.com/vimeo/psalm/pull/$pr)\n\n";
    $labels = array_keys(reset($projects)['sides']['base']['targets_s']);
    echo '| Project | Psalm MB base → head | CPU s base → head |';
    foreach ($labels as $l) {
        echo " $l: s base → head (share of base CPU) |";
    }
    echo "\n|:--|--:|--:|" . str_repeat('--:|', count($labels)) . "\n";
    foreach ($projects as $name => $r) {
        $b = $r['sides']['base'];
        $h = $r['sides']['head'];
        if ($b['status'] !== 'ok' || $h['status'] !== 'ok') {
            echo "| $name | {$b['status']} / {$h['status']} | | " . str_repeat('|', count($labels)) . "\n";
            continue;
        }
        echo "| $name | {$num($b['psalm_mb'])} → {$num($h['psalm_mb'])}{$pct($b['psalm_mb'], $h['psalm_mb'])}"
            . " | {$num($b['samples_s'])} → {$num($h['samples_s'])}{$pct($b['samples_s'], $h['samples_s'])} |";
        foreach ($labels as $l) {
            $tb = $b['targets_s'][$l];
            $th = $h['targets_s'][$l];
            $share = $b['samples_s'] > 0 ? sprintf('%.2f%%', 100 * $tb / $b['samples_s']) : '';
            echo " {$num($tb, 2)} → {$num($th, 2)}{$pct($tb, $th)} ($share) |";
        }
        echo "\n";
    }
}
