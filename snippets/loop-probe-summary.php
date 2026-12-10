<?php
// Summary of the loop-pass probe: php loop-probe-summary.php <dir> where <dir> holds off.jsonl, on.jsonl,
// off.json, on.json (Psalm JSON reports). OFF = master behaviour, ON = the pass skip.

$dir = $argv[1];

/** @return array<int, array> */
function load(string $f): array {
    $out = [];
    foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $l) {
        $e = json_decode($l, true);
        if ($e) {
            $out[$e['id']] = $e;
        }
    }
    return $out;
}

$names = [
    'S1' => 'foreach/cond var bound by ref', 'S2' => 'var from before the loop changed',
    'S3' => 'var defined in the loop (new start type)', 'S4' => 'clause on written var dropped',
    'S5' => 'var unset in loop', 'S6' => 'var possibly defined', 'S7' => 'var defined only at continue',
    'force' => 'forced (widening / data flow)',
];

foreach (['off', 'on'] as $m) {
    $e = load("$dir/$m.jsonl");
    $loops = count($e);
    $bodies = 0;
    $top_ms = 0.0;
    $by_depth = [];
    foreach ($e as $x) {
        $bodies += count($x['times']);
        $by_depth[$x['depth']]['n'] = ($by_depth[$x['depth']]['n'] ?? 0) + 1;
        $by_depth[$x['depth']]['bodies'] = ($by_depth[$x['depth']]['bodies'] ?? 0) + count($x['times']);
        if ($x['parent'] === null) {
            $top_ms += $x['total'];
        }
    }
    ksort($by_depth);
    printf("## %s: %d multi-pass loop analyses, %d body analyses (%.2f per loop), top-level loop time %.1f s\n",
        strtoupper($m), $loops, $bodies, $loops ? $bodies / $loops : 0, $top_ms / 1000);
    foreach ($by_depth as $d => $v) {
        printf("   depth %d: %d analyses, %d bodies (%.2f)\n", $d, $v['n'], $v['bodies'], $v['bodies'] / $v['n']);
    }
    $all[$m] = $e;
}

// why the extra passes of master happen
$e = $all['off'];
$reason_n = [];
$reason_ms = [];
$extra = 0;
$extra_top_ms = 0.0;
$skippable = 0;
$skippable_top_ms = 0.0;
$combo = [];
foreach ($e as $x) {
    for ($j = 1; $j < count($x['times']); $j++) {
        $r = $x['reasons'][$j - 1] ?? [];
        $extra++;
        $ms = $x['parent'] === null ? $x['times'][$j] : 0.0;
        $extra_top_ms += $ms;
        $sites = [];
        $all_star = $r !== [];
        foreach ($r as $tag) {
            $site = explode(':', $tag)[0];
            $sites[$site] = true;
            if (!str_ends_with($tag, '*')) {
                $all_star = false;
            }
        }
        if ($all_star) {
            $skippable++;
            $skippable_top_ms += $ms;
        }
        ksort($sites);
        $k = implode('+', array_keys($sites)) ?: '(none)';
        $combo[$k]['n'] = ($combo[$k]['n'] ?? 0) + 1;
        $combo[$k]['ms'] = ($combo[$k]['ms'] ?? 0) + $ms;
        foreach ($sites as $s => $_) {
            $reason_n[$s] = ($reason_n[$s] ?? 0) + 1;
            $reason_ms[$s] = ($reason_ms[$s] ?? 0) + $ms;
        }
    }
}
printf("\n## Extra passes of master: %d, %.1f s at top level\n", $extra, $extra_top_ms / 1000);
printf("   all triggers overwritten-first (skipped by the branch): %d passes (%.0f%%), %.1f s at top level\n",
    $skippable, $extra ? 100 * $skippable / $extra : 0, $skippable_top_ms / 1000);
arsort($reason_n);
echo "\n| trigger | passes | top-level s |\n|---|---:|---:|\n";
foreach ($reason_n as $s => $n) {
    printf("| %s %s | %d | %.1f |\n", $s, $names[$s] ?? '', $n, $reason_ms[$s] / 1000);
}
uasort($combo, fn($a, $b) => $b['n'] <=> $a['n']);
echo "\n| trigger combination | passes | top-level s |\n|---|---:|---:|\n";
foreach (array_slice($combo, 0, 15, true) as $k => $v) {
    printf("| %s | %d | %.1f |\n", $k, $v['n'], $v['ms'] / 1000);
}

// most common trigger variables
$vars = [];
foreach ($e as $x) {
    foreach ($x['reasons'] as $r) {
        foreach ($r as $tag) {
            if (str_starts_with($tag, 'S')) {
                $v = preg_replace('/\[.*|->.*/', '', substr($tag, strpos($tag, ':') + 1));
                $vars[rtrim($v, '*')] = ($vars[rtrim($v, '*')] ?? 0) + 1;
            }
        }
    }
}
arsort($vars);
echo "\nTop trigger variables: ";
foreach (array_slice($vars, 0, 25, true) as $v => $n) {
    echo "$v=$n ";
}
echo "\n";

// why the trigger variables aren't skippable, and whether each extra pass changed anything (types at its end, issues)
$sig = [];
$redundant_n = 0;
$redundant_ms = 0.0;
$with_hs = 0;
foreach ($e as $x) {
    if (!isset($x['hs'])) {
        continue;
    }
    for ($j = 1; $j < count($x['times']); $j++) {
        $r = $x['reasons'][$j - 1] ?? [];
        $classes = [];
        foreach ($r as $tag) {
            if (preg_match('/^S\d:.*?(#\w+|\*)$/', $tag, $m)) {
                $classes[$m[1]] = true;
            } elseif (!str_starts_with($tag, 'S')) {
                $classes[$tag] = true;
            }
        }
        ksort($classes);
        $k = implode(' ', array_keys($classes)) ?: '(none)';
        $same = isset($x['hs'][$j]) && $x['hs'][$j] === $x['hs'][$j - 1];
        $ms = $x['parent'] === null ? $x['times'][$j] : 0.0;
        $with_hs++;
        $sig[$k]['n'] = ($sig[$k]['n'] ?? 0) + 1;
        $sig[$k]['same'] = ($sig[$k]['same'] ?? 0) + ($same ? 1 : 0);
        $sig[$k]['ms'] = ($sig[$k]['ms'] ?? 0) + $ms;
        $sig[$k]['same_ms'] = ($sig[$k]['same_ms'] ?? 0) + ($same ? $ms : 0);
        if ($same) {
            $redundant_n++;
            $redundant_ms += $ms;
        }
    }
}
printf("\n## Extra passes ending with the same types and issues as the pass before (useless in hindsight): %d of %d, %.1f s at top level\n",
    $redundant_n, $with_hs, $redundant_ms / 1000);
echo "Classes: * overwritten first, #append \$a[] =, #offset \$a[k] =, #inc, #concat, #op, #self \$a = f(\$a), #other plain assignment\n"
    . "not first, #jump assigned first after a break/continue, #read read first, #branch first in an if/switch/try, #innerloop\n"
    . "first in an inner loop, #cond in the loop condition, #prop property, #destructure\n";
uasort($sig, fn($a, $b) => $b['ms'] <=> $a['ms']);
echo "\n| trigger classes | passes | useless | top-level s | useless top-level s |\n|---|---:|---:|---:|---:|\n";
foreach (array_slice($sig, 0, 30, true) as $k => $v) {
    printf("| %s | %d | %d | %.1f | %.1f |\n", $k, $v['n'], $v['same'], $v['ms'] / 1000, $v['same_ms'] / 1000);
}

// inner loops analysed again with the same entry context
$same_ms = 0.0;
$same_n = 0;
$inner_n = 0;
$inner_ms = 0.0;
foreach ($e as $x) {
    if ($x['same'] === null) {
        continue;
    }
    $inner_n++;
    $has_same_ancestor = false;
    for ($p = $x['parent']; $p !== null && isset($e[$p]); $p = $e[$p]['parent']) {
        if ($e[$p]['same'] === true) {
            $has_same_ancestor = true;
        }
    }
    if ($x['same'] === true && !$has_same_ancestor) {
        $same_n++;
        $same_ms += $x['total'];
    }
}
printf("\n## Inner loops analysed again: %d; same entry context as the last time: %d, %.1f s (no nested double count)\n",
    $inner_n, $same_n, $same_ms / 1000);

// passes saved by the branch, per loop
$off_bodies = array_sum(array_map(fn($x) => count($x['times']), $all['off']));
$on_bodies = array_sum(array_map(fn($x) => count($x['times']), $all['on']));
printf("\n## Body analyses in multi-pass loops: master %d, branch %d (%+.1f%%)\n",
    $off_bodies, $on_bodies, $off_bodies ? 100 * ($on_bodies - $off_bodies) / $off_bodies : 0);

// issues
$key = fn(array $i): string => "{$i['file_name']}:{$i['line_from']}:{$i['column_from']} {$i['type']} {$i['message']}";
$iss = [];
foreach (['off', 'on'] as $m) {
    $r = json_decode((string) @file_get_contents("$dir/$m.json"), true) ?: [];
    $iss[$m] = array_count_values(array_map($key, $r));
    printf("Issues %s: %d\n", $m, count($r));
}
$diff = [];
foreach ($iss['off'] + $iss['on'] as $k => $_) {
    $d = ($iss['on'][$k] ?? 0) - ($iss['off'][$k] ?? 0);
    if ($d) {
        $diff[] = sprintf('%+d %s', $d, $k);
    }
}
printf("## Issue differences branch vs master: %d\n%s\n", count($diff), implode("\n", array_slice($diff, 0, 200)));
