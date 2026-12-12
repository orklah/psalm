<?php

// php profile-diff.php <dir> <base side> <head side>: self and inclusive time per function, mean of the runs of each
// side (<dir>/<side>-<n>*.collapsed, the biggest file of each run = the main process), sorted by difference.
// A difference is marked * when every run of one side is above every run of the other.

[, $dir, $base, $head] = $argv;

function load(string $dir, string $side): array
{
    $runs = [];
    foreach (glob("$dir/$side-*.collapsed") as $file) {
        preg_match('/-(\d+)\.[^\/]*$/', $file, $m);
        $run = $m[1] ?? $file;
        if (!isset($runs[$run]) || filesize($file) > filesize($runs[$run])) {
            $runs[$run] = $file;
        }
    }
    ksort($runs);
    $out = [];
    foreach ($runs as $file) {
        $self = $incl = [];
        $total = 0;
        $h = fopen($file, 'r');
        while (($line = fgets($h)) !== false) {
            $pos = strrpos($line, ' ');
            $n = (int) substr($line, $pos + 1);
            $frames = explode(';', substr($line, 0, $pos));
            $total += $n;
            $leaf = $frames[count($frames) - 1];
            $self[$leaf] = ($self[$leaf] ?? 0) + $n;
            foreach (array_unique($frames) as $f) {
                $incl[$f] = ($incl[$f] ?? 0) + $n;
            }
        }
        $out[] = ['total' => $total, 'self' => $self, 'incl' => $incl];
    }

    return $out;
}

$b = load($dir, $base);
$h = load($dir, $head);
echo "totals (samples) $base: ", implode(' ', array_column($b, 'total')),
    " | $head: ", implode(' ', array_column($h, 'total')), "\n";

foreach (['incl', 'self'] as $kind) {
    $names = [];
    foreach ([...$b, ...$h] as $run) {
        $names += $run[$kind];
    }
    $rows = [];
    foreach ($names as $name => $_) {
        $bv = array_map(static fn(array $r): int => $r[$kind][$name] ?? 0, $b);
        $hv = array_map(static fn(array $r): int => $r[$kind][$name] ?? 0, $h);
        $diff = array_sum($hv) / count($hv) - array_sum($bv) / count($bv);
        $rows[] = [$diff, min($hv) > max($bv) || min($bv) > max($hv) ? '*' : ' ', $name, $bv, $hv];
    }
    usort($rows, static fn(array $x, array $y): int => $y[0] <=> $x[0]);
    echo "\n=== $kind: what grew most\n";
    foreach ([...array_slice($rows, 0, 60), null, ...array_slice($rows, -25)] as $r) {
        if ($r === null) {
            echo "--- what shrank most\n";
            continue;
        }
        printf("DIFF %+8.0f %s %s  [%s -> %s]\n", $r[0], $r[1], $r[2], implode('/', $r[3]), implode('/', $r[4]));
    }
    $up = $down = 0;
    foreach ($rows as $r) {
        $r[0] > 0 ? $up += $r[0] : $down += $r[0];
    }
    if ($kind === 'self') {
        printf("self: sum of increases %+.0f, of decreases %+.0f, starred %+.0f\n", $up, $down, array_sum(
            array_map(static fn(array $r): float => $r[1] === '*' ? $r[0] : 0.0, $rows),
        ));
    }
}
