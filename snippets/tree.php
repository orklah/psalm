<?php
// Call tree with inclusive/self share per node from a collapsed-stack file.
// Usage: php tree.php FILE [MIN_PERCENT=0.5] [MAX_DEPTH=40]
$min = (float) ($argv[2] ?? 0.5);
$maxDepth = (int) ($argv[3] ?? 40);
$root = ['n' => 0, 's' => 0, 'c' => []];
$total = 0;
foreach (file($argv[1], FILE_IGNORE_NEW_LINES) as $line) {
    $sp = strrpos($line, ' ');
    if ($sp === false) {
        continue;
    }
    $n = (int) substr($line, $sp + 1);
    $total += $n;
    $node = &$root;
    $node['n'] += $n;
    foreach (explode(';', substr($line, 0, $sp)) as $f) {
        $f = str_replace('Psalm\\Internal\\', '', $f);
        $node['c'][$f] ??= ['n' => 0, 's' => 0, 'c' => []];
        $node = &$node['c'][$f];
        $node['n'] += $n;
    }
    $node['s'] += $n;
    unset($node);
}
printf("total samples %d\n", $total);
$print = static function (array $node, int $depth) use (&$print, $total, $min, $maxDepth): void {
    uasort($node['c'], static fn(array $a, array $b): int => $b['n'] <=> $a['n']);
    foreach ($node['c'] as $name => $child) {
        $pct = 100 * $child['n'] / max(1, $total);
        if ($pct < $min) {
            break;
        }
        // Collapse single-child chains with the same weight to keep the tree readable.
        $chain = [$name];
        while ($depth + count($chain) < $maxDepth && count($child['c']) === 1 && reset($child['c'])['n'] === $child['n'] && $child['s'] === 0) {
            $chain[] = key($child['c']);
            $child = reset($child['c']);
        }
        printf(
            "%s%5.1f%% (self %4.1f%%) %s\n",
            str_repeat('  ', $depth),
            $pct,
            100 * $child['s'] / max(1, $total),
            count($chain) > 3 ? $chain[0] . ' > … > ' . end($chain) : implode(' > ', $chain),
        );
        if ($depth < $maxDepth) {
            $print($child, $depth + count($chain));
        }
    }
};
$print($root, 0);
