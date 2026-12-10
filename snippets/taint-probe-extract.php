<?php
// Builds a probe project out of the TaintTest provider snippets, one namespaced file per snippet.
require $argv[1] . '/vendor/autoload.php';
$out = $argv[2];
@mkdir($out . '/src', 0777, true);
$n = 0;
foreach (['providerValidCodeParse', 'providerInvalidCodeParse'] as $provider) {
    foreach (Psalm\Tests\TaintTest::$provider() as $name => $case) {
        $code = is_array($case) ? ($case['code'] ?? $case[0] ?? null) : null;
        if (!is_string($code) || !str_starts_with(ltrim($code), '<?php')) {
            continue;
        }
        if (preg_match('/^\s*(namespace|declare)\b/m', $code) || str_contains($code, '__halt_compiler')) {
            continue;
        }
        $code = preg_replace('/^\s*<\?php/', "<?php\nnamespace P$n;\n", $code, 1);
        file_put_contents($out . '/src/p' . $n . '.php', $code);
        $n++;
    }
}
file_put_contents($out . '/psalm.xml', '<?xml version="1.0"?>
<psalm errorLevel="1" runTaintAnalysis="true" findUnusedCode="false" findUnusedBaselineEntry="false">
    <projectFiles><directory name="src"/></projectFiles>
</psalm>');
echo "$n snippets\n";
