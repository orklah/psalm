<?php

// php summary.php <bpftrace output> <psalm dir> <json output>
// Objects created per Psalm class: total, clones, bytes allocated for the objects alone.
[, $input, $psalm, $output] = $argv;

$new = $clone = [];
foreach (file($input, FILE_IGNORE_NEW_LINES) as $line) {
    if (preg_match('/^@(new|clone)\[(.*)\]: (\d+)$/', $line, $m)) {
        ${$m[1]}[$m[2]] = (int) $m[3];
    }
}

// A compiler may inline zend_objects_new() into zend_objects_clone_obj(): the known clones tell
$known = $new['CountKnownClone'] ?? 0;
if (($clone['CountKnownClone'] ?? 0) !== 2_000 || !in_array($known, [1, 2_001], true)
    || ($new['CountKnownNew'] ?? 0) !== 1_000 || ($new['CountKnownUnserialize'] ?? 0) !== 3_001
) {
    fwrite(STDERR, 'The probes miscount the known objects: ' . json_encode([
        'new' => array_filter($new, fn($c) => str_starts_with($c, 'CountKnown'), ARRAY_FILTER_USE_KEY),
        'clone' => array_filter($clone, fn($c) => str_starts_with($c, 'CountKnown'), ARRAY_FILTER_USE_KEY),
    ]) . "\n");
    exit(1);
}
$clones_in_new = $known === 2_001;
echo 'Known objects counted exactly; clones ', $clones_in_new ? 'also' : 'not', " seen by zend_objects_new()\n";

require $psalm . '/vendor/autoload.php';

function allocated(string $class): int
{
    $properties = 0;
    for ($r = new ReflectionClass($class); $r; $r = $r->getParentClass()) {
        foreach ($r->getProperties() as $p) {
            // an inherited or redeclared property has one slot, a private one of a parent has its own
            if (!$p->isStatic() && $p->getDeclaringClass()->name === $r->name
                && ($p->isPrivate() || !$r->getParentClass() || !$r->getParentClass()->hasProperty($p->name)
                    || $r->getParentClass()->getProperty($p->name)->isPrivate())
            ) {
                $properties++;
            }
        }
    }
    $size = 40 + 16 * $properties;
    foreach ([40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320, 384, 448, 512, 640, 768, 896, 1024, 1280,
        1536, 1792, 2048, 2560, 3072] as $bin) {
        if ($size <= $bin) {
            return $bin;
        }
    }
    return (int) ceil($size / 4096) * 4096;
}

$classes = [];
$others = 0;
foreach ($new + $clone as $class => $_) {
    $total = ($new[$class] ?? 0) + ($clones_in_new ? 0 : ($clone[$class] ?? 0));
    if (!str_starts_with($class, 'Psalm\\')) {
        $others += $total;
        continue;
    }
    $size = allocated($class);
    $classes[$class] = ['total' => $total, 'clones' => $clone[$class] ?? 0, 'size' => $size, 'bytes' => $size * $total];
}
uasort($classes, fn($a, $b) => $b['total'] <=> $a['total']);
file_put_contents($output, json_encode(['classes' => $classes, 'others' => $others], JSON_PRETTY_PRINT));

$sum = array_sum(array_column($classes, 'total'));
printf("%d objects of %d Psalm classes; %d objects of other classes left out\n", $sum, count($classes), $others);
printf("%4s %12s %6s %12s %6s %9s  %s\n", '#', 'created', 'share', 'clones', 'size', 'MB', 'class');
$rank = 0;
foreach (array_slice($classes, 0, 40) as $class => $c) {
    printf("%4d %12d %5.1f%% %12d %6d %9.0f  %s\n", ++$rank, $c['total'], 100 * $c['total'] / $sum, $c['clones'],
        $c['size'], $c['bytes'] / 1e6, $class);
}
