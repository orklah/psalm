<?php // Runs the resolution of the same graph in children, one variant after the other: same runner, same input.
require __DIR__ . '/edges.php';
(function (string $out, string $variants): void {
    foreach (array_filter(explode(' ', (string) getenv('W4_ORDER'))) as $i => $variant) {
        gc_collect_cycles();
        $pid = pcntl_fork();
        if ($pid > 0) { pcntl_waitpid($pid, $status); if (!is_file("$out/ab-$i.done")) file_put_contents("$out/ab.tsv", "$i\t$variant\tdied " . json_encode($status) . "\n", FILE_APPEND); continue; }
        $GLOBALS['w4_child'] = [$i, $variant, $out];
        // a resolution that may never end: its profile after 5 minutes
        if (str_starts_with((string) getenv('ID'), 's02')) {
            $guard = new ExcimerProfiler(); $guard->setPeriod(0.01); $guard->setEventType(EXCIMER_REAL); $guard->start();
            pcntl_async_signals(true);
            pcntl_signal(SIGALRM, static function () use ($guard, $out, $i, $variant): void {
                $guard->stop();
                file_put_contents("$out/ab-$i-$variant.stopped.collapsed", $guard->getLog()->formatCollapsed());
                file_put_contents("$out/ab-$i-$variant.stopped.txt", (new Exception())->getTraceAsString() . "\n" . (memory_get_peak_usage(true) >> 20) . " MB\n");
                posix_kill(getmypid(), SIGKILL);
            });
            pcntl_alarm(300);
        }
        foreach (glob("$variants/$variant/*.php") as $f) {
            $c = basename($f, '.php');
            if (class_exists("Psalm\\Internal\\Codebase\\$c", false) || class_exists("Psalm\\Issue\\$c", false)) { file_put_contents("$out/ab.tsv", "$i\t$variant\t$c already loaded\n", FILE_APPEND); posix_kill(getmypid(), SIGKILL); }
            require $f;
        }
        return;
    }
})(getenv('W4_OUT'), __DIR__ . '/variants');
