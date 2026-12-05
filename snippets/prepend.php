<?php
$GLOBALS['__excimer'] = new ExcimerProfiler();
$GLOBALS['__excimer']->setPeriod(0.0005);
$GLOBALS['__excimer']->setEventType(EXCIMER_CPU);
$GLOBALS['__excimer']->start();
register_shutdown_function(static function (): void {
    $p = $GLOBALS['__excimer'];
    $p->stop();
    file_put_contents(getenv('EXCIMER_OUT'), $p->getLog()->formatCollapsed());
});
