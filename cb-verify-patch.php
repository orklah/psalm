<?php
// cb-verify-patch.php <psalm dir>: makes Psalm dump its taint graph and its mutation levels before the resolution (CB_OUT),
// analyze all the bodies again (CB_NO_REPLAY), and tell for each body of a trait why it was analyzed and how long it
// took, without the bodies in it
$d = $argv[1] . '/src/Psalm/Internal/';
$sub = static function (string $f, string $a, string $b, ?int $count = 1) use ($d): void {
    $s = file_get_contents($d . $f);
    if (substr_count($s, $a) !== ($count ?? substr_count($s, $a)) || !str_contains($s, $a)) {
        fwrite(STDERR, "$f: $a\n");
        exit(1);
    }
    file_put_contents($d . $f, str_replace($a, $b, $s));
};
$sub('Codebase/Analyzer.php', "            TypeTokenizer::clearCache();\n            FunctionLikeAnalyzer::clearCache();\n            InternalCallMapHandler::clearCache();\n            Reconciler", "            require '" . __DIR__ . "/cb-verify-dump.php';\n            TypeTokenizer::clearCache();\n            FunctionLikeAnalyzer::clearCache();\n            InternalCallMapHandler::clearCache();\n            Reconciler");
$t = 'Analyzer/TraitBodyReplays.php';
$j = 'Codebase/TaintJournal.php';
$why = static fn(string $r): string => "\$GLOBALS['cb_reason'] = $r;\n";
$sub($t, "        if (!self::\$is_enabled\n", "        if (getenv('CB_NO_REPLAY') !== false\n");
$sub($t, "        // in the body of a class in the one being analyzed, whose journal has it\n        if (TaintJournal::\$current !== null) {\n", "        if (TaintJournal::\$current !== null) {\n            " . $why("'in a journal'"));
$sub($t, "        if (\$names === null || \$context_key === null) {\n", "        if (\$names === null || \$context_key === null) {\n            " . $why("\$names !== null ? 'context' : match (true) {
                \$method_storage->location === null => 'no location',
                \$method_storage->cased_name === '__construct' => 'constructor',
                \$codebase->config->isInProjectDirs(\$method_storage->location->file_path) => 'project trait',
                IssueBuffer::isRecording() => 'recording',
                DataFlowNode::\$body_suffix !== null || DataFlowNode::\$method_suffixes !== [] => 'in a body',
                !self::arePluginsClassIndependent(\$codebase) => 'plugins: ' . implode(' ', array_filter(\$codebase->plugin_hooks, static fn(string \$h): bool => !isset(self::CLASS_INDEPENDENT_HOOKS[\$h]) && array_diff_key(class_implements(\$h) ?: [\$h => true], self::EVENTS_OUT_OF_BODIES) !== [])),
                !str_contains(\$class_storage->name, '\\\\') => 'class without namespace',
                !self::isAvailable(\$codebase, \$class_storage) => 'not available',
                default => 'code that may name anything',
            }"));
$sub($t, "        if (\$class_key === null) {\n", "        if (\$class_key === null) {\n            " . $why("self::isNamedIn(\$class_storage, \$names) ? 'class named' : (\$class_storage->has_children ? 'class with children' : (self::isSpecial(\$codebase, \$class_storage) ? 'class with a provider' : 'class not serializable'))"));
$sub($t, "                    ++self::\$replay_count;\n                } else {\n", "                    ++self::\$replay_count;\n                    " . $why("'replayed'") . "                } else {\n                    " . $why("'replay refused'"));
$sub($t, "self::hasOneOf(\$class_storage, \$names)) {\n", "self::hasOneOf(\$class_storage, \$names)) {\n            " . $why("self::hasOneOf(\$class_storage, \$names) ? 'own member named' : 'too many journals'"));
$sub($t, "        if (\$answers === null) {\n", "        " . $why("\$journal->is_incomplete ? 'incomplete, ' . (\$GLOBALS['cb_incomplete'] ?? '') : (\$answers === null ? 'own member seen' : (\$same_answers === null ? 'first' : (\$journal->isSameAs(self::\$journals[\$key][\$same_answers][0]) ? 'confirms' : 'refutes')))") . "        if (\$answers === null) {\n");
$sub($j, "is_incomplete = true;", "is_incomplete = true;\n\$cb = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3);\n\$GLOBALS['cb_incomplete'] = \$cb[0]['function'] . ' ' . basename(\$cb[0]['file'] ?? '') . ' ' . (\$cb[1]['function'] ?? '');\n", null);
$sub($t, "    public static function analyze(\n", "    public static function analyze(
        TraitAnalyzer \$source,
        MethodStorage \$method_storage,
        ClassLikeStorage \$class_storage,
        string \$method_id,
        Context \$context,
        Closure \$analyze,
    ): void {
        \$start = hrtime(true);
        \$outer = [\$GLOBALS['cb_inner'] ?? 0, \$GLOBALS['cb_reason'] ?? ''];
        \$GLOBALS['cb_inner'] = 0;
        \$GLOBALS['cb_reason'] = 'unknown';
        try {
            self::analyzeTimed(\$source, \$method_storage, \$class_storage, \$method_id, \$context, static function () use (\$analyze): void {
                \$reason = \$GLOBALS['cb_reason'];
                \$analyze();
                \$GLOBALS['cb_reason'] = \$reason;
            });
        } finally {
            \$time = hrtime(true) - \$start;
            \$key = 'trait: ' . \$GLOBALS['cb_reason'];
            @++\$GLOBALS['cb_why'][\$key][0];
            @\$GLOBALS['cb_why'][\$key][1] += \$time - \$GLOBALS['cb_inner'];
            @\$GLOBALS['cb_why'][\$key][2][\$method_storage->defining_fqcln . '::' . \$method_storage->cased_name] += \$time - \$GLOBALS['cb_inner'];
            \$GLOBALS['cb_inner'] = \$outer[0] + \$time;
            \$GLOBALS['cb_reason'] = \$outer[1];
        }
    }

    private static function analyzeTimed(\n");
$sub($t, "use function array_all;\n", "use function array_all;\nuse function array_filter;\nuse function implode;\n");
