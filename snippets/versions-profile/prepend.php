<?php

// auto_prepend_file: appends the collapsed stacks of the process, sampled every 5 ms of CPU time, to $PROFILE_STACKS
(static function (): void {
    $path = getenv('PROFILE_STACKS');
    if ($path === false || $path === '') {
        return;
    }
    $write = static function (ExcimerLog $log) use ($path): void {
        file_put_contents($path, $log->formatCollapsed(), FILE_APPEND);
    };
    $profiler = new ExcimerProfiler();
    $profiler->setEventType(EXCIMER_CPU);
    $profiler->setPeriod(0.005);
    $profiler->setMaxDepth(2000);
    $profiler->setFlushCallback($write, 2000);
    $profiler->start();
    register_shutdown_function(static function () use ($profiler): void {
        $profiler->stop();
        $profiler->flush();
    });
})();
