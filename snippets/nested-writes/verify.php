<?php
// Compares what Type::combineUnions() gives without the combiner with what the combiner gives (see verify-apply.php).
final class NestedWritesVerify
{
    private static int $checks = 0;
    private static int $same = 0;
    private static int $deep = 0;
    /** @var array<string, array{int, array}> */
    private static array $diffs = [];
    private static bool $registered = false;

    /** Everything a type holds, however deep, but caches, positions and the order of the types of a union */
    private static function dump(mixed $v): mixed
    {
        if ($v instanceof \Psalm\Internal\DataFlow\DataFlowNode) {
            return 'node ' . $v->id;
        }
        if (is_object($v)) {
            $d = ['class' => $v::class];
            foreach ((array) $v as $k => $x) {
                $k = substr((string) strrchr("\0" . $k, "\0"), 1);
                if (in_array($k, ['id', 'exact_id', 'checked', 'offset_start', 'offset_end', 'text'], true)) {
                    continue;
                }
                $d[$k] = self::dump($x);
                if (is_array($d[$k]) && in_array($k, ['types', 'parent_nodes'], true)) {
                    ksort($d[$k]);
                }
            }
            return $d;
        }
        return is_array($v) ? array_map(self::dump(...), $v) : $v;
    }

    /** The last named fields on the path to the first difference, or null */
    private static function diff(mixed $a, mixed $b, string $path = ''): ?string
    {
        if ($a === $b) {
            return null;
        }
        if (!is_array($a) || !is_array($b)) {
            return $path . ' ' . substr(json_encode([$a, $b], JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '', 0, 80);
        }
        foreach ($a + $b as $k => $_) {
            if (!array_key_exists($k, $a) || !array_key_exists($k, $b)) {
                return "$path: key in one only";
            }
            $d = self::diff($a[$k], $b[$k], (is_string($k) && property_exists(\Psalm\Type\Union::class, $k))
                || in_array($k, ['properties', 'type_params', 'fallback_params', 'disjoint_shapes'], true) ? $k : $path);
            if ($d !== null) {
                return $d;
            }
        }
        return "$path: order";
    }

    private static function classes(object $union): string
    {
        $classes = array_map(static fn($a) => substr(strrchr($a::class, '\\'), 1), $union->getAtomicTypes());
        sort($classes);
        return implode('|', array_unique($classes));
    }

    public static function check(object $input, object $skipped, object $combined, array $flags): void
    {
        self::$checks++;
        if (!self::$registered) {
            self::$registered = true;
            register_shutdown_function([self::class, 'write']);
        }
        $what = null;
        if ($skipped->getId() !== $combined->getId()) {
            $what = 'id ' . json_encode($flags) . ' ' . self::classes($skipped);
        } else {
            foreach (['from_docblock', 'explicit_never', 'failed_reconciliation'] as $flag) {
                if ($skipped->$flag !== $combined->$flag) {
                    $what = "flag $flag " . json_encode($skipped->$flag) . ' ' . self::classes($skipped);
                }
            }
            if ($what === null && array_diff_key($skipped->getAtomicTypes(), $combined->getAtomicTypes()) !== []) {
                $what = 'keys';
            }
            // one array in 50: the whole type, flags and nodes of what it holds included
            if ($what === null && $skipped->hasArray() && self::$checks % 50 === 0) {
                self::$deep++;
                $path = self::diff(self::dump($skipped), self::dump($combined));
                $what = $path === null ? null : 'deep ' . $path;
            }
        }
        if ($what === null) {
            self::$same++;
            return;
        }
        self::$diffs[$what] ??= [0, []];
        self::$diffs[$what][0]++;
        if (count(self::$diffs[$what][1]) < 3) {
            self::$diffs[$what][1][] = [substr($skipped->getId(), 0, 400), substr($combined->getId(), 0, 400)];
        }
    }

    public static function write(): void
    {
        $out = '';
        arsort(self::$diffs);
        foreach (array_slice(self::$diffs, 0, 60, true) as $what => [$n, $examples]) {
            $out .= json_encode([$what, $n, $examples], JSON_PARTIAL_OUTPUT_ON_ERROR) . "\n";
        }
        file_put_contents(
            (string) getenv('NW_VERIFY_OUT'),
            'checks ' . self::$checks . ', same ' . self::$same . ', deep ' . self::$deep . "\n" . $out,
        );
    }
}
