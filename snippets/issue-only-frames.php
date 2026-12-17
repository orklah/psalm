<?php
// Inclusive share of functions that only serve to report issues, from a collapsed-stack file, with the direct callers
// of each. A sample counts once per function. Usage: php issue-only-frames.php FILE NEEDLE...
$needles = array_slice($argv, 2);
$total = $any = 0;
$incl = $callers = [];
$h = fopen($argv[1], 'r');
while (($line = fgets($h)) !== false) {
    $line = rtrim($line, "\n");
    $sp = strrpos($line, ' ');
    $n = (int) substr($line, $sp + 1);
    $total += $n;
    $frames = null;
    foreach ($needles as $needle) {
        if (!str_contains($line, $needle)) {
            continue;
        }
        $frames ??= explode(';', substr($line, 0, $sp));
        foreach ($frames as $i => $frame) {
            if (str_contains($frame, $needle)) {
                $incl[$needle] = ($incl[$needle] ?? 0) + $n;
                $caller = $frames[$i - 1] ?? '-';
                $callers[$needle][$caller] = ($callers[$needle][$caller] ?? 0) + $n;
                break;
            }
        }
    }
}
printf("total samples %d\n", $total);
foreach ($needles as $needle) {
    printf("FRAME %7.3f%%  %s\n", 100 * ($incl[$needle] ?? 0) / max(1, $total), $needle);
    $by = $callers[$needle] ?? [];
    arsort($by);
    foreach (array_slice($by, 0, 6, true) as $caller => $n) {
        printf("        %7.3f%%  <- %s\n", 100 * $n / max(1, $total), $caller);
    }
}
