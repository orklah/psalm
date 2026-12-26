<?php
// Excimer CPU profile aggregated per function and per line. Writes EXCIMER_OUT.json and EXCIMER_OUT.collapsed.
$GLOBALS['__excimer'] = new ExcimerProfiler();
$GLOBALS['__excimer']->setPeriod((float) getenv("EXCIMER_PERIOD"));
$GLOBALS['__excimer']->setEventType(EXCIMER_CPU);
$GLOBALS['__excimer']->start();
register_shutdown_function(static function (): void {
    $profiler = $GLOBALS['__excimer'];
    $profiler->stop();
    ini_set('memory_limit', '-1');
    $log = $profiler->getLog();
    $out = getenv('EXCIMER_OUT');
    $root = getenv('PSALM_DIR') . '/';

    $total = 0;
    // key => [self, inclusive, [line => self], [line => inclusive], [callee key => inclusive]]
    $functions = [];
    foreach ($log as $entry) {
        $n = $entry->getEventCount();
        $total += $n;
        $trace = $entry->getTrace();
        // innermost frame first
        if (!isset($trace[0]['function']) && count($trace) > 1) {
            $trace = array_reverse($trace);
        }
        $seen = $seen_lines = $seen_edges = [];
        $callee = null;
        foreach ($trace as $i => $frame) {
            $file = $frame['file'] ?? '[internal]';
            if (str_starts_with($file, $root)) {
                $file = substr($file, strlen($root));
            }
            $name = $frame['function'] ?? '{main}';
            if (isset($frame['closure_line'])) {
                $name = '{closure}:' . $frame['closure_line'];
            }
            $key = $file . '|' . $name;
            $line = $frame['line'] ?? 0;
            $functions[$key] ??= [0, 0, [], [], []];
            $f = &$functions[$key];
            if ($i === 0) {
                $f[0] += $n;
                $f[2][$line] = ($f[2][$line] ?? 0) + $n;
            }
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $f[1] += $n;
            }
            if (!isset($seen_lines[$key][$line])) {
                $seen_lines[$key][$line] = true;
                $f[3][$line] = ($f[3][$line] ?? 0) + $n;
            }
            if ($callee !== null && !isset($seen_edges[$key][$callee])) {
                $seen_edges[$key][$callee] = true;
                $f[4][$callee] = ($f[4][$callee] ?? 0) + $n;
            }
            unset($f);
            $callee = $key;
        }
    }
    file_put_contents($out . '.json', json_encode(
        ['total' => $total, 'period_us' => 1000, 'functions' => $functions],
        JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_FORCE_OBJECT,
    ));
    file_put_contents($out . '.collapsed', $log->formatCollapsed());
});
