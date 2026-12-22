<?php // adds trace points to the Psalm checkout in $argv[1]: a line per step in the file of $OVT
$dir = $argv[1];
function rep(string $f, string $a, string $b): void {
    $s = file_get_contents($f);
    if (substr_count($s, $a) !== 1) { fwrite(STDERR, "patch: $f: " . substr_count($s, $a) . " x $a\n"); exit(1); }
    file_put_contents($f, str_replace($a, $b, $s));
}
$g = "$dir/src/Psalm/Internal/Cli/OverlayExitGuard.php";
file_put_contents($g, file_get_contents($g) . <<<'P'

/** trace */
function ovt(string $step): void
{
    $f = getenv('OVT');
    if ($f !== false) {
        \file_put_contents($f, \sprintf("%.3f pid %d %s\n", \microtime(true), \getmypid(), $step), \FILE_APPEND);
    }
}
P);
$t = '\Psalm\Internal\Cli\ovt';
rep($g, "        self::\$pid = \$pid === false ? null : \$pid;\n", "        self::\$pid = \$pid === false ? null : \$pid;\n        $t('start');\n");
rep($g, "        self::leaveOutput();\n\n        while (\$answer", "        $t('answer');\n        self::leaveOutput();\n\n        while (\$answer");
rep($g, "        self::answered(\$exit_code);\n\n        exit(", "        self::answered(\$exit_code);\n        $t('answered');\n\n        exit(");
$o = "$dir/src/Psalm/Internal/Cli/OverlayCommand.php";
rep($o, "            \$request = self::readRequest(", "            $t('before request');\n            \$request = self::readRequest(");
rep($o, "            // from the start of the process, as the caller", "            $t('request read');\n            // from the start of the process, as the caller");
rep($o, "            \$engine->validate(\$request);", "            $t('engine created');\n            \$engine->validate(\$request);");
$r = "$dir/src/Psalm/Internal/Fork/PsalmRestarter.php";
rep($r, "        \$process = @proc_open(\$command, [], \$pipes);", "        $t('restarting');\n        \$process = @proc_open(\$command, [], \$pipes);\n        $t('restarted');");
rep($r, "        proc_close(\$process);\n        @unlink", "        $t('child ended ' . \$status['exitcode']);\n        proc_close(\$process);\n        @unlink");
echo "patched\n";
