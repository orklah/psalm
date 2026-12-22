<?php
// Which unions of several types are combined with one of the same types, and what that costs
final class KindsCombined
{
    private static array $kinds = [];

    /** @return array{string, bool} */
    public static function kind(object $a, object $b): array
    {
        if (self::$kinds === []) { register_shutdown_function(self::write(...)); }
        $names = [];
        foreach ($a->getAtomicTypes() as $t) { $names[] = substr(strrchr($t::class, '\\'), 1); }
        $same = $a->hasSameTypesAs($b);
        return [($same ? 'same ' : 'other ') . (count($names) > 1 && array_key_first($a->getAtomicTypes()) !== 'array' ? '' : '[taken today] ')
            . (count($names) > 6 ? count($names) . ' types ' . implode('|', array_unique($names)) : implode('|', $names)), $same];
    }

    public static function add(array $kind, object $a, object $result, int $nested): void
    {
        [$k, $same] = $kind;
        if (!$same) { $k = 'other'; }
        $changed = $same && !$a->hasSameTypesAs($result);
        $order = $same && !$changed && array_keys($a->getAtomicTypes()) !== array_keys($result->getAtomicTypes());
        self::$kinds[$k] ??= [0, 0, 0, 0];
        self::$kinds[$k][0]++;
        self::$kinds[$k][1] += $nested;
        self::$kinds[$k][2] += (int) $changed;
        self::$kinds[$k][3] += (int) $order;
    }

    public static int $calls = 0;

    public static function write(): void
    {
        uasort(self::$kinds, static fn($x, $y) => $y[0] + $y[1] <=> $x[0] + $x[1]);
        $out = "calls, nested combinations, result differs, order differs\n";
        foreach (array_slice(self::$kinds, 0, 45) as $k => $n) { $out .= implode(' ', $n) . " $k\n"; }
        file_put_contents((string) getenv('CC_OUT'), $out);
    }
}
