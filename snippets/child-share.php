<?php
// Inclusive share of the samples where CHILD is called directly by PARENT, from a collapsed-stack file.
// Usage: php child-share.php FILE PARENT CHILD
[, $file, $parent, $child] = $argv;
$total = $direct = 0;
foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
    $sp = strrpos($line, ' ');
    $n = (int) substr($line, $sp + 1);
    $frames = explode(';', substr($line, 0, $sp));
    $total += $n;
    for ($i = 1, $c = count($frames); $i < $c; $i++) {
        if (str_contains($frames[$i - 1], $parent) && str_contains($frames[$i], $child)) {
            $direct += $n;
            break;
        }
    }
}
printf("%6.2f%% incl  %s called directly by %s\n", 100 * $direct / max(1, $total), $child, $parent);
