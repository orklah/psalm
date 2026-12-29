<?php // check-variant.php <psalm dir>: has it analyse the bodies it skips, and write in out/check-<pid>.txt what they give
$dir = $argv[1];
$file = $dir . '/src/Psalm/Internal/Analyzer/IncludedBodies.php';
$code = file_get_contents($file);
$from = '        $codebase = $source->getCodebase();' . "\n";
if (substr_count($code, $from) !== 1) exit(1);
$here = var_export(__DIR__, true);
$code = str_replace($from, $from . "        if (self::\$check === null) {
            require_once $here . '/IncludedBodiesCheck.php';
            \\Psalm\\Tests\\IncludedBodiesCheck::install(\$codebase, static function (string \$difference): void {
                file_put_contents($here . '/../out/check-' . getmypid() . '.txt', \$difference . \"\\n\", FILE_APPEND);
            });
            \$check = self::\$check;
            self::\$check = static function (string \$body_id, Closure \$analyze) use (\$check): void {
                static \$count = 0;
                if (++\$count % 1000 === 0) {
                    file_put_contents($here . '/../out/checked-' . getmypid() . '.txt', (string) \$count);
                }
                \$check(\$body_id, \$analyze);
            };
        }
", $code);
// why each body skipped or analysed again did not match an earlier analysis
foreach ([
    ["foreach (\$answers as \$earlier) {", "foreach (\$answers as \$question => \$earlier) {"],
    ["                    continue 2;", "                    \$GLOBALS['ib_reasons'][\$question] = (\$GLOBALS['ib_reasons'][\$question] ?? 0) + 1;\n                    continue 2;"],
    ["                continue;\n            }\n\n            foreach (\$answers", "                foreach (\$start as \$part => \$value) {
                    if (!is_int(\$part) || self::isSame(\$earlier_start[\$part], \$value)) continue;
                    \$names = [\$part];
                    if (\$part === 5) { \$names = []; foreach (\$value + \$earlier_start[5] as \$property => \$_) if (!self::isSame(\$value[\$property] ?? null, \$earlier_start[5][\$property] ?? null)) \$names[] = \$property; }
                    foreach (\$names as \$name) \$GLOBALS['ib_reasons']['start: ' . \$name] = (\$GLOBALS['ib_reasons']['start: ' . \$name] ?? 0) + 1;
                }
                continue;\n            }\n\n            foreach (\$answers"],
    ["        // recorded issues may be discarded\n", "        \$GLOBALS['ib_bodies'][\$body_id] = (\$GLOBALS['ib_bodies'][\$body_id] ?? 0) + 1;\n        // recorded issues may be discarded\n"],
] as $i => [$a, $b]) {
    if (substr_count($code, $a) !== 1) { fwrite(STDERR, "reason $i: " . substr_count($code, $a) . "\n"); exit(1); }
    $code = str_replace($a, $b, $code);
}
$code = str_replace("(string) \$count);", "(string) \$count);
                    \$reasons = \$GLOBALS['ib_reasons'] ?? [];
                    arsort(\$reasons);
                    \$bodies = \$GLOBALS['ib_bodies'] ?? [];
                    arsort(\$bodies);
                    file_put_contents($here . '/../out/reasons-' . getmypid() . '.txt', json_encode(['bodies' => count(\$bodies), 'analyses' => array_sum(\$bodies), 'times' => array_count_values(\$bodies), 'most' => array_slice(\$bodies, 0, 25), 'reasons' => array_slice(\$reasons, 0, 60)], JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE));", $code, $n);
if ($n !== 1) exit(1);
file_put_contents($file, $code);
