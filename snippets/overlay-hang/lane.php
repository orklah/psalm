<?php // php lane.php <psalm dir> <stdin|file> <seconds> <lane>: runs overlays until the time is up, dumps what hangs
use Symfony\Component\Process\Process;
[$_, $psalm, $mode, $seconds, $lane] = $argv;
require "$psalm/vendor/autoload.php";
$p = sys_get_temp_dir() . "/ovh$lane";
@mkdir("$p/src", 0777, true);
$A = "<?php\nnamespace App;\n\nclass A\n{\n    public function foo(): int\n    {\n        return 1;\n    }\n}\n";
file_put_contents("$p/composer.json", '{"autoload": {"psr-4": {"App\\\\": "src/"}}}');
file_put_contents("$p/src/A.php", $A);
file_put_contents("$p/src/B.php", "<?php\nnamespace App;\n\nfinal class B\n{\n    public function useA(A \$a): int\n    {\n        return \$a->foo();\n    }\n}\n");
file_put_contents("$p/psalm.xml", '<?xml version="1.0"?><psalm errorLevel="1" findUnusedCode="false" runTaintAnalysis="false" cacheDirectory="cache"><projectFiles><directory name="src" /></projectFiles></psalm>');
(new Process(['composer', 'dump-autoload', '--quiet'], $p, null, null, 120))->mustRun();
$r = new Process([PHP_BINARY, "$psalm/psalm", '--record-references', '--no-progress', '--threads=1'], $p, null, null, 300);
$r->run();
if (!in_array($r->getExitCode(), [0, 2], true)) { echo $r->getOutput(), $r->getErrorOutput(); exit(1); }
$request = json_encode(['overlays' => [['path' => 'src/A.php', 'contents' => str_replace('public function', 'private function', $A)]], 'whole_project' => false]);
file_put_contents("$p/request.json", $request);
$trace = "$p/trace.txt";
$n = $hangs = 0; $codes = []; $max = 0.0;
$end = microtime(true) + (float) $seconds;
while (microtime(true) < $end && $hangs < 3) {
    @unlink($trace);
    $q = new Process([PHP_BINARY, '-d', 'zend.assertions=1', "$psalm/psalm", '--overlays-from=' . ($mode === 'stdin' ? '-' : "$p/request.json"),
        '--output-format=json', '--no-progress', '--threads=1'], $p, ['OVT' => $trace], $mode === 'stdin' ? $request : null, null);
    $start = microtime(true);
    $q->start();
    while ($q->isRunning() && microtime(true) - $start < 60) { usleep(50_000); }
    $n++;
    if ($q->isRunning()) {
        $hangs++;
        echo "=== HANG lane $lane run $n after ", round(microtime(true) - $start), " s\n", @file_get_contents($trace);
        $cmd = 'Get-CimInstance Win32_Process | Where-Object { $_.CommandLine -like "*ovh' . $lane . '*" -or $_.CommandLine -like "*overlays-from*" } | ForEach-Object { $t = Get-Process -Id $_.ProcessId -ErrorAction SilentlyContinue; "{0} parent {1} cpu {2} threads {3} {4}" -f $_.ProcessId, $_.ParentProcessId, $t.CPU, (($t.Threads | ForEach-Object { "$($_.ThreadState)/$($_.WaitReason)" }) -join ","), $_.CommandLine }';
        for ($i = 0; $i < 2; $i++) { passthru('powershell -NoProfile -EncodedCommand ' . base64_encode(mb_convert_encoding($cmd, 'UTF-16LE'))); sleep(3); }
        echo "stdout: ", $q->getOutput(), "\nstderr: ", $q->getErrorOutput(), "\n";
        $q->stop(0);
        continue;
    }
    $max = max($max, microtime(true) - $start);
    $codes[$q->getExitCode()] = ($codes[$q->getExitCode()] ?? 0) + 1;
    if (!in_array($q->getExitCode(), [0, 2], true) && $codes[$q->getExitCode()] < 3) { echo "exit ", $q->getExitCode(), "\n", $q->getOutput(), $q->getErrorOutput(), @file_get_contents($trace); }
}
printf("lane %s %s: %d runs, %d hangs, longest %.1f s, exit codes %s\n", $lane, $mode, $n, $hangs, $max, json_encode($codes));
