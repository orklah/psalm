<?php

// php ab-summary.php <out dir> <run name>...: one line per run ("<side>-<round>"), then the issues that differ between
// the sides: those every run of one side reports and no run of the other does, next to the noise within a side.
$dir = $argv[1];
$issues = [];
foreach (array_slice($argv, 2) as $name) {
    $profile = json_decode((string) @file_get_contents("$dir/$name.profile.json"), true);
    $report = json_decode((string) @file_get_contents("$dir/$name.report.json"), true);
    if (!is_array($profile) || !is_array($report)) {
        echo "RESULT $name FAILED\n";
        continue;
    }
    $t0 = $profile['env']['start_unix_ns'] / 1e9;
    $rounds = [];
    $round = [];
    foreach (file("$dir/$name.rss.txt", FILE_IGNORE_NEW_LINES) as $line) {
        [$t, $pid, , , $pss] = explode(' ', $line);
        if (isset($round[$pid])) {
            $rounds[] = $round;
            $round = [];
        }
        $round[$pid] = [(float) $t - $t0, max(0, (int) $pss) / 1024];
    }
    $rounds[] = $round;
    $peak = [0, 0];
    $analysis = 0;
    $stage = array_column($profile['stages'], null, 'name');
    foreach ($rounds as $round) {
        $sum = array_sum(array_column($round, 1));
        $t = reset($round)[0];
        $peak = $sum > $peak[0] ? [$sum, $t] : $peak;
        if ($t < $stage['analysis.merge']['start_us'] / 1e6) {
            $analysis = max($analysis, $sum);
        }
    }
    $pool = array_column($profile['pools'], null, 'role')['analysis'];
    $grow = array_map(static fn(array $w): int => intdiv($w['peak_growth_bytes'], 1048576), $pool['workers']);
    printf(
        "RESULT %s wall=%.1f cpu=%.1f files=%.1f merge=%.1f taint=%.1f pss_peak=%d@%.0fs pss_analysis=%d"
            . " main_php_peak=%d payload=%d worker_growth=%s issues=%d\n",
        $name,
        $profile['totals']['wall_us'] / 1e6,
        ($profile['totals']['cpu_us'] + $profile['totals']['children_cpu_us']) / 1e6,
        $stage['analysis.files']['wall_us'] / 1e6,
        $stage['analysis.merge']['wall_us'] / 1e6,
        $stage['taint']['wall_us'] / 1e6,
        $peak[0],
        $peak[1],
        $analysis,
        $profile['totals']['php_peak_bytes'] / 1048576,
        $pool['payload_bytes'] / 1048576,
        implode('/', $grow),
        count($report),
    );
    $side = substr($name, 0, (int) strrpos($name, '-'));
    foreach ($report as $issue) {
        $key = "{$issue['type']} {$issue['file_path']}:{$issue['line_from']}:{$issue['column_from']} {$issue['message']}";
        $issues[$side][$name][$key] = true;
    }
}
foreach ($issues as $side => $runs) {
    $all = array_intersect_key(...array_values($runs), ...[reset($runs)]);
    $any = array_replace(...array_values($runs));
    echo "ISSUES $side: ", count($all), ' in every run, ', count($any), " in any\n";
    $stable[$side] = $all;
    $seen[$side] = $any;
}
foreach (array_keys($issues) as $side) {
    if ($side === 'base') {
        continue;
    }
    foreach ([['lost', 'base', $side], ['new', $side, 'base']] as [$label, $from, $to]) {
        $diff = array_keys(array_diff_key($stable[$from], $seen[$to]));
        $by_type = array_count_values(array_map(static fn(string $k): string => explode(' ', $k)[0], $diff));
        echo "DIFF $side $label: ", count($diff), ' ', json_encode($by_type), "\n";
        foreach (array_slice($diff, 0, 25) as $key) {
            echo '  ', substr($key, 0, 220), "\n";
        }
    }
}
