<?php

// php sampler.php <out> <stop file>: every 0.2 s, one line per PHP process running psalm/psalm:
// "unix_time pid ppid rss_kb pss_kb" (Linux only).
[, $out, $stop] = $argv;
$handle = fopen($out, 'wb');
while (!file_exists($stop)) {
    $start = microtime(true);
    foreach (glob('/proc/[0-9]*', GLOB_NOSORT) as $dir) {
        $args = explode("\0", (string) @file_get_contents("$dir/cmdline"));
        if (!str_starts_with(basename($args[0]), 'php') || !preg_grep('~psalm/psalm$~', $args)) {
            continue;
        }
        $status = (string) @file_get_contents("$dir/status");
        if (!preg_match('/^VmRSS:\s+(\d+)/m', $status, $rss) || !preg_match('/^PPid:\s+(\d+)/m', $status, $ppid)) {
            continue;
        }
        $now = microtime(true);
        $rollup = (string) @file_get_contents("$dir/smaps_rollup");
        $pss = preg_match('/^Pss:\s+(\d+)/m', $rollup, $m) ? $m[1] : '-1';
        fwrite($handle, sprintf("%.3f %d %d %d %d\n", $now, (int) basename($dir), $ppid[1], $rss[1], $pss));
    }
    usleep(max(1_000, (int) (200_000 - (microtime(true) - $start) * 1e6)));
}
