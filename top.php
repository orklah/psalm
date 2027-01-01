<?php
// Self and inclusive sample counts per frame from a collapsed-stack file.
$self = $incl = [];
$total = 0;
foreach (file($argv[1], FILE_IGNORE_NEW_LINES) as $line) {
    $sp = strrpos($line, ' ');
    $n = (int) substr($line, $sp + 1);
    $frames = explode(';', substr($line, 0, $sp));
    $total += $n;
    $self[end($frames)] = ($self[end($frames)] ?? 0) + $n;
    foreach (array_unique($frames) as $f) {
        $incl[$f] = ($incl[$f] ?? 0) + $n;
    }
}
arsort($self);
arsort($incl);
echo "total samples $total\n\n-- self\n";
foreach (array_slice($self, 0, 40, true) as $f => $n) printf("%5.1f%% %s\n", 100 * $n / $total, $f);
echo "\n-- inclusive\n";
foreach (array_slice($incl, 0, 80, true) as $f => $n) printf("%5.1f%% %s\n", 100 * $n / $total, $f);
