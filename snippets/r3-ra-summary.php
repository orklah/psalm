<?php
// r3-ra-summary.php <RA_OUT dir> [<project root to strip>]: summary of the r3-ra-apply.php probes.
[, $dir] = $argv;
$strip = $argv[2] ?? '';

$rows = [];
foreach (glob($dir . '/traits-*.jsonl') as $f) {
    foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) {
        $rows[] = json_decode($l, true);
    }
}

$s = static fn(int $ns): string => sprintf('%.2f s', $ns / 1e9);
$indep = static function (array $syn): bool {
    return $syn['this'] + $syn['self'] + $syn['static'] + $syn['parent'] + $syn['class_const'] + $syn['dyn']
        + $syn['doc_self'] === 0;
};

$total = 0;
$repeat = 0;
$repeat_indep = 0;
$repeat_indep_same = 0;
$repeat_same = 0;
$first = [];
$by_trait = [];
$n_repeat = 0;
$n_repeat_indep = 0;
$n_repeat_indep_same = 0;
foreach ($rows as $r) {
    $k = strtolower($r['trait'] . '::' . $r['m']);
    $total += $r['ns'];
    $t = &$by_trait[strtolower($r['trait'])];
    $t ??= ['trait' => $r['trait'], 'users' => [], 'ns' => 0, 'repeat_ns' => 0, 'indep_same_ns' => 0];
    $t['users'][strtolower($r['user'])] = true;
    $t['ns'] += $r['ns'];
    if (!isset($first[$k])) {
        $first[$k] = $r;
        unset($t);
        continue;
    }
    $n_repeat++;
    $repeat += $r['ns'];
    $t['repeat_ns'] += $r['ns'];
    $same = $r['th'] === $first[$k]['th'];
    if ($same) {
        $repeat_same += $r['ns'];
    }
    if ($indep($r['syn'])) {
        $n_repeat_indep++;
        $repeat_indep += $r['ns'];
        if ($same) {
            $n_repeat_indep_same++;
            $repeat_indep_same += $r['ns'];
            $t['indep_same_ns'] += $r['ns'];
        }
    }
    unset($t);
}

echo "TRAITS: " . count($rows) . " trait-method analyses, " . count($first) . " distinct trait methods, "
    . count($by_trait) . " traits\n";
echo "  total trait-method time      " . $s($total) . "\n";
echo "  repeats (2nd+ user)          " . $s($repeat) . " ($n_repeat analyses)\n";
echo "  repeats, same types as 1st   " . $s($repeat_same) . "\n";
echo "  repeats, body class-indep.   " . $s($repeat_indep) . " ($n_repeat_indep)\n";
echo "  ... and same types as 1st    " . $s($repeat_indep_same) . " ($n_repeat_indep_same)\n";

usort($by_trait, static fn(array $a, array $b): int => $b['repeat_ns'] <=> $a['repeat_ns']);
echo "\nTop traits by repeat time (users, total, repeat, class-indep+same-types repeat)\n";
foreach (array_slice($by_trait, 0, 30) as $t) {
    printf("  %-70s %4d %9s %9s %9s\n", $t['trait'], count($t['users']), $s($t['ns']), $s($t['repeat_ns']),
        $s($t['indep_same_ns']));
}

// heaviest trait methods
$by_m = [];
foreach ($rows as $r) {
    $k = $r['trait'] . '::' . $r['m'];
    $m = &$by_m[$k];
    $m ??= ['k' => $k, 'n' => 0, 'ns' => 0, 'syn' => $r['syn'], 'ths' => []];
    $m['n']++;
    $m['ns'] += $r['ns'];
    $m['ths'][$r['th']] = true;
    unset($m);
}
usort($by_m, static fn(array $a, array $b): int => $b['ns'] <=> $a['ns']);
echo "\nTop trait methods (analyses, time, distinct type hashes, indep, syntax)\n";
foreach (array_slice($by_m, 0, 30) as $m) {
    $syn = $m['syn'];
    printf("  %-80s %4d %9s %4d %s this=%d self=%d static=%d parent=%d dyn=%d doc=%d loops=%d\n", $m['k'], $m['n'],
        $s($m['ns']), count($m['ths']), $indep($syn) ? 'I' : '-', $syn['this'], $syn['self'], $syn['static'],
        $syn['parent'], $syn['dyn'], $syn['doc_self'], $syn['loops']);
}

// ---------------------------------------------------------------- loops
$loops = [];
foreach (glob($dir . '/loops-*.json') as $f) {
    foreach (json_decode(file_get_contents($f), true) as $r) {
        $k = $r['file'] . ':' . $r['line'];
        if (isset($loops[$k])) {
            foreach (['calls', 'calls_top', 'extra', 'extra_top', 'ns', 'ns_top', 'extra_ns_top'] as $f2) {
                $loops[$k][$f2] += $r[$f2];
            }
        } else {
            $loops[$k] = $r;
        }
    }
}
$top_ns = $extra_ns = $calls_top = $calls = $extra_top = $extra = 0;
$hist = [];
foreach ($loops as $r) {
    $top_ns += $r['ns_top'];
    $extra_ns += $r['extra_ns_top'];
    $calls_top += $r['calls_top'];
    $calls += $r['calls'];
    $extra_top += $r['extra_top'];
    $extra += $r['extra'];
    $mult = $r['calls_top'] ? $r['calls'] / $r['calls_top'] : 0;
    $hist[$r['max_depth']] = ($hist[$r['max_depth']] ?? 0) + 1;
}
echo "\nLOOPS: " . count($loops) . " loop places; top-level analyses $calls_top, all analyses $calls (incl. nested re-entries)\n";
echo "  top-level loop time          " . $s($top_ns) . "\n";
echo "  ... after the first pass     " . $s($extra_ns) . " (extra passes of top-level loops, incl. nested work)\n";
echo "  extra body passes: top-level $extra_top, all $extra\n";
ksort($hist);
echo "  places by max nesting depth: " . json_encode($hist) . "\n";

uasort($loops, static fn(array $a, array $b): int => $b['extra_ns_top'] <=> $a['extra_ns_top']);
echo "\nTop loops by time after the first pass (top-level calls, all calls, extra passes top/all, max extra/call, depth, top ns, extra ns)\n";
foreach (array_slice($loops, 0, 40) as $r) {
    printf("  %-90s %4d %5d %4d/%5d %3d %d %9s %9s  %s\n", str_replace($strip, '', $r['file']) . ':' . $r['line'],
        $r['calls_top'], $r['calls'], $r['extra_top'], $r['extra'], $r['max_extra'], $r['max_depth'],
        $s($r['ns_top']), $s($r['extra_ns_top']), $r['fn']);
}
uasort($loops, static fn(array $a, array $b): int => $b['calls'] <=> $a['calls']);
echo "\nTop loops by analyses (nested re-entries)\n";
foreach (array_slice($loops, 0, 20) as $r) {
    printf("  %-90s %4d %6d %5d %d %9s  %s\n", str_replace($strip, '', $r['file']) . ':' . $r['line'],
        $r['calls_top'], $r['calls'], $r['extra'], $r['max_depth'], $s($r['ns']), $r['fn']);
}
