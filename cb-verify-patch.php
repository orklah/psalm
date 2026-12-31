<?php
// cb-verify-patch.php <psalm dir>: makes Psalm dump its taint graph and its mutation levels before the resolution (CB_OUT),
// analyze all the bodies again (CB_NO_REPLAY), and tell for each body of a trait or of an inherited method why it was
// analyzed and how long it took, without the bodies in it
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
$i = 'Analyzer/InheritedBodySummaries.php';
$j = 'Codebase/TaintJournal.php';
$sub($t, "        if (!self::\$is_enabled\n", "        if (getenv('CB_NO_REPLAY') !== false\n");
$why = static fn(string $r): string => "\$GLOBALS['cb_reason'] = $r;";

$timed = static fn(string $kind, string $call): string => "        \$cb_start = hrtime(true);
        \$cb_outer = \$GLOBALS['cb_inner'] ?? 0;
        \$cb_outer_reason = \$GLOBALS['cb_reason'] ?? '';
        \$GLOBALS['cb_inner'] = 0;
        \$GLOBALS['cb_reason'] = 'unknown';
        \$cb_analyze = \$analyze;
        \$analyze = static function () use (\$cb_analyze): void {
            \$cb_kept = \$GLOBALS['cb_reason'];
            \$cb_analyze();
            \$GLOBALS['cb_reason'] = \$cb_kept;
        };
        try {
            $call
        } finally {
            \$cb_time = hrtime(true) - \$cb_start;
            \$cb_key = '$kind: ' . \$GLOBALS['cb_reason'];
            \$cb_method = \$GLOBALS['cb_method'] ?? '';
            @++\$GLOBALS['cb_why'][\$cb_key][0];
            @\$GLOBALS['cb_why'][\$cb_key][1] += \$cb_time - \$GLOBALS['cb_inner'];
            @\$GLOBALS['cb_why'][\$cb_key][2][\$CB_ID] += \$cb_time - \$GLOBALS['cb_inner'];
            \$GLOBALS['cb_inner'] = \$cb_outer + \$cb_time;
            \$GLOBALS['cb_reason'] = \$cb_outer_reason;
        }\n";
// bodies of traits
$s = file_get_contents($d . $t);
$a = strpos($s, "        // in the body of a class in the one being analyzed, whose journal has it\n");
$b = strpos($s, "\n    }\n", $a);
$body = substr($s, $a, $b - $a);
$body = str_replace(['            $analyze();

            return;
        }

        $codebase =', "        if (\$names === null || \$context_key === null) {\n"], ['            ' . $why("'in a journal'") . '
            $analyze();

            return;
        }

        $codebase =', "        if (\$names === null || \$context_key === null) {
            " . $why("\$names === null ? self::cbWhy(\$codebase, \$source, \$method_storage, \$class_storage) : 'context ' . self::cbContext(\$context)") . "\n"], $body);
$s = substr($s, 0, $a) . str_replace('$CB_ID', "(string) \$method_storage->defining_fqcln . '::' . \$method_storage->cased_name", $timed('trait', "(static function () use (\$source, \$method_storage, \$class_storage, \$method_id, \$context, \$analyze): void {\n$body\n            })();"))
    . substr($s, $b);
file_put_contents($d . $t, $s);
$sub($t, "    private static function canBeSummarized(", "    private static function cbContext(Context \$context): string
    {
        \$r = [];
        foreach (get_object_vars(\$context) as \$name => \$value) {
            if (!isset(self::IGNORED_CONTEXT[\$name]) && \$value !== null && \$value !== [] && !is_scalar(\$value)) {
                \$r[] = \$name;
            }
        }
        return implode(' ', \$r);
    }

    private static function cbWhy(Codebase \$codebase, TraitAnalyzer \$source, MethodStorage \$method_storage, ClassLikeStorage \$class_storage): string
    {
        \$l = \$method_storage->location;
        return match (true) {
            \$l === null => 'no location',
            \$method_storage->cased_name === '__construct' => 'constructor',
            \$codebase->config->isInProjectDirs(\$l->file_path) => 'project trait',
            IssueBuffer::isRecording() => 'recording',
            DataFlowNode::\$body_suffix !== null || DataFlowNode::\$method_suffixes !== [] => 'in a body',
            !self::arePluginsClassIndependent(\$codebase) => 'plugins',
            !str_contains(\$class_storage->name, '\\\\') => 'class without namespace',
            !self::isAvailable(\$codebase, \$class_storage) => 'not available',
            default => 'code that may name anything',
        };
    }

    private static function canBeSummarized(");
// bodies of inherited methods
$sub($i, "            self::analyzeInherited(\$statements_analyzer, \$method_id, \$class_storage, \$analyze);\n", str_replace('$CB_ID', '(string) $method_id', $timed('inherited', "self::analyzeInherited(\$statements_analyzer, \$method_id, \$class_storage, \$analyze);")));
$sub($i, "        if (\$names === null) {\n", "        if (\$names === null) {\n            " . $why("!str_contains(\$class_storage->name, '\\\\') ? 'class without namespace' : (TraitBodyReplays::isAvailable(\$codebase, \$class_storage) ? 'code that may name anything' : 'not available')") . "\n");
// both
$sub($i, "        if (\$class_key === null) {\n", "        if (\$class_key === null) {\n            " . $why("TraitBodyReplays::isNamedIn(\$class_storage, \$names) ? 'class named' : (\$class_storage->has_children ? 'class with children' : (TraitBodyReplays::isSpecial(\$codebase, \$class_storage) ? 'class with a provider' : 'class not serializable'))") . "\n");
$sub($i, "            || self::isOneWritten(\$codebase, \$class_storage, \$names)\n        ) {\n", "            || self::isOneWritten(\$codebase, \$class_storage, \$names)\n        ) {\n            " . $why("count(self::\$summaries[\$key] ?? []) >= self::MAX_SUMMARIES ? 'too many summaries' : (TraitBodyReplays::hasOneOf(\$class_storage, \$names) ? 'own member named' : 'member of a child named')") . "\n");
$sub($i, "        if (\$answers === null) {\n", "        " . $why("\$journal->is_incomplete ? 'incomplete, ' . (\$GLOBALS['cb_incomplete'] ?? '') : (\$answers === null ? 'own member seen' : (\$same_answers !== null ? (\$journal->isSameAs(self::\$summaries[\$key][\$same_answers][0]) ? 'confirms a summary' : 'refutes a summary') : (self::isNamedElsewhere(\$class_storage) ? 'summary to confirm' : 'summary')))") . "\n        if (\$answers === null) {\n");
$sub($i, "                    ++self::\$replay_count;\n                } else {\n", "                    ++self::\$replay_count;\n                    " . $why("'replayed'") . "\n                } else {\n                    " . $why("'replay refused'") . "\n");
$sub($j, "is_incomplete = true;", "is_incomplete = true;\n\$cb = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3);\n\$GLOBALS['cb_incomplete'] = \$cb[0]['function'] . ' ' . basename(\$cb[0]['file'] ?? '') . ' ' . (\$cb[1]['function'] ?? '');\n", null);
