<?php
// limits.php <psalm dir> NAME=value,... : overrides thresholds of the taint resolver
$f = "$argv[1]/src/Psalm/Internal/Codebase/TaintFlowResolution.php";
$c = file_get_contents($f);
foreach (explode(',', $argv[2]) as $pair) {
    [$name, $value] = explode('=', $pair);
    $c = preg_replace("/(private const $name = )\\d+;/", '${1}' . $value . ';', $c, -1, $n);
    if ($n !== 1) { fwrite(STDERR, "not found: $name\n"); exit(1); }
}
file_put_contents($f, $c);
