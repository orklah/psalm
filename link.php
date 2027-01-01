<?php
// php link.php <select.json> <autoload.php or -> <out.tsv>: loads each file in its own process, writes the fatal errors: file, message.
[, $sel, $auto, $out] = $argv; $s = json_decode(file_get_contents($sel), true); ini_set('memory_limit', '-1'); ini_set('display_errors', '0'); error_reporting(E_ALL & ~E_DEPRECATED);
foreach (['ABSPATH' => getcwd() . '/', 'WPINC' => 'wp-includes', '_JEXEC' => 1, 'BASEPATH' => getcwd() . '/', 'MOODLE_INTERNAL' => true, 'IN_PHPBB' => true] as $k => $v) define($k, $v);
file_put_contents($out, '');
if ($auto !== '-') { ob_start(); require $auto; ob_end_clean(); }
spl_autoload_register(static function (string $c) use ($s): void { $f = $s['map'][strtolower($c)] ?? null; if ($f !== null && is_file($f)) require_once $f; });
$n = 0;
$wait = static function () use (&$n): void { pcntl_wait($st); $n--; };
foreach ($s['files'] as $f) {
    while ($n >= 4) $wait();
    if (pcntl_fork()) { $n++; continue; }
    $done = false;
    register_shutdown_function(static function () use (&$done, $f, $out): void {
        $e = error_get_last();
        if (!$done && $e && ($e['type'] & (E_ERROR | E_COMPILE_ERROR | E_PARSE | E_CORE_ERROR))) file_put_contents($out, "$f\t" . preg_replace('~\s+~', ' ', $e['message']) . " @ $e[file]\n", FILE_APPEND | LOCK_EX);
        posix_kill(posix_getpid(), SIGKILL);
    });
    pcntl_signal(SIGALRM, SIG_DFL); pcntl_alarm(20); ob_start();
    try { require_once $f; } catch (Throwable $e) { $done = true; file_put_contents($out, "$f\t" . get_class($e) . ': ' . preg_replace('~\s+~', ' ', $e->getMessage()) . ' @ ' . $e->getFile() . "\n", FILE_APPEND | LOCK_EX); }
    $done = true; exit;
}
while ($n > 0) $wait();
