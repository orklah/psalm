<?php // same shape as PsalmRestarter::restartForOverlay() on Windows
sapi_windows_set_ctrl_handler(static function(int $_):void{});
$p=proc_open([PHP_BINARY,'-n',__DIR__.'/second.php'],[],$pipes);
do{usleep(10_000);$s=proc_get_status($p);}while($s['running']);
proc_close($p);exit($s['exitcode']);
