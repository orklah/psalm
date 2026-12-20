<?php
// Census of loop-seed.patch: which types still move at each pass of the loops
$runs = $again = $extra = $extra_again = $dfonly = 0; $by = []; $moves = []; $n_moves = []; $ex = []; $inner = [0, 0]; $hist = [];
$norm = fn(?string $t) => $t === null ? 'undefined' : preg_replace(['/\'[^\']*\'/', '/(?<![\w])-?\d+(?![\w])/', '/(\w+\\\\)+/'], ["'s'", 'N', ''], $t);
$kind = function (?string $o, string $n) use ($norm): string {
    if ($o === null) { return 'first defined in the loop'; }
    if (str_contains($n, 'mixed') && !str_contains($o, 'mixed')) { return 'becomes mixed'; }
    if ($norm($o) === $norm($n)) { return 'same kind, other literals'; }
    $a = explode('|', $norm($o)); $b = explode('|', $norm($n));
    if (preg_match('/int<|\bN\b/', $n) && preg_match('/^[\w<>,|\- N]*$/', $norm($n)) && !array_diff(array_map(fn($x) => preg_replace('/int<.*|N/', 'int', $x), $b), ['int'])) { return 'int range or literals grow'; }
    if (preg_match('/array|list/', $o) && preg_match('/array|list/', $n)) { return 'array content grows'; }
    if (in_array('null', $a, true) || in_array('null', $b, true)) { return 'nullable gains types'; }
    return 'other union grows';
};
foreach (file($argv[1]) as $l) {
    $c = json_decode($l, true); if (!$c) { continue; }
    $runs++; $extra += count($c['passes']); $hist[count($c['passes']) + 1] = ($hist[count($c['passes']) + 1] ?? 0) + 1;
    if ($c['again']) { $again++; $extra_again += count($c['passes']); }
    foreach ($c['passes'] as $i => $p) {
        $ms = ($c['passes'][$i + 1]['t'] ?? $c['ms']) - $p['t'];
        $w = $i === 0 ? 'pass 2' : 'pass 3+';
        $w .= $c['again'] ? ' (inner loop again)' : '';
        $real = array_filter($p['vars'], fn($v) => $v[0] !== $v[1]);
        if (!$real) { $k = $p['df'] ? 'data flow only' : 'no type change'; $by[$w][$k][0] = ($by[$w][$k][0] ?? 0) + 1; $by[$w][$k][1] = ($by[$w][$k][1] ?? 0) + $ms; continue; }
        $ks = [];
        foreach ($real as $v => [$o, $n]) { $ks[$kind($o, $n)] = true;
            if ($i > 0) { $key = (preg_match('/->|::/', $v) ? 'prop ' : (str_contains($v, '[') ? 'offset ' : '')) . $kind($o, $n); $moves[$key] = ($moves[$key] ?? 0) + 1; $ex[$key][$c['at'] . $v] = [$ms, "$c[at] pass " . ($i + 2) . " $v: " . substr($o ?? 'undefined', 0, 130) . '  =>  ' . substr($n, 0, 130)]; } }
        $k = count($ks) > 1 ? 'several kinds' : array_key_first($ks);
        $by[$w][$k][0] = ($by[$w][$k][0] ?? 0) + 1; $by[$w][$k][1] = ($by[$w][$k][1] ?? 0) + $ms;
    }
}
ksort($hist); echo "$runs loop runs, $extra extra passes; inner loops again: $again runs, $extra_again extra passes\npasses per run: ", json_encode($hist), "\n";
ksort($by); foreach ($by as $w => $ks) { uasort($ks, fn($a, $b) => $b[1] <=> $a[1]); echo "\n$w (passes, s; nested time counted at each level)\n"; foreach ($ks as $k => [$n, $ms]) { printf("  %6d %7.1f %s\n", $n, $ms / 1000, $k); } }
arsort($moves); echo "\nvariables still moving at pass 3 or later\n";
foreach ($moves as $k => $n) { echo "\n  $n $k\n"; $e = $ex[$k]; usort($e, fn($a, $b) => $b[0] <=> $a[0]); foreach (array_slice($e, 0, 14) as [$ms, $t]) { printf("    %6.0f ms %s\n", $ms, $t); } }
