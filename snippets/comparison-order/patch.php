<?php
// patch.php <psalm dir>: counts each `return` of the comparators, under its original line number and with the types
// the function was given (some branches replace them)
$dir = $argv[1] . '/src/Psalm/Internal/Type/Comparator/';
foreach (['Atomic', 'Scalar'] as $name) {
    $file = $dir . $name . 'TypeComparator.php';
    $lines = explode("\n", file_get_contents($file));
    $in = false;
    $returns = 0;
    foreach ($lines as $i => $line) {
        if (preg_match('/^    (public|private) static function (\w+)/', $line, $m)) {
            $in = $m[2] === 'isContainedBy';
        }
        if (!$in) {
            continue;
        }
        if ($line === '    ): bool {') {
            $lines[$i] .= ' $cmp_i = $input_type_part; $cmp_c = $container_type_part;';
        } elseif (preg_match('/^ +return\b/', $line)) {
            $lines[$i] = "\\CmpCount::hit('$name', " . ($i + 1) . ', $cmp_i, $cmp_c); ' . ltrim($line);
            $returns++;
        }
    }
    if ($returns < 40) {
        fwrite(STDERR, "$name: only $returns returns found\n");
        exit(1);
    }
    echo "$name: $returns returns counted\n";
    file_put_contents($file, implode("\n", $lines));
}
// container parts compared by a union comparison, and those compared after a match was already found
$file = $dir . 'UnionTypeComparator.php';
$code = file_get_contents($file);
$needle = '                $is_atomic_contained_by = AtomicTypeComparator::isContainedBy(';
$loop = strpos($code, 'foreach ($container_parts_to_compare as');
$at = $loop === false ? false : strpos($code, $needle, $loop);
if ($at === false) {
    fwrite(STDERR, "Union: call not found\n");
    exit(1);
}
$code = substr($code, 0, $at) . '                \CmpCount::add("Union|" . ($type_match_found ? "after match" : "before match") . "|"
                    . ($union_comparison_result ? "result" : "no result") . "|" . (count($container_parts_to_compare) > 1 ? "several" : "one"));
' . substr($code, $at);
file_put_contents($file, $code);
