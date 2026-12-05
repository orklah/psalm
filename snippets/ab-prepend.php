<?php
// Excimer CPU profile of one php process, written to $EXCIMER_DIR/<psalm checkout dir>-<pid>.collapsed.
$GLOBALS['__excimer'] = new ExcimerProfiler();
$GLOBALS['__excimer']->setPeriod(0.0005);
$GLOBALS['__excimer']->setEventType(EXCIMER_CPU);
$GLOBALS['__excimer']->start();
register_shutdown_function(static function (): void {
    $p = $GLOBALS['__excimer'];
    $p->stop();
    $dir = getenv('EXCIMER_DIR');
    if ($dir === false || $dir === '') {
        return;
    }
    $side = basename(dirname(realpath($_SERVER['argv'][0] ?? '') ?: 'unknown/x'));
    file_put_contents("$dir/$side-" . getmypid() . '.collapsed', $p->getLog()->formatCollapsed());
});
