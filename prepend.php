<?php
/** Exclusive wall time per (state, kind, file or function); state: own = file under analysis, inc = first time from this root, rep = again from the same root. */
final class W5Probe
{
    public static string $mode = 'base';
    private static array $stack = [];
    private static array $sum = [];
    private static array $seen = [];
    private static array $roots = [];
    private static int $root_n = 0;
    private static int $pid = 0;
    private static int $flushed = 0;
    private static ?ExcimerProfiler $x = null;
    private static int $x_at = 0;

    public static function enterFile(string $file, ?string $root): void
    {
        if ($root === null) { self::$seen = [$file => true]; self::$stack = []; $state = 'own'; self::$root_n = 0; }
        else { $state = isset(self::$seen[$file]) ? 'rep' : 'inc'; self::$seen[$file] = true; self::$root_n++; }
        self::$stack[] = ["$state\ttop\t$file", hrtime(true), 0, $state, $file];
    }
    public static function enterBody(string $name): void
    {
        $state = self::$stack ? self::$stack[count(self::$stack) - 1][3] : 'own';
        self::$stack[] = ["$state\tbody\t$name", hrtime(true), 0, $state, null];
    }
    public static function leave(): void
    {
        $f = array_pop(self::$stack); if ($f === null) return;
        $now = hrtime(true); $t = $now - $f[1];
        $r = &self::$sum[$f[0]]; $r ??= [0, 0]; $r[0] += $t - $f[2]; $r[1]++; unset($r);
        if (self::$stack) self::$stack[count(self::$stack) - 1][2] += $t;
        else { $r = &self::$roots[$f[4] ?? '?']; $r ??= [0, 0]; $r[0] += $t; $r[1] += self::$root_n; unset($r); }
        if ($now - self::$flushed > 15_000_000_000) self::flush($now);
    }
    public static function flush(int $now): void
    {
        self::$flushed = $now; $pid = getmypid(); $out = getenv('W5_OUT');
        if ($pid !== self::$pid) {
            self::$pid = $pid;
            if (getenv('W5_EXCIMER') && class_exists('ExcimerProfiler')) {
                self::$x = new ExcimerProfiler(); self::$x->setPeriod(0.02); self::$x->setEventType(EXCIMER_CPU); self::$x->start();
            }
        } elseif (self::$x) { self::$x->stop(); file_put_contents("$out.$pid.collapsed", self::$x->flush()->formatCollapsed(), FILE_APPEND); self::$x->start(); }
        $s = ''; foreach (self::$sum as $k => [$t, $n]) $s .= "$k\t$t\t$n\n"; foreach (self::$roots as $k => [$t, $n]) $s .= "root\troot\t$k\t$t\t$n\n";
        file_put_contents("$out.$pid.tsv", $s);
    }
    public static function skipsBody(string $file, string $root): bool
    {
        return self::$mode === 'skip' && $file !== $root;
    }
    public static function statements(array $stmts): array
    {
        if (self::$mode === 'base' || self::$mode === 'once') return $stmts;
        $r = [];
        foreach ($stmts as $s) {
            if ($s instanceof PhpParser\Node\Stmt\Use_ || $s instanceof PhpParser\Node\Stmt\GroupUse || $s instanceof PhpParser\Node\Stmt\Nop || $s instanceof PhpParser\Node\Stmt\Declare_ && $s->stmts === null) continue;
            if ($s instanceof PhpParser\Node\Stmt\Namespace_) array_push($r, ...self::statements($s->stmts)); else $r[] = $s;
        }
        return $r;
    }
}
W5Probe::$mode = getenv('W5_MODE') ?: 'base';
register_shutdown_function(static fn() => W5Probe::flush(hrtime(true)));
