<?php
// Wall time and call counts for every function call of the run (no CPU flag: getrusage per call is too costly).
xhprof_enable(0);
register_shutdown_function(static function (): void {
    file_put_contents(getenv('XHPROF_OUT'), serialize(xhprof_disable()));
});
