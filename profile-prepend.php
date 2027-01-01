<?php
// CPU profile with line numbers, appended in chunks of 60 s to $PROFILE_OUT.<n>, with the memory in use in $PROFILE_OUT.mem
if (getenv('PROFILE_OUT') !== false) {
    $p = $GLOBALS['__excimer'] = new ExcimerProfiler();
    $p->setPeriod(0.01);
    $p->setEventType(EXCIMER_REAL);
    $n = 0;
    $flush = static function (ExcimerLog $log) use (&$n): void {
        $f = getenv('PROFILE_OUT');
        $lines = [];
        foreach ($log as $entry) {
            $s = [];
            foreach (array_reverse($entry->getTrace()) as $frame) {
                $s[] = (isset($frame['class']) ? $frame['class'] . '::' : '') . ($frame['function'] ?? basename($frame['file'] ?? '?')) . ':' . ($frame['line'] ?? 0);
            }
            $k = implode(';', $s);
            $lines[$k] = ($lines[$k] ?? 0) + $entry->getEventCount();
        }
        $o = '';
        foreach ($lines as $k => $c) $o .= "$k $c\n";
        file_put_contents("$f." . $n++, $o);
        file_put_contents("$f.mem", sprintf("%d s: %d MB, peak %d MB\n", hrtime(true) / 1e9 - $GLOBALS['__t0'], memory_get_usage() / 1048576, memory_get_peak_usage() / 1048576), FILE_APPEND);
    };
    $GLOBALS['__t0'] = hrtime(true) / 1e9;
    $p->setFlushCallback($flush, 6000);
    $p->start();
    register_shutdown_function(static function () use ($p, $flush): void { $p->stop(); $flush($p->getLog()); });
}
function dynamic_calls_log(array $names): void
{
    $sizes = array_map('count', $names);
    arsort($sizes);
    file_put_contents(getenv('PROFILE_OUT') . '.names', count($names) . ' names, ' . array_sum($sizes) . " references\n" . json_encode(array_slice($sizes, 0, 60), JSON_PRETTY_PRINT) . "\n");
}
function dynamic_calls_step(int $i, array $calls, string $class): void
{
    if ($i % 200 !== 0) return;
    $c = 0;
    foreach ($calls as $by) foreach ($by as $m) $c += count($m);
    file_put_contents(getenv('PROFILE_OUT') . '.names', "class $i ($class): " . count($calls) . " sources, $c edges, " . (memory_get_usage() >> 20) . " MB\n", FILE_APPEND);
}
