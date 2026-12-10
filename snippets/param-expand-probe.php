<?php
// Adds counters to TypeExpander::expandParamType() (vimeo/psalm, branch memo-param-type-expansion): calls, memo hits and
// misses, skipped calls, and on every hit a fresh expansion compared with the memoized one. Calls skipped because the
// type holds `static` and `static` is an object also go through a shadow memo keyed by the class of the object, to
// count how often that key would be wrong. Written as JSON at exit to the file named by PARAM_EXPAND_STATS.
// Usage: php param-expand-probe.php path/to/TypeExpander.php
$file = $argv[1];
$src = file_get_contents($file);

$replace = static function (string $from, string $to) use (&$src): void {
    if (substr_count($src, $from) !== 1) {
        fwrite(STDERR, "not unique: $from\n");
        exit(1);
    }
    $src = str_replace($from, $to, $src);
};

$replace(
    <<<'PHP'
        bool $final,
    ): Union {
        self::$param_type_expansions ??= new WeakMap();

PHP,
    <<<'PHP'
        bool $final,
    ): Union {
        static $stats = null;
        static $shadow = null;
        if ($stats === null) {
            $stats = ['calls' => 0, 'type_variable' => 0, 'static_with_object' => 0, 'object_keyed' => 0,
                'hits' => 0, 'misses' => 0, 'mismatches' => 0, 'shadow_hits' => 0, 'shadow_mismatches' => 0,
                'types' => 0, 'samples' => [], 'shadow_samples' => []];
            $shadow = [];
            register_shutdown_function(static function () use (&$stats): void {
                $f = getenv('PARAM_EXPAND_STATS');
                if ($f) {
                    file_put_contents($f, json_encode($stats, JSON_PRETTY_PRINT) . "\n", FILE_APPEND);
                }
            });
        }
        $stats['calls']++;
        $sig = static fn(Union $u): string => $u->getId(true) . '|' . (int) $u->from_docblock
            . (int) $u->possibly_undefined . (int) $u->ignore_nullable_issues . (int) $u->ignore_falsable_issues
            . (int) $u->by_ref . (int) $u->had_template . (int) $u->explicit_never . '|' . $u->int_mask_bits
            . '|' . count($u->parent_nodes) . '|' . implode(',', array_map(
                static fn(Atomic $a): string => $a::class . (int) $a->from_docblock
                    . ($a instanceof TNamedObject ? (int) $a->is_static . (int) $a->is_static_resolved : ''),
                $u->getAtomicTypes(),
            ));
        $fresh_of = static fn(): Union => self::expandUnion($codebase, $param_type, $self_class,
            $static_class_type, $parent_class, true, false, $final, true);
        self::$param_type_expansions ??= new WeakMap();

PHP,
);

$replace(
    <<<'PHP'
            $expansions[$param_type] = $memo;
        }

        if ($memo !== false && !($memo['has_static'] && $static_class_type instanceof TNamedObject)) {
PHP,
    <<<'PHP'
            $expansions[$param_type] = $memo;
            $stats['types']++;
        }

        if ($memo === false) {
            $stats['type_variable']++;
        } elseif ($memo['has_static'] && $static_class_type instanceof TNamedObject) {
            $stats['static_with_object']++;
            $shadow_key = spl_object_id($param_type) . "\0" . $self_class . "\0\1" . $static_class_type->value
                . "\0" . $parent_class . "\0" . ($final ? '1' : '0');
            if (isset($shadow[$shadow_key]) && $shadow[$shadow_key][0] === $param_type) {
                $stats['shadow_hits']++;
                if ($sig($fresh_of()) !== $shadow[$shadow_key][1]) {
                    $stats['shadow_mismatches']++;
                    if (count($stats['shadow_samples']) < 30) {
                        $stats['shadow_samples'][] = [$param_type->getId(), $static_class_type->getId(),
                            $shadow[$shadow_key][1], $sig($fresh_of())];
                    }
                }
            } else {
                $shadow[$shadow_key] = [$param_type, $sig($fresh_of())];
            }
        } elseif ($static_class_type instanceof TNamedObject) {
            $stats['object_keyed']++;
        }

        if ($memo !== false && !($memo['has_static'] && $static_class_type instanceof TNamedObject)) {
PHP,
);

$replace(
    <<<'PHP'
            if ($memoized !== null) {
                return $memoized === true ? $param_type : $memoized;
            }
PHP,
    <<<'PHP'
            if ($memoized !== null) {
                $stats['hits']++;
                $cached = $memoized === true ? $param_type : $memoized;
                if ($sig($fresh_of()) !== $sig($cached)) {
                    $stats['mismatches']++;
                    if (count($stats['samples']) < 50) {
                        $stats['samples'][] = [$param_type->getId(), $key, $sig($cached), $sig($fresh_of())];
                    }
                }
                return $cached;
            }
            $stats['misses']++;
PHP,
);

file_put_contents($file, $src);
