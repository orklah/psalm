<?php

// auto_prepend_file: each time the peak of the PHP heap has grown by 0.5 MB, writes "unix_time peak used" and the stack
// of the main process to $TIMELINE_HEAP. Looks at it every millisecond.
(static function (): void {
    $path = getenv('TIMELINE_HEAP');
    if ($path === false || $path === '') {
        return;
    }
    $out = fopen($path, 'ab');
    $pid = getmypid();
    $peak = 0;
    $timer = new ExcimerTimer();
    $timer->setEventType(EXCIMER_REAL);
    $timer->setPeriod(0.001);
    $timer->setCallback(static function () use ($out, $pid, &$peak): void {
        $now = memory_get_peak_usage();
        if ($now < $peak + 500_000 || getmypid() !== $pid) {
            return;
        }
        $peak = $now;
        $frames = [];
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 9) as $frame) {
            $frames[] = basename($frame['file'] ?? '-') . ':' . ($frame['line'] ?? 0) . ' ' . $frame['function'];
        }
        fwrite($out, sprintf("%.3f %d %d %s\n", microtime(true), $now, memory_get_usage(), implode(' < ', $frames)));
    });
    $timer->start();
    $GLOBALS['__timeline_timer'] = $timer;
})();
