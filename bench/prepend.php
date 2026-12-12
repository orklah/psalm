<?php
// The file's own global scope is the script's: keep everything in $GLOBALS['__excimer'].
$GLOBALS['__excimer'] = new ExcimerProfiler();
$GLOBALS['__excimer']->setPeriod(0.001);
$GLOBALS['__excimer']->setEventType(EXCIMER_CPU);
$GLOBALS['__excimer']->start();
register_shutdown_function(static function (): void {
    $GLOBALS['__excimer']->stop();
    file_put_contents(getenv('EXCIMER_DIR') . '/' . getmypid() . '.' . hrtime(true) . '.collapsed', $GLOBALS['__excimer']->getLog()->formatCollapsed());
});
