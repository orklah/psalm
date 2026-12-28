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
file_put_contents($file, $code);
