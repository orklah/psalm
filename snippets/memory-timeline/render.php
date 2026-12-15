<?php

// php render.php <out.html> <run dir>...: one page from the artifacts of memory-timeline.yml (one directory per run).
/**
 * The stages and steps of a version of Psalm without --debug-performance=PATH, from the call stacks of prepend.php
 *
 * @param list<string> $samples
 */
function profileFromSamples(array $samples): array
{
    [, $start, $pid] = explode(' ', $samples[0]);
    $spans = ['stages' => [], 'steps' => []];
    $end = 0.0;
    foreach (array_slice($samples, 1) as $line) {
        [$t, , , $stage, $step] = explode(' ', $line);
        $end = ((float) $t - (float) $start) * 1e6;
        foreach (['stages' => $stage, 'steps' => $step] as $kind => $name) {
            $last = array_key_last($spans[$kind]);
            if ($last !== null) {
                $spans[$kind][$last]['wall_us'] = $end - $spans[$kind][$last]['start_us'];
            }
            if ($last === null || $spans[$kind][$last]['name'] !== $name) {
                $spans[$kind][] = ['name' => $name, 'start_us' => $last === null ? 0.0 : $end, 'wall_us' => 0.0];
            }
        }
    }

    return [
        'env' => ['start_unix_ns' => (float) $start * 1e9, 'pid' => (int) $pid],
        'totals' => ['wall_us' => $end],
        'stages' => $spans['stages'],
        'steps' => array_values(array_filter($spans['steps'], static fn(array $s): bool => $s['name'] !== '-')),
    ];
}

[, $out] = $argv;
$runs = [];
foreach (array_slice($argv, 2) as $dir) {
    $meta = json_decode(file_get_contents("$dir/meta.json"), true, 512, JSON_THROW_ON_ERROR);
    $samples = file("$dir/heap.txt", FILE_IGNORE_NEW_LINES);
    $profile = is_file("$dir/profile.json")
        ? json_decode(file_get_contents("$dir/profile.json"), true, 512, JSON_THROW_ON_ERROR)
        : profileFromSamples($samples);
    $t0 = $profile['env']['start_unix_ns'] / 1e9;
    $main = $profile['env']['pid'];
    $mb = static fn(float $bytes): float => round($bytes / 1048576, 1);

    $used = $reserved = $rss = $pss = [];
    foreach ($samples as $line) {
        if ($line[0] === '#') {
            continue;
        }
        [$t, $u, $r] = array_map('floatval', explode(' ', $line));
        $used[] = [round($t - $t0, 2), $mb($u)];
        $reserved[] = [round($t - $t0, 2), $mb($r)];
    }
    // the processes of one round are read one after the other: a round ends when a pid comes back
    $round = [];
    $flush = static function () use (&$round, &$pss): void {
        if ($round !== []) {
            $pss[] = [reset($round)[0], round(array_sum(array_column($round, 1)), 1)];
        }
        $round = [];
    };
    foreach (file("$dir/rss.txt", FILE_IGNORE_NEW_LINES) as $line) {
        [$t, $pid, , $r, $p] = array_map('floatval', explode(' ', $line));
        $t = round($t - $t0, 2);
        if ((int) $pid === $main) {
            $rss[] = [$t, round($r / 1024, 1)];
        }
        if (isset($round[(int) $pid])) {
            $flush();
        }
        if ($p >= 0) {
            $round[(int) $pid] = [$t, $p / 1024];
        }
    }
    $flush();

    $series = [
        ['name' => 'PHP utilisée', 'points' => $used],
        ['name' => 'PHP réservée', 'points' => $reserved],
        ['name' => 'RSS du process principal', 'points' => $rss],
    ];
    if ($meta['threads'] > 1) {
        $series[] = ['name' => 'PSS de tous les process', 'points' => $pss];
    }
    $spans = static fn(array $items): array => array_map(
        static fn(array $i): array => [$i['name'], round($i['start_us'] / 1e6, 3), round($i['wall_us'] / 1e6, 3)],
        $items,
    );
    $runs[] = $meta + [
        'wall' => $profile['totals']['wall_us'] / 1e6,
        'stages' => $spans($profile['stages']),
        'steps' => $spans($profile['steps']),
        'series' => $series,
    ];
}
$json = json_encode($runs, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
file_put_contents($out, str_replace('/*DATA*/[]', $json, file_get_contents(__DIR__ . '/template.html')));
