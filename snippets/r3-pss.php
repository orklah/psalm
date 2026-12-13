<?php
// Samples once per second the processes whose command line contains $argv[1]: max over time of the sum of Pss and of
// the process count. Writes "max_pss_mb max_procs" to $argv[2] after each sample, until the file $argv[3] exists.
// One process, no forks, so it takes almost no CPU from the processes it measures.
[$_, $pattern, $out, $stop] = $argv;
$max_pss = 0;
$max_n = 0;
while (!file_exists($stop)) {
    $pss = 0;
    $n = 0;
    foreach (glob('/proc/[0-9]*', GLOB_ONLYDIR) ?: [] as $d) {
        $cmd = @file_get_contents("$d/cmdline");
        if ($cmd === false || $cmd === '' || strpos($cmd, $pattern) === false || strpos($cmd, 'r3-pss.php') !== false) {
            continue;
        }
        $roll = @file_get_contents("$d/smaps_rollup");
        if ($roll !== false && preg_match('/^Pss:\s+(\d+)/m', $roll, $m)) {
            $pss += (int) $m[1];
            $n++;
        }
    }
    $max_pss = max($max_pss, intdiv($pss, 1024));
    $max_n = max($max_n, $n);
    file_put_contents($out, "$max_pss $max_n\n");
    sleep(1);
}
