<?php
final class NodeProbe {
    public static array $seen = []; public static array $done = [];
    public static function reset(): void { if (getenv('PROBE_RESET')) self::$seen = []; }
    public static function see(string $id, string $label, $l, int $taints): void {
        $loc = $l ? $l->file_name . ':' . $l->raw_file_start . '-' . $l->raw_file_end : 'none';
        if (!isset(self::$seen[$id])) { self::$seen[$id] = [$label, $loc, self::bt()]; return; }
        [$a, $b, $c] = self::$seen[$id];
        if ($a === $label && $b === $loc) return;
        $kind = $b !== $loc ? 'LOCATION' : 'LABEL';
        $bt = self::bt(); $k = "$kind $c | $bt"; self::$done[$k] = (self::$done[$k] ?? 0) + 1;
        if (self::$done[$k] > 3) return;
        file_put_contents(getenv('PROBE_LOG') . getmypid(), "$kind $id\n   1: $a @$b <- $c\n   2: $label @$loc <- $bt\n", FILE_APPEND);
    }
    private static function bt(): string { $o = []; foreach (array_slice(debug_backtrace(2, 16), 2) as $b) { $f = basename($b['file'] ?? '', '.php'); if ($f === 'DataFlowNode') continue; $o[] = $f . ':' . ($b['line'] ?? ''); } return implode(' ', array_slice($o, 0, 9)); }
}
