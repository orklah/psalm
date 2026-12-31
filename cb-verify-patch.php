<?php
// cb-verify-patch.php <psalm dir>: makes Psalm dump its taint graph and its mutation levels before the resolution (CB_OUT),
// and analyze all the bodies again (CB_NO_REPLAY)
$d = $argv[1] . '/src/Psalm/Internal/';
$sub = static function (string $f, string $a, string $b) use ($d): void {
    $s = file_get_contents($d . $f);
    if (substr_count($s, $a) !== 1) {
        fwrite(STDERR, "$f: $a\n");
        exit(1);
    }
    file_put_contents($d . $f, str_replace($a, $b, $s));
};
$sub('Codebase/Analyzer.php', "            TypeTokenizer::clearCache();\n            FunctionLikeAnalyzer::clearCache();\n            InternalCallMapHandler::clearCache();\n            Reconciler", "            require '" . __DIR__ . "/cb-verify-dump.php';\n            TypeTokenizer::clearCache();\n            FunctionLikeAnalyzer::clearCache();\n            InternalCallMapHandler::clearCache();\n            Reconciler");
$f = 'Analyzer/TraitBodyReplays.php';
$sub($f, "        if (!self::\$is_enabled\n", "        if (getenv('CB_NO_REPLAY') !== false\n");
$s = file_get_contents($d . $f);
if (str_contains($s, 'function run(')) {
    $sub($f, "            if (\$key === null) {\n                \$analyze();", "            if (\$key === null) {\n                @++\$GLOBALS['cb_no_key'][(\$statements_analyzer === null ? 'trait ' : 'inherited ') . ((self::\$class_keys[\$class] ?? null) === null ? 'class ' : 'names ') . \$class];\n                \$analyze();");
} else {
    $sub($f, "        if (\$key === null) {\n", "        if (\$key === null) {\n            @++\$GLOBALS['cb_no_key'][\$method_id];\n");
}
// why the bodies are analyzed each time
$s = file_get_contents($d . $f);
if (str_contains($s, 'function run(')) {
    $why = static fn(string $r): string => "@++\$GLOBALS['cb_why'][$r];";
    $sub($f, "    private static function getKeyOfTraitMethod(", "    private static function cbWhy(\$codebase, \$source, \$method_storage, \$class_storage): string
    {
        \$l = \$method_storage->location;
        return match (true) {
            \$l === null => 'no location',
            \$method_storage->cased_name === '__construct' => 'constructor',
            \$codebase->config->isInProjectDirs(\$l->file_path) => 'project trait',
            \$codebase->config->mayReportIssuesOfFile(\$l->file_path) => 'reported file',
            IssueBuffer::isRecording() => 'recording',
            DataFlowNode::\$body_suffix !== null || DataFlowNode::\$method_suffixes !== [] => 'in a body',
            \$source->getSuppressedIssues() !== [] => 'suppressed ' . implode(',', \$source->getSuppressedIssues()),
            !self::arePluginsClassIndependent(\$codebase) => 'plugins',
            !self::isAvailable(\$codebase, \$class_storage) => 'not available',
            !self::hasFileOfItsOwn(\$codebase, \$class_storage) => 'file of the class',
            default => 'key of class, context or names',
        };
    }

    private static function getKeyOfTraitMethod(");
    $sub($f, "        \$location = \$method_storage->location;\n\n        if (\$location === null\n            || \$method_storage->cased_name", "        " . $why("'trait: ' . self::cbWhy(\$codebase, \$source, \$method_storage, \$class_storage)") . "\n        \$location = \$method_storage->location;\n\n        if (\$location === null\n            || \$method_storage->cased_name");
    $sub($f, "        if (\$class_key === null || \$context_key === null) {", "        if (\$context_key === null) { " . $why("'context'") . " }\n        if (\$class_key === null || \$context_key === null) {");
    $sub($f, "        self::\$class_keys[\$storage->name] = null;\n", "        self::\$class_keys[\$storage->name] = null;\n        " . $why("'class key asked'") . "\n        foreach (['is_enum', 'anonymous', 'has_children', 'suppressed_issues'] as \$cb) { if (\$storage->\$cb) { " . $why("'class: ' . \$cb") . " } }
        foreach (['return_type_provider', 'capabilities_provider', 'params_provider', 'existence_provider', 'visibility_provider'] as \$cb) { if (\$codebase->methods->\$cb->has(\$storage->name)) { " . $why("'class: ' . \$cb") . " } }
        foreach (['property_existence_provider', 'property_type_provider', 'property_visibility_provider'] as \$cb) { if (\$codebase->properties->\$cb->has(\$storage->name)) { " . $why("'class: ' . \$cb") . " } }\n");
    $sub($f, "        } catch (Throwable) {\n            return null;", "        } catch (Throwable \$cb) {\n            " . $why("'serialize: ' . \$cb->getMessage()") . "\n            return null;");
    $sub($f, "        \$names = self::\$names_of_bodies[\$key];\n\n        return ", "        \$names = self::\$names_of_bodies[\$key];\n        " . $why("'names: ' . (\$names === null ? 'unknown' : (self::hasOneOf(\$class_storage, \$names) ? 'own member' : (self::isNamedIn(\$class_storage, \$names) ? 'named' : 'ok')))") . "\n\n        return ");
}
$f = 'Analyzer/InheritedBodySummaries.php';
if (is_file($d . $f)) {
    $why = static fn(string $r): string => "@++\$GLOBALS['cb_why'][\$GLOBALS['cb_reason'] = 'inherited: ' . $r];";
    $sub($f, "        if (\$names === null || \$class_key === null) {\n", "        if (\$names === null || \$class_key === null) {\n            " . $why("(\$names === null ? 'names unknown' : (TraitBodyReplays::isSeenByHook(\$codebase, \$names) ? 'hook' : (TraitBodyReplays::isNamedIn(\$class_storage, \$names) ? 'named' : (\$class_storage->has_children ? 'has children' : 'special'))))") . "\n");
    $sub($f, "            || TraitBodyReplays::hasOneOf(\$class_storage, \$names)\n        ) {\n", "            || TraitBodyReplays::hasOneOf(\$class_storage, \$names)\n        ) {\n            " . $why("(count(self::\$summaries[\$key] ?? []) >= self::MAX_SUMMARIES ? 'too many summaries' : 'own member named')") . "\n");
    $sub($f, "        if (\$answers === null) {\n", "        " . $why("(\$journal->is_incomplete ? 'incomplete' : (\$answers === null ? 'own member seen' : (\$same_answers !== null ? 'confirming' : (self::isNamedElsewhere(\$class_storage) ? 'summary to confirm' : 'summary'))))") . "\n        if (\$answers === null) {\n");
    $sub($f, "                    ++self::\$replay_count;\n", "                    ++self::\$replay_count;\n                    " . $why("'replayed'") . "\n");
    // the time of each body without that of the bodies in it, by reason
    $sub($f, "            self::run(\$statements_analyzer, \$method_id, \$class_storage, \$analyze);\n", "            \$cb_start = hrtime(true);
            \$cb_outer = \$GLOBALS['cb_inner'] ?? 0;
            \$GLOBALS['cb_inner'] = 0;
            \$GLOBALS['cb_reason'] = 'inherited: other';
            self::run(\$statements_analyzer, \$method_id, \$class_storage, static function () use (\$analyze): void {
                \$reason = \$GLOBALS['cb_reason'];
                \$analyze();
                \$GLOBALS['cb_reason'] = \$reason;
            });
            \$cb_time = hrtime(true) - \$cb_start;
            @\$GLOBALS['cb_seconds'][\$GLOBALS['cb_reason']] += \$cb_time - \$GLOBALS['cb_inner'];
            \$GLOBALS['cb_inner'] = \$cb_outer + \$cb_time;\n");
}
