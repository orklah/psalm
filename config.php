<?php
// Usage: php config.php <project dir>: writes psalm-l6.xml, level 6, tests and third-party directories left out.
$root = rtrim($argv[1], '/');
$skip = ['vendor', 'node_modules', 'bower_components', 'tests', 'test', 'testing', 'spec', 'specs', 'fixtures', '.git', 'third_party', 'thirdparty', 'vendors', 'cache', 'lang', 'language', 'languages', 'locale', 'locales', 'i18n', 'stubs'];
$ignored = [];
$walk = function (string $dir) use (&$walk, &$ignored, $skip, $root): void {
    foreach (scandir($dir) as $f) {
        if ($f === '.' || $f === '..' || is_link("$dir/$f") || !is_dir("$dir/$f")) continue;
        if (in_array(strtolower($f), $skip, true)) $ignored[] = substr("$dir/$f", strlen($root) + 1);
        else $walk("$dir/$f");
    }
};
$walk($root);
$x = '<?xml version="1.0"?>' . "\n" . '<psalm errorLevel="6" runTaintAnalysis="false" findUnusedCode="false" findUnusedBaselineEntry="false" findUnusedPsalmSuppress="false" ensureOverrideAttribute="false" loadLibraryPlugins="false" resolveFromConfigFile="true" xmlns="https://getpsalm.org/schema/config">' . "\n<projectFiles><directory name=\".\"/><ignoreFiles allowMissingFiles=\"true\">\n";
foreach ($ignored as $d) $x .= '<directory name="' . htmlspecialchars($d, ENT_XML1 | ENT_QUOTES) . "\"/>\n";
foreach (array_slice($argv, 2) as $f) $x .= '<file name="' . $f . "\"/>\n";
file_put_contents("$root/psalm-l6.xml", $x . "</ignoreFiles></projectFiles>\n<fileExtensions><extension name=\".php\"/><extension name=\".inc\"/></fileExtensions>\n</psalm>\n");
