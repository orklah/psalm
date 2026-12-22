<?php // php fast.php <psalm dir> <cold|mimic> <seconds> <lane>: many short launches that read a request from STDIN
// cold: Psalm without a recorded cache answers right after it read the request; mimic: two small scripts, no Psalm
use Symfony\Component\Process\Process;
[$_, $psalm, $mode, $seconds, $lane] = $argv;
require "$psalm/vendor/autoload.php";
$p = sys_get_temp_dir() . "/ovf$lane";
@mkdir("$p/src", 0777, true);
file_put_contents("$p/composer.json", '{"autoload": {"psr-4": {"App\\\\": "src/"}}}');
file_put_contents("$p/src/A.php", "<?php\nnamespace App;\n\nfinal class A {}\n");
file_put_contents("$p/psalm.xml", '<?xml version="1.0"?><psalm errorLevel="1" findUnusedCode="false" runTaintAnalysis="false" cacheDirectory="cache"><projectFiles><directory name="src" /></projectFiles></psalm>');
(new Process(['composer', 'dump-autoload', '--quiet'], $p, null, null, 120))->mustRun();
$request = json_encode(['overlays' => [['path' => 'src/A.php', 'contents' => str_repeat(' ', 300)]], 'whole_project' => false]);
$trace = "$p/trace.txt";
$command = $mode === 'cold'
    ? [PHP_BINARY, '-d', 'zend.assertions=1', "$psalm/psalm", '--overlays-from=-', '--output-format=json', '--no-progress', '--threads=1']
    : [PHP_BINARY, __DIR__ . '/first.php'];
$get = static function (object $o, string $name): mixed {
    for ($c = new ReflectionClass($o); $c; $c = $c->getParentClass()) {
        if ($c->hasProperty($name)) { return $c->getProperty($name)->getValue($o); }
    }
    return 'no ' . $name;
};
$n = $hangs = 0; $codes = []; $max = 0.0; $end = microtime(true) + (float) $seconds;
while (microtime(true) < $end && $hangs < 4) {
    @unlink($trace);
    $q = new Process($command, $p, ['OVT' => $trace], $request, null);
    $start = microtime(true);
    $q->start();
    while ($q->isRunning() && microtime(true) - $start < 40) { usleep(5_000); }
    $n++;
    if ($q->isRunning()) {
        $hangs++;
        $pipes = $get($q, 'processPipes');
        echo "=== HANG lane $lane run $n; STDIN of the child: ", isset($pipes->pipes[0]) ? 'open in the parent' : 'closed by the parent',
            ', unsent ', strlen((string) $get($pipes, 'inputBuffer')), " bytes\n", @file_get_contents($trace);
        $cmd = 'Get-CimInstance Win32_Process | Where-Object { $_.CommandLine -match "overlays-from|first.php|second.php" } | ForEach-Object { $t = Get-Process -Id $_.ProcessId -ErrorAction SilentlyContinue; "{0} parent {1} age {2:N0}s cpu {3} threads {4} {5}" -f $_.ProcessId, $_.ParentProcessId, ((Get-Date) - $_.CreationDate).TotalSeconds, $t.CPU, (($t.Threads | ForEach-Object { "$($_.ThreadState)/$($_.WaitReason)" }) -join ","), $_.CommandLine }';
        for ($i = 0; $i < 2; $i++) { passthru('powershell -NoProfile -EncodedCommand ' . base64_encode(mb_convert_encoding($cmd, 'UTF-16LE'))); sleep(3); }
        echo 'stdout: ', $q->getOutput(), "\nstderr: ", $q->getErrorOutput(), "\n";
        $q->stop(0);
        continue;
    }
    $max = max($max, microtime(true) - $start);
    $k = $q->getExitCode() . ' ' . substr($q->getOutput(), 0, 60);
    $codes[$k] = ($codes[$k] ?? 0) + 1;
}
printf("lane %s %s: %d runs, %d hangs, longest %.1f s, %s\n", $lane, $mode, $n, $hangs, $max, json_encode($codes));
