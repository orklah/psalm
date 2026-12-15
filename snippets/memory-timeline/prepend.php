<?php

// auto_prepend_file: writes "unix_time used_bytes real_bytes" of the main process to $TIMELINE_HEAP every 100 ms.
// Timers are not inherited by fork(): the workers are only seen by sampler.php.
(static function (): void {
    $path = getenv('TIMELINE_HEAP');
    if ($path === false || $path === '') {
        return;
    }
    $out = fopen($path, 'ab');
    $pid = getmypid();
    $timer = new ExcimerTimer();
    $timer->setEventType(EXCIMER_REAL);
    $timer->setPeriod(0.1);
    $timer->setCallback(static function () use ($out, $pid): void {
        if (getmypid() === $pid) {
            fwrite($out, sprintf("%.3f %d %d\n", microtime(true), memory_get_usage(), memory_get_usage(true)));
        }
    });
    $timer->start();
    $GLOBALS['__timeline_timer'] = $timer;
})();
