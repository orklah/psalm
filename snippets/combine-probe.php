<?php
// Loaded by auto_prepend_file: counts the calls of Type::combineUnionTypes() of two different types, by caller.
final class CombineProbe
{
    public static int $depth = 0;
    public static int $in_repeat = 0;
    public static ?WeakMap $seen = null;
    /** @var array<string, array<string, float|int>> */
    public static array $by_caller = [];
    /** @var array<string, array<string, float|int>> */
    public static array $total = [];

    public static function isRepeat(object $a, object $b, string $options): bool
    {
        self::$seen ??= new WeakMap();
        $inner = self::$seen[$a] ??= new WeakMap();
        $known = $inner[$b] ?? [];
        if (isset($known[$options])) {
            return true;
        }
        $known[$options] = true;
        $inner[$b] = $known;
        return false;
    }

    public static function atoms(object $type): string
    {
        return implode(',', array_map(spl_object_id(...), array_values($type->getAtomicTypes())));
    }

    public static function log(object $a, object $b, object $r, int $ns, bool $repeat, bool $in_repeat): void
    {
        $ms = $ns / 1e6;
        if ($repeat && !$in_repeat) {
            self::add(self::$total, 'repeat, any depth', ['n' => 1, 'ms' => $ms]);
        }
        if (self::$depth > 0) {
            return;
        }
        $frame = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1];
        $caller = basename($frame['file'] ?? '?') . ':' . ($frame['line'] ?? 0);
        $row = ['n' => 1, 'ms' => $ms];
        $same_atoms = self::atoms($a) === self::atoms($b);
        $ia = $a->getId(true);
        $ib = $b->getId(true);
        $ir = $r->getId(true);
        $kinds = [
            'repeat' => $repeat,
            'same_atoms' => $same_atoms,
            'same_id' => $ia === $ib,
            'absorbed' => $ia !== $ib && ($ir === $ia || $ir === $ib),
            'big' => strlen($ir) > 1000,
        ];
        foreach ($kinds as $kind => $is) {
            $row["n_$kind"] = (int) $is;
            $row["ms_$kind"] = $is ? $ms : 0;
        }
        self::add(self::$by_caller, $caller, $row);
        self::add(self::$total, 'top calls', $row);
    }

    private static function add(array &$to, string $key, array $row): void
    {
        foreach ($row as $k => $v) {
            $to[$key][$k] = ($to[$key][$k] ?? 0) + $v;
        }
    }
}

register_shutdown_function(static function (): void {
    if (!CombineProbe::$total) {
        return;
    }
    uasort(CombineProbe::$by_caller, static fn(array $a, array $b): int => $b['ms'] <=> $a['ms']);
    $out = json_encode(CombineProbe::$total, JSON_PRETTY_PRINT) . "\n";
    $out .= "caller | calls | ms | repeat n/ms | same atoms n/ms | same id n/ms | absorbed n/ms | big n/ms\n";
    foreach (array_slice(CombineProbe::$by_caller, 0, 60, true) as $caller => $r) {
        $out .= sprintf('%-45s %8d %8.0f', $caller, $r['n'], $r['ms']);
        foreach (['repeat', 'same_atoms', 'same_id', 'absorbed', 'big'] as $k) {
            $out .= sprintf(' | %7d %7.0f', $r["n_$k"], $r["ms_$k"]);
        }
        $out .= "\n";
    }
    file_put_contents(getenv('PROBE_OUT'), $out);
});
