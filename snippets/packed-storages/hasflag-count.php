<?php
// counts the calls of hasFlag() per place (auto_prepend_file)
final class HasFlagCount { public static array $n = []; public static function add(): void { $t = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]; $k = $t['file'] . ':' . $t['line']; self::$n[$k] = (self::$n[$k] ?? 0) + 1; } }
register_shutdown_function(static function (): void {
    if (HasFlagCount::$n === []) return;
    arsort(HasFlagCount::$n); $o = 'CALLS ' . array_sum(HasFlagCount::$n) . "\n";
    foreach (array_slice(HasFlagCount::$n, 0, 25, true) as $k => $v) $o .= "PLACE $v " . preg_replace('~^.*/src/Psalm/~', '', $k) . "\n";
    file_put_contents(getenv('COUNT_OUT') . '.' . getmypid(), $o);
});
