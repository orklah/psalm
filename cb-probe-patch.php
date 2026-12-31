<?php
// cb-probe-patch.php <psalm dir>: replays nothing. Dumps the graph like cb-verify-patch.php, and for each inherited body a
// row: time without the bodies in it and, with CB_NO_REPLAY unset, what identifies a summary of it, recorded in a journal
$d = $argv[1] . '/src/Psalm/Internal/';
$sub = static function (string $f, string $a, string $b) use ($d): void {
    $s = file_get_contents($d . $f);
    if (substr_count($s, $a) !== 1) {
        fwrite(STDERR, substr_count($s, $a) . " x $f: $a\n");
        exit(1);
    }
    file_put_contents($d . $f, str_replace($a, $b, $s));
};
$sub('Codebase/Analyzer.php', "            TypeTokenizer::clearCache();\n            FunctionLikeAnalyzer::clearCache();\n            InternalCallMapHandler::clearCache();\n            Reconciler", "            require '" . __DIR__ . "/cb-verify-dump.php';\n            \\Psalm\\Internal\\Analyzer\\InheritedBodySummaries::dumpProbe();\n            TypeTokenizer::clearCache();\n            FunctionLikeAnalyzer::clearCache();\n            InternalCallMapHandler::clearCache();\n            Reconciler");
$sub('Analyzer/TraitBodyReplays.php', "        // in the body of a class in the one being analyzed, whose journal has it\n        if (TaintJournal::\$current !== null) {", "        if (true) {");
$sub('Codebase/TaintJournal.php', "    private function getNormalized(): ?array", "    public function getNormalized(): ?array");
$i = 'Analyzer/InheritedBodySummaries.php';
$sub($i, "        \$outer_journal = TaintJournal::\$current;\n        TaintJournal::\$current = null;\n\n        try {\n            self::analyzeInherited(", "        \$outer_journal = TaintJournal::\$current;\n        TaintJournal::\$current = null;\n\n        try {\n            self::probe(");
$sub($i, "    /**\n     * @param Closure(): void \$analyze\n     */\n    private static function analyzeInherited(", <<<'X'
    /** what the caller of a method doesn't read, or that a summary could look up again */
    private const NOT_IN_A_SIGNATURE = '/^(final|final_from_docblock|has_docblock_\w+|named_arguments|called_function_like_ids|this_property_\w+|static_property_mutations|only_this_properties_used|writes_only_this_properties|hands_over_\w+|defined_constants|global_\w+|has_empty_body|public_api|since_php_version_id|inherited_return_type|attributes|param_calls|param_property_mutations|has_yield|probably_fluent|deprecated|internal|mutation_free_assumed|stubbed|builtin|suggested_type|has_default|literal_default|default|inferred_type)$/';
    private static array $rows = [];
    private static int $inner = 0;
    private static array $files = [];

    private static function probe(StatementsAnalyzer $statements_analyzer, MethodIdentifier $method_id, ClassLikeStorage $class_storage, Closure $analyze): void
    {
        $begin = hrtime(true);
        $outer = self::$inner;
        self::$inner = 0;
        $codebase = $statements_analyzer->codebase;
        $row = ['id' => $method_id . ' ' . $class_storage->name];
        $names = null;
        $key = null;

        if (getenv('CB_NO_REPLAY') === false) {
            $names = TraitBodyReplays::isAvailable($codebase, $class_storage)
                ? TraitBodyReplays::getNamesOf($codebase, $codebase->methods->getStorage($method_id))
                : null;
            $class_key = $names === null || TraitBodyReplays::isNamedIn($class_storage, $names) ? null : self::getClassKey($codebase, $class_storage);
            if ($names !== null && $class_key !== null) {
                $key = (string) $method_id;
                foreach (DataFlowNode::$method_suffixes as $method => $suffix) {
                    if (isset($names['method'][explode('::', $method)[1] ?? ''])) {
                        $key .= ' ' . $method . ($suffix === ' for ' . $class_storage->name ? '' : $suffix);
                    }
                }
                $key .= ' ' . $class_key . ' ' . self::getAncestorsSeen($class_storage, $names);
                $journal = new TaintJournal($class_storage->name, true);
                foreach ($names['own'] as $name => $_) {
                    $journal->observed['method'][strtolower((string) $name)] = true;
                    $journal->observed['property'][$name] = true;
                    $journal->observed['constant'][$name] = true;
                }
                TaintJournal::$current = $journal;
            }
        }

        $start = hrtime(true);
        $analyze();
        $row['ns'] = hrtime(true) - $start - self::$inner;
        TaintJournal::$current = null;

        if ($key !== null) {
            $start = hrtime(true);
            $journal->observeNodes();
            $row['observe'] = hrtime(true) - $start;
            $row['key'] = md5($key);
            $row['incomplete'] = $journal->is_incomplete;
            $row += self::describe($codebase, $class_storage, $journal);
        }
        self::$rows[] = $row;
        self::$inner = $outer + hrtime(true) - $begin;
    }

    /** the answers of the class, its own members being those of the parent if all a caller reads of them is the same */
    private static function describe(Codebase $codebase, ClassLikeStorage $class, TaintJournal $journal): array
    {
        $observed = $journal->observed;
        $observed['method'] += self::MAGIC_METHODS;
        $parent = $class->parent_class !== null && $codebase->classlike_storage_provider->has($class->parent_class)
            ? $codebase->classlike_storage_provider->get($class->parent_class) : null;
        $row = ['own' => 0, 'same' => 0, 'diff' => [], 'child' => false];
        $answers = $loose = $owned = '';
        if ($class->has_children) {
            foreach ($codebase->classlikes->getDescendants($class->name) as $descendant) {
                $row['child'] = $row['child'] || TraitBodyReplays::hasOneOf($descendant, $observed);
            }
        }
        foreach ($observed as $kind => $names) {
            ksort($names);
            foreach ($names as $name => $_) {
                $name = (string) $name;
                $single = [$kind => [$name => true]] + ['method' => [], 'property' => [], 'constant' => []];
                $of = $loose_of = $class;
                $extra = $loose_extra = '';
                if ($kind !== 'ancestor' && TraitBodyReplays::hasOneOf($class, $single)) {
                    ++$row['own'];
                    $owned .= $kind . ' ' . $name . ' ';
                    [$mine, $its] = self::getMembers($codebase, $class, $parent, $kind, $name);
                    $diff = $mine === null ? ['pseudo'] : ($its === null ? ['not in the parent'] : self::getDifferences($mine, $its, $class, $parent));
                    $loose_diff = array_filter($diff, static fn(string $field): bool => preg_match(self::NOT_IN_A_SIGNATURE, $field) !== 1);
                    $loose_of = $loose_diff === [] ? $parent : $class;
                    if ($diff === []) {
                        ++$row['same'];
                        $of = $parent;
                    } else {
                        $row['diff'][] = $kind . ' ' . $name . ': ' . implode(',', $diff);
                        $fields = $mine === null ? [$class->name] : self::getFields($mine, $class, $parent);
                        $extra = ' own ' . md5(serialize($fields));
                        $loose_extra = $loose_diff === [] ? '' : ' own ' . md5(serialize(array_filter($fields, static fn(string|int $field): bool => preg_match(self::NOT_IN_A_SIGNATURE, (string) $field) !== 1, ARRAY_FILTER_USE_KEY)));
                    }
                }
                foreach ([[$of, $extra], [$loose_of, $loose_extra]] as $i => [$of, $extra]) {
                $line = $kind . ' ' . $name . '=' . match ($kind) {
                    'method' => ($of->declaring_method_ids[$name] ?? '') . '/' . ($of->appearing_method_ids[$name] ?? ''),
                    'property' => ($of->declaring_property_ids[$name] ?? '') . '/' . ($of->appearing_property_ids[$name] ?? '')
                        . (isset($class->property_taint_sources[$name]) ? '!' : '') . ' '
                        . implode(' ', InstancePropertyAssignmentAnalyzer::getPropertyAncestors($codebase, $class->name, $name)),
                    'constant' => isset($class->constants[$name]) ? '1' : '',
                    'ancestor' => isset(self::getAncestors($class)[$name]) ? '1' : '',
                } . $extra . "\n";
                if ($i === 0) { $answers .= $line; } else { $loose .= $line; }
                }
            }
        }
        $row['answers'] = md5(str_ireplace($class->name, 'static', $answers));
        $row['loose'] = md5(str_ireplace($class->name, 'static', $loose));
        $row['owned'] = md5($owned);
        $changes = $journal->is_incomplete ? null : $journal->getNormalized();
        $row['journal'] = $changes === null ? null : self::hashChanges($changes, $observed['method']);
        $row['changes'] = $changes === null ? 0 : count($changes);
        return $row;
    }

    private static function getMembers(Codebase $codebase, ClassLikeStorage $class, ?ClassLikeStorage $parent, string $kind, string $name): array
    {
        if ($kind === 'method') {
            $id = $parent?->declaring_method_ids[$name] ?? null;
            return [$class->methods[$name] ?? null, $id === null ? null : $codebase->methods->getStorage($id)];
        }
        if ($kind === 'property') {
            $id = $parent?->declaring_property_ids[$name] ?? null;
            return [$class->properties[$name] ?? null, $id === null ? null : $codebase->classlike_storage_provider->get($id)->properties[$name] ?? null];
        }
        return [$class->constants[$name] ?? null, $parent?->constants[$name] ?? null];
    }

    /** every field but where it is written, what documents it and what only its own analysis reads */
    private static function getFields(object $member, ClassLikeStorage $class, ?ClassLikeStorage $parent): array
    {
        $fields = [];
        foreach (get_object_vars($member) as $field => $value) {
            if (preg_match('/location|^stmt|description|^cased_name$|^defining_fqcln$|suppressed_issues|docblock_issues|^inheritdoc$|^overridden_|^unused_docblock|^has_visitor_issues$|^own_signature$|^own_type$|^inherited_return_types$|^deferred|^referencing/', $field) !== 1) {
                $fields[$field] = self::flatten($value, $class, $parent, 0);
            }
        }
        return $fields;
    }

    private static function getDifferences(object $mine, object $its, ClassLikeStorage $class, ?ClassLikeStorage $parent): array
    {
        $a = self::getFields($mine, $class, $parent);
        $b = self::getFields($its, $class, $parent);
        $diff = [];
        foreach ($a + $b as $field => $_) {
            if (($a[$field] ?? null) !== ($b[$field] ?? null)) {
                $diff[] = $field;
            }
        }
        return $diff;
    }

    private static function flatten(mixed $value, ClassLikeStorage $class, ?ClassLikeStorage $parent, int $depth): mixed
    {
        if ($value instanceof \Psalm\CodeLocation) {
            return null;
        }
        if ($value instanceof \Psalm\Type\Union) {
            return str_ireplace($class->name, 'static', $value->getId()) . ($value->from_docblock ? '?' : '') . $value->ignore_nullable_issues . $value->ignore_falsable_issues;
        }
        if (is_string($value)) {
            return str_ireplace($class->name, 'static', $value);
        }
        if (is_object($value)) {
            if ($depth > 6) {
                return $value::class;
            }
            $value = [$value::class] + array_filter(get_object_vars($value), static fn(string|int $k): bool => preg_match('/location|description/', (string) $k) !== 1, ARRAY_FILTER_USE_KEY);
        }
        if (is_array($value)) {
            $flat = [];
            foreach ($value as $k => $v) {
                $flat[is_string($k) ? str_ireplace($class->name, 'static', $k) : $k] = self::flatten($v, $class, $parent, $depth + 1);
            }
            return $flat;
        }
        return $value;
    }

    /** the journal with one name for the methods looked up, whichever class has them, and no place for their nodes */
    private static function hashChanges(array $changes, array $methods): string
    {
        $pattern = '/[\w\\\\\x01\x80-\xff]+::(' . implode('|', array_map(preg_quote(...), array_keys($methods))) . ')\b(?: for \x01class\x01)?/i';
        $rename = static fn(string $s): string => (string) preg_replace_callback($pattern, static fn(array $m): string => 'M::' . strtolower($m[1]), $s);
        $walk = static function (mixed $v) use (&$walk, $rename): mixed {
            if (is_string($v)) {
                return $rename($v);
            }
            if (!is_array($v)) {
                return $v;
            }
            $r = [];
            foreach ($v as $k => $w) {
                $r[is_string($k) ? $rename($k) : $k] = $walk($w);
            }
            // a node: its place is that of the param or the method
            if (count($v) === 9 && array_is_list($v) && is_string($r[0]) && str_starts_with($r[0], 'M::')) {
                $r[3] = $r[4] = $r[5] = $r[6] = null;
            }
            return $r;
        };
        $kept = [];
        foreach ($changes as $change) {
            // the request for the body of an inherited method, that an own one doesn't make
            if ($change[0] === null && isset($methods[strtolower(explode('::', (string) $change[2][1])[1] ?? '')])) {
                continue;
            }
            $kept[] = $walk($change);
        }
        return md5(serialize($kept));
    }

    public static function dumpProbe(): void
    {
        file_put_contents(getenv('CB_OUT') . '/probe.json', implode("\n", array_map(static fn(array $r): string => (string) json_encode($r, JSON_INVALID_UTF8_SUBSTITUTE), self::$rows)));
    }

    /**
     * @param Closure(): void $analyze
     */
    private static function analyzeInherited(
X);
$s = file_get_contents($d . $i);
$uses = '';
foreach (['array_filter', 'array_is_list', 'array_map', 'file_put_contents', 'get_object_vars', 'getenv', 'hrtime', 'implode', 'is_array', 'is_object', 'is_string', 'json_encode', 'md5', 'preg_match', 'preg_quote', 'preg_replace_callback', 'str_ireplace', 'str_starts_with'] as $function) {
    if (!str_contains($s, "use function $function;\n")) {
        $uses .= "use function $function;\n";
    }
}
file_put_contents($d . $i, str_replace("use function strtolower;\n", "use function strtolower;\n$uses", $s) );
