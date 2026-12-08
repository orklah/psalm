<?php
// Inclusive and self share of the frames whose name contains one of the given substrings, from a collapsed-stack file.
// Usage: php frames.php FILE SUBSTRING...
$total = 0;
$incl = $self = [];
foreach (file($argv[1], FILE_IGNORE_NEW_LINES) as $line) {
    $sp = strrpos($line, ' ');
    $n = (int) substr($line, $sp + 1);
    $frames = explode(';', substr($line, 0, $sp));
    $total += $n;
    foreach (array_slice($argv, 2) as $needle) {
        foreach (array_unique($frames) as $f) {
            if (str_contains($f, $needle)) {
                $incl[$needle] = ($incl[$needle] ?? 0) + $n;
                break;
            }
        }
        if (str_contains(end($frames), $needle)) {
            $self[$needle] = ($self[$needle] ?? 0) + $n;
        }
    }
}
printf("total samples %d\n", $total);
foreach (array_slice($argv, 2) as $needle) {
    printf(
        "%6.2f%% incl  %6.2f%% self  %s\n",
        100 * ($incl[$needle] ?? 0) / max(1, $total),
        100 * ($self[$needle] ?? 0) / max(1, $total),
        $needle,
    );
}
