<?php
$self = $incl = []; $total = 0;
foreach (glob($argv[1] . '/*.collapsed') as $f) {
    foreach (file($f, FILE_IGNORE_NEW_LINES) as $l) {
        $p = strrpos($l, ' '); $n = (int) substr($l, $p + 1); $fr = explode(';', substr($l, 0, $p)); $total += $n;
        $self[end($fr)] = ($self[end($fr)] ?? 0) + $n;
        foreach (array_unique($fr) as $x) { $incl[$x] = ($incl[$x] ?? 0) + $n; }
    }
}
echo "\n== Profile of head: $total samples (about 1 ms each), ", count(glob($argv[1] . '/*.collapsed')), " processes\n";
foreach (['inclusive' => $incl, 'self' => $self] as $t => $a) {
    arsort($a); echo "\n-- $t\n";
    foreach (array_slice($a, 0, $t === 'self' ? 50 : 110, true) as $k => $v) { printf("%5.1f%% %7d %s\n", 100 * $v / max(1, $total), $v, $k); }
}
