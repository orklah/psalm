<?php
// Moodle stops Psalm at every property read on `new $aliasName` or after is_a($x, 'Alias'): un-alias the literal names, so that the rest of the project is analysed.
$d = $argv[1] . '/src/Psalm/Internal/Analyzer/Statements/Expression/';
foreach (['Call/NewAnalyzer.php' => ["return ltrim(\$class_string->value, '\\\\');", "return \$statements_analyzer->getCodebase()->classlikes->getUnAliasedName(ltrim(\$class_string->value, '\\\\'));"],
    'AssertionFinder.php' => ["\$class_name = ltrim(\$second_arg->value, '\\\\');", "\$class_name = \$source->getCodebase()->classlikes->getUnAliasedName(ltrim(\$second_arg->value, '\\\\'));"]] as $f => [$a, $b]) {
    $s = str_replace($a, $b, file_get_contents($d . $f), $n);
    if ($n !== 1) { fwrite(STDERR, "$f: $n replacements\n"); exit(1); }
    file_put_contents($d . $f, $s);
}
