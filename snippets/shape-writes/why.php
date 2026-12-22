<?php
// Why Type::combineUnions() runs the combiner on two unions of the same id
final class WhyCombined
{
    private static array $why = [];
    private static array $callers = [];

    public static function add(object $a, object $b, bool $overwrite, bool $mixed, int $limit): void
    {
        if (self::$why === []) { register_shutdown_function(self::write(...)); }
        if ($a->getId() !== $b->getId()) { return; }
        $first = array_key_first($a->getAtomicTypes()) === 'array' || $a->isSingleAtomic();
        $why = match (true) {
            $overwrite => 'overwrites empty array',
            !$first => 'neither a single type nor an array first',
            default => null,
        };
        $same = $a->hasSameTypesAs($b);
        if ($why !== null) { $why .= $same ? ' (same types)' : ' (not same types)'; }
        $why ??= $same ? 'limit, mixed or type variable' : self::diff($a, $b, '', true) ?? 'no difference found';
        self::$why[$why] = (self::$why[$why] ?? 0) + 1;
    }

    /** The first thing isSameAs() finds different */
    private static function diff(object $a, object $b, string $path, bool $types_only = false): ?string
    {
        if ($a === $b) { return null; }
        if ($a instanceof \Psalm\Type\Union) {
            if (!$types_only) {
                foreach (get_object_vars($a) as $k => $x) {
                    if (in_array($k, ['types', 'id', 'exact_id', 'checked', 'literal_string_types', 'literal_int_types', 'literal_float_types', 'typed_class_strings'], true)) { continue; }
                    $y = $b->$k ?? null;
                    if ($x === $y || is_object($x)) { continue; }
                    if ($k === 'parent_nodes') {
                        if (array_diff_key($x, $y) || array_diff_key($y, $x)) {
                            $more = count(array_diff_key($y, $x)); $less = count(array_diff_key($x, $y));
                            return 'nodes: ' . ($more && $less ? 'each has its own' : ($more ? 'second has more' : 'first has more'));
                        }
                        return array_keys($x) === array_keys($y) ? 'nodes: other objects' : 'nodes: order';
                    }
                    return "union $k " . json_encode($x) . '/' . json_encode($y);
                }
            }
            $ta = $a->getAtomicTypes(); $tb = $b->getAtomicTypes();
            foreach ($ta as $k => $t) {
                if (!isset($tb[$k])) { return 'atomic missing'; }
                if ($t->isSameAs($tb[$k])) { continue; }
                return self::diff($t, $tb[$k], $path);
            }
            return count($ta) === count($tb) ? null : 'atomic count';
        }
        if ($a::class !== $b::class) { return 'class'; }
        $short = substr(strrchr($a::class, '\\'), 1);
        foreach (get_object_vars($a) as $k => $x) {
            $y = $b->$k ?? null;
            if ($x === $y || $k === 'checked' || str_contains($k, 'offset_') || $k === 'text') { continue; }
            if (is_array($x) && is_array($y)) {
                if (count($x) !== count($y)) { return "$short.$k count"; }
                foreach ($x as $i => $p) {
                    if (!array_key_exists($i, $y)) { return "$short.$k keys"; }
                    if (is_object($p) && is_object($y[$i])) {
                        if (method_exists($p, 'isSameAs') && $p->isSameAs($y[$i])) { continue; }
                        $d = self::diff($p, $y[$i], $path);
                        return $k === 'disjoint_shapes' && $d !== null ? "in a shape, $d" : ($d ?? "$short.$k unexplained");
                    }
                    if ($p !== $y[$i]) { return "$short.$k value"; }
                }
                continue;
            }
            if (is_object($x) && is_object($y)) {
                if (method_exists($x, 'isSameAs') && $x->isSameAs($y)) { continue; }
                return self::diff($x, $y, $path) ?? "$short.$k unexplained";
            }
            return "$short.$k " . json_encode($x) . '/' . json_encode($y);
        }
        return "$short: isSameAs() compares objects only";
    }

    public static function write(): void
    {
        arsort(self::$why);
        $out = '';
        foreach (array_slice(self::$why, 0, 25) as $k => $n) { $out .= "$n $k\n"; }
        file_put_contents((string) getenv('CC_OUT'), $out);
    }
}
