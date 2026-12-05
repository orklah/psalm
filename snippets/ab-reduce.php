<?php
// ab-reduce.php <pr> <project> <excimer dir> <run-shard out dir> <out json>
// Sums excimer samples per target label for the base and head runs, plus run-shard's memory, cpu and wall.
[, $pr, $project, $dir, $shardOut, $outFile] = $argv;
$targets = (require __DIR__ . '/ab-targets.php')[(int) $pr] ?? [];
$period = 0.0005;

$result = ['pr' => (int) $pr, 'project' => $project, 'sides' => []];
foreach (['base' => 'psalm-base', 'head' => 'psalm-head'] as $side => $prefix) {
    // The analysis is the largest profile of that checkout; the others are `psalm --help` probes.
    $files = glob("$dir/$prefix-*.collapsed") ?: [];
    usort($files, static fn(string $a, string $b): int => filesize($b) <=> filesize($a));
    $total = 0;
    $hits = array_fill_keys(array_keys($targets), 0);
    if ($files !== []) {
        $fh = fopen($files[0], 'r');
        while (($line = fgets($fh)) !== false) {
            $line = rtrim($line, "\n");
            $sp = strrpos($line, ' ');
            if ($sp === false) {
                continue;
            }
            $n = (int) substr($line, $sp + 1);
            $stack = substr($line, 0, $sp);
            $total += $n;
            foreach ($targets as $label => $re) {
                if (preg_match($re, $stack)) {
                    $hits[$label] += $n;
                }
            }
        }
        fclose($fh);
    }
    $shard = is_file("$shardOut/$side/$project.json")
        ? json_decode(file_get_contents("$shardOut/$side/$project.json"), true)
        : [];
    $result['sides'][$side] = [
        'status' => $shard['status'] ?? 'missing',
        'psalm_mb' => $shard['psalm_mb'] ?? null,
        'max_rss_kb' => $shard['max_rss_kb'] ?? null,
        'wall' => $shard['wall'] ?? null,
        'cpu' => $shard['cpu'] ?? null,
        'profile' => $files[0] ?? null,
        'samples_s' => $total * $period,
        'targets_s' => array_map(static fn(int $n): float => $n * $period, $hits),
    ];
}
file_put_contents($outFile, json_encode($result, JSON_PRETTY_PRINT));
