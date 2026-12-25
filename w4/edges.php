<?php // The edges of the graph before its resolution: how many, of which types, the nodes with the most of them
$w4e = ['nodes' => count($this->nodes), 'edges' => 0]; $w4out = $w4in = $w4types = $w4pairs = [];
$w4kind = static fn(string $id): string => preg_replace(['/ from .*/', '/ specialized in .*/', '/\d+/'], [' from', ' specialized', 'N'], $id);
foreach ($this->forward_edges as $w4from => $w4to) {
    $w4e['edges'] += $n = count($w4to);
    if ($n >= 100) $w4out[$w4from] = $n;
    foreach ($w4to as $w4id => $w4path) { $w4in[$w4id] = ($w4in[$w4id] ?? 0) + 1; $t = preg_replace("/'.*'/", "'..'", $w4path->type); $w4types[$t] = ($w4types[$t] ?? 0) + 1; }
}
arsort($w4out); arsort($w4in); arsort($w4types);
$w4e['nodes with 100 edges out or more'] = [count($w4out), array_sum($w4out)];
$w4many = array_filter($w4in, static fn(int $n): bool => $n >= 100); $w4e['nodes with 100 edges in or more'] = [count($w4many), array_sum($w4many)];
foreach ($w4out as $w4from => $n) { $k = $w4kind((string) $w4from); $w4pairs[$k][0] = ($w4pairs[$k][0] ?? 0) + 1; $w4pairs[$k][1] = ($w4pairs[$k][1] ?? 0) + $n; }
uasort($w4pairs, static fn($a, $b) => $b[1] <=> $a[1]);
$w4e += ['types' => array_slice($w4types, 0, 25), 'out' => array_slice($w4out, 0, 40), 'in' => array_slice($w4in, 0, 40), 'kinds out' => array_slice($w4pairs, 0, 40)];
file_put_contents(getenv('W4_OUT') . '/edges.json', json_encode($w4e, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR));
unset($w4e, $w4out, $w4in, $w4types, $w4pairs, $w4many, $w4from, $w4to, $w4id, $w4path, $w4kind);
