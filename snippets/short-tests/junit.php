<?php
// Distribution of the time of the test cases. Usage: php junit.php LABEL JUNIT_FILE
$times = [];
foreach ((new SimpleXMLElement(file_get_contents($argv[2])))->xpath('//testcase') as $case) {
    $times[] = 1000 * (float) $case['time'];
}
sort($times);
$n = count($times);
$at = static fn(float $q): float => $times[(int) floor($q * ($n - 1))];
printf(
    "TIMES %-10s cases %d, sum %.1f s, mean %.0f ms, min %.0f, p10 %.0f, p50 %.0f, p90 %.0f, p99 %.0f, max %.0f\n",
    $argv[1], $n, array_sum($times) / 1000, array_sum($times) / $n,
    $times[0], $at(.1), $at(.5), $at(.9), $at(.99), $times[$n - 1],
);
