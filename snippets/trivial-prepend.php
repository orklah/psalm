<?php
// Excimer profile of this process (and of every forked child, one file per pid).
// EXCIMER_OUT: output prefix; EXCIMER_EVENT: cpu|real; EXCIMER_PERIOD: seconds.
$GLOBALS['__excimer'] = new ExcimerProfiler();
$GLOBALS['__excimer']->setPeriod((float) (getenv('EXCIMER_PERIOD') ?: 0.0002));
$GLOBALS['__excimer']->setEventType(getenv('EXCIMER_EVENT') === 'real' ? EXCIMER_REAL : EXCIMER_CPU);
$GLOBALS['__excimer']->start();
$GLOBALS['__excimer_t0'] = hrtime(true);
register_shutdown_function(static function (): void {
    $p = $GLOBALS['__excimer'];
    $p->stop();
    $ms = (hrtime(true) - $GLOBALS['__excimer_t0']) / 1e6;
    file_put_contents(getenv('EXCIMER_OUT') . '.' . getmypid() . '.collapsed', $p->getLog()->formatCollapsed());
    file_put_contents(getenv('EXCIMER_OUT') . '.pids', getmypid() . ' ' . round($ms, 1) . " ms\n", FILE_APPEND);
});
