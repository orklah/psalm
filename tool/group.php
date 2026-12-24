<?php

declare(strict_types=1);

// php group.php <dossier des part-*.jsonl> [réécriture] [groupe] [combien] : compte, puis regroupe les écarts.
// Avec un groupe (son numéro), montre ses cas en détail.

ini_set('memory_limit', '-1');
[, $dir] = $argv;
$only = $argv[2] ?? null;
$group = $argv[3] ?? null;
$show = (int) ($argv[4] ?? 3);

/** Issues qui dépendent seulement du sens de la condition : if (!(C)) dit l'inverse de if (C) */
function normalise(string $kind, array $diff): array
{
    $issues = $diff['issues'] ?? [];
    if ($kind === 'neg') {
        foreach (['', 'GivenDocblockType'] as $suffix) {
            $a = 'RedundantCondition' . $suffix;
            $b = $suffix === '' ? 'TypeDoesNotContainType' : 'DocblockTypeContradiction';
            if (isset($issues[$a], $issues[$b]) && $issues[$a] + $issues[$b] === 0) {
                unset($issues[$a], $issues[$b]);
            }
        }
    }
    if ($kind === 'tmp') {
        // la variable ajoutée reçoit une valeur mixed ou void : attendu
        foreach (['MixedAssignment', 'AssignmentToVoid'] as $i) {
            if (($issues[$i] ?? 0) > 0) {
                unset($issues[$i]);
            }
        }
    }
    $diff['issues'] = $issues;
    return $diff;
}

function signature(array $diff): string
{
    $s = [];
    foreach ($diff['issues'] ?? [] as $type => $n) {
        $s[] = ($n > 0 ? '+' : '-') . $type;
    }
    sort($s);
    if (!empty($diff['vars'])) {
        $s[] = 'types';
    }
    if (!empty($diff['fvars'])) {
        $s[] = 'types en fin de fonction';
    }
    return implode(' ', $s);
}

$status = $kinds = $groups = [];
$controls = 0;
foreach (glob("$dir/part-*.jsonl") as $f) {
    $h = fopen($f, 'r');
    while (($l = fgets($h)) !== false) {
        $row = json_decode($l, true);
        $status[$row['status']] = ($status[$row['status']] ?? 0) + 1;
        if (isset($row['control'])) {
            $controls++;
        }
        foreach ($row['r'] ?? [] as $kind => $r) {
            $k = &$kinds[$kind];
            $k ??= ['réécrits' => 0, 'endroits' => 0, 'refusés par php -l' => 0, 'écarts' => 0, 'instables' => 0, 'témoin différent' => 0, 'attendus' => 0, 'gardés' => 0];
            $k['réécrits']++;
            $k['endroits'] += $r['sites'];
            if (isset($r['lint'])) {
                $k['refusés par php -l']++;
                $groups[$kind]['LINT ' . preg_replace('/ in .*| \$\w+|\d+/', '', $r['lint'])][] = [$row, $r, null];
                continue;
            }
            if (!isset($r['diff'])) {
                continue;
            }
            $k['écarts']++;
            if (!$r['stable']) {
                $k['instables']++;
                continue;
            }
            if (isset($row['control'])) {
                $k['témoin différent']++;
            }
            $seen = [];
            foreach ($r['alone'] ?? [['label' => '(plusieurs endroits ensemble)', 'diff' => $r['diff']]] as $one) {
                $sig = signature(normalise($kind, $one['diff']));
                if ($sig === '') {
                    continue;
                }
                $label = in_array($kind, ['named', 'alias'], true) ? $one['label'] : preg_replace('/\(.*/', '', $one['label']);
                $key = $kind === 'neg' ? $sig : "$sig | $label";
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $groups[$kind][$key][] = [$row, $r, $one];
                }
            }
            $k[$seen ? 'gardés' : 'attendus']++;
            unset($k);
        }
        unset($k);
    }
}

if ($only === null) {
    print_r($status);
    echo "témoins différents de l'original : $controls\n";
    foreach ($kinds as $kind => $k) {
        echo $kind, ' ', json_encode($k + ['groupes' => count($groups[$kind] ?? [])], JSON_UNESCAPED_UNICODE), "\n";
    }
    exit;
}
$g = $groups[$only] ?? [];
uasort($g, static fn(array $a, array $b): int => count($b) <=> count($a));
$i = 0;
foreach ($g as $key => $cases) {
    $i++;
    if ($group === null) {
        echo "$i. ", count($cases), " × $key   [", implode(', ', array_map(static fn($c) => $c[0]['class'] . ' ' . $c[0]['name'], array_slice($cases, 0, 2))), "]\n";
        continue;
    }
    if ((string) $i !== $group && $key !== $group) {
        continue;
    }
    echo "=== $key : ", count($cases), " cas\n";
    foreach (array_slice($cases, 0, $show) as [$row, $r, $one]) {
        $code = $one['code'] ?? $r['code'];
        echo "\n##### {$row['class']} {$row['kind']} {$row['name']} (PHP {$row['php']}, n {$row['n']}) ", $one['label'] ?? '', "\n", $code, "\n";
        echo json_encode($one['diff'] ?? null, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
        $strip = static fn(array $l): array => array_map(static fn(string $s): string => preg_replace('/^(\S+) \d+/', '$1', $s), $l);
        $b = $r['before'] ?? [];
        $a = $one['after'] ?? $r['after'] ?? [];
        echo 'perdu : ', implode("\n        ", array_diff_key($b, array_intersect($strip($b), $strip($a)))), "\n";
        echo 'ajouté : ', implode("\n        ", array_diff_key($a, array_intersect($strip($a), $strip($b)))), "\n";
    }
}
