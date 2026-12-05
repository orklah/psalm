<?php
// mm-summary.php <dir>: markdown of the MmProbe output, from <dir>/<project>/probe/psalm-head-*.json (largest file).
[, $dir] = $argv;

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
    $cpu = (float) $d['cpu_ms'];
    $pct = static fn(float $v): string => sprintf('%.0f ms (%.1f %%)', $v, 100 * $v / $cpu);
    echo "Process CPU: " . sprintf('%.0f', $cpu) . " ms\n\n```\n";
    foreach ($d['counters'] as $k => $v) {
        echo str_ends_with($k, 'ms') || str_contains($k, '_ms_') ? "$k: {$pct($v)}\n" : "$k: $v\n";
    }
    echo "```\n\n### Top-level trees\n\n| Method | Trees | Time |\n|---|---|---|\n";
    foreach ($d['top'] as $l => [$n, $ms]) {
        echo "| `$l` | $n | {$pct($ms)} |\n";
    }
    foreach (['by_self' => 'Own time (body without followed methods)', 'by_dup' => 'Analyzed again in the same tree'] as $k => $t) {
        echo "\n### $t\n\n| Method | Calls | Incl. | Self | Dups | Dup time |\n|---|---|---|---|---|---|\n";
        foreach ($d[$k] as $l => $m) {
            echo "| `$l` | {$m['calls']} | {$pct($m['ms'])} | {$pct($m['self_ms'])} | {$m['dup']} | {$pct($m['dup_ms'])} |\n";
        }
    }
    echo "\n";
}
