<?php
register_shutdown_function(static function (): void {
    $c = 'Psalm\Internal\Analyzer\IncludedBodies';
    if (class_exists($c, false)) file_put_contents(getenv('W5_STATS'), $c::$skipped . ' ' . $c::$recorded . ' ' . $c::$refused . "\n", FILE_APPEND);
});
