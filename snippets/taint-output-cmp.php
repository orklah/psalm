<?php
// Compares the taint issue blocks (header line up to the next blank line, traces included) of two console logs.
$blocks = static function (string $file): array {
    $out = [];
    $cur = null;
    foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $line = str_replace(['psalm-base/', 'psalm-head/'], 'psalm/', $line);
        if (preg_match('/^[A-Z]+: Tainted/', $line)) {
            if ($cur !== null) {
                $out[] = $cur;
            }
            $cur = $line;
        } elseif ($cur !== null) {
            if (preg_match('/^[A-Z]+: |^Checks took|^-{5}/', $line)) {
                $out[] = $cur;
                $cur = null;
            } else {
                $cur .= "\n" . $line;
            }
        }
    }
    if ($cur !== null) {
        $out[] = $cur;
    }
    sort($out);
    return $out;
};
$a = $blocks($argv[1]);
$b = $blocks($argv[2]);
echo count($a), ' vs ', count($b), ' taint blocks: ', $a === $b ? "same\n" : "DIFF\n";
if ($a !== $b) {
    $ca = array_count_values($a);
    $cb = array_count_values($b);
    $n = 0;
    foreach ($ca as $k => $v) {
        if (($cb[$k] ?? 0) !== $v && $n++ < 3) {
            echo "--- only/more in A:\n$k\n";
        }
    }
    foreach ($cb as $k => $v) {
        if (($ca[$k] ?? 0) !== $v && $n++ < 6) {
            echo "+++ only/more in B:\n$k\n";
        }
    }
}
