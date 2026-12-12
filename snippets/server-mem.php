<?php

// Drives an MCP worker session (the code `psalm-mcp --worker` runs) in process through repeated tool calls on a real
// project, and logs memory after each call.
//
// php server-mem.php <psalm dir> <project dir> <config> <scenario> <iterations> <side> <out.jsonl>
//   scenario: edits   = edit a file, psalm_check that file, psalm_inspect it
//             project = edit a file, psalm_check the whole project (no taint)
//             trace   = edit a file, psalm_trace (whole project with taint)
//             refs    = edit a file, psalm_references (re-analyses every file: all are stale after an edit)
//   side: base | gc (gc_collect_cycles() + gc_mem_caches() after each call, logged before and after)
//         | memcaches (gc_mem_caches() alone after each call)
//   SERVER_MEM_THREADS (default 1)

declare(strict_types=1);

use Psalm\Internal\Cli\Mcp;
use Psalm\Internal\CliUtils;
use Psalm\Internal\IncludeCollector;
use Psalm\Internal\Mcp\Session;
use Psalm\Internal\Mcp\Worker;
use Psalm\Report;

[, $psalm_dir, $project_dir, $config_file, $scenario, $iterations, $side, $out] = $argv;
$iterations = (int) $iterations;
// Config reads paths to analyse from the command line
$argv = $_SERVER["argv"] = [$argv[0]];
$threads = (int) (getenv('SERVER_MEM_THREADS') ?: 1);

gc_disable();
ini_set('memory_limit', '-1');
chdir($project_dir);
$project_dir = getcwd();
$config_file = realpath($config_file);

require_once $psalm_dir . '/vendor/autoload.php';
require_once $psalm_dir . '/src/Psalm/Internal/Cli/Psalm.php';
require_once $psalm_dir . '/src/Psalm/Internal/Cli/Mcp.php';

$include_collector = new IncludeCollector();
$vendor_dir = CliUtils::getVendorDir($project_dir);
$autoloaders = CliUtils::loadAutoloaders($include_collector, $project_dir, true, $vendor_dir, true);
$config = CliUtils::initializeConfig($config_file, $project_dir, Report::TYPE_CONSOLE, $autoloaders);
$config->setIncludeCollector($include_collector);
$config->run_taint_analysis = false;
$started_at = time();

$session = Session::create(
    $config,
    $project_dir,
    [],
    Mcp::getSetupFiles($config, $project_dir, $vendor_dir),
    $started_at,
    $threads,
    $threads,
);
$worker = new Worker($session);

// the files to edit: project files with a class, without a closing tag
$candidates = [];
foreach ($config->getProjectDirectories() as $dir) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        $path = $file->getPathname();
        if (!str_ends_with($path, '.php') || !$config->isInProjectDirs($path)) {
            continue;
        }
        $contents = file_get_contents($path);
        if (!str_contains($contents, '?>') && preg_match('/^(?:final |abstract )?class \w+/m', $contents)) {
            $candidates[] = $path;
        }
    }
}
sort($candidates);
$edit_files = [];
$step = max(1, intdiv(count($candidates), 5));
for ($i = 0; $i < 5 && $i * $step < count($candidates); $i++) {
    $edit_files[] = $candidates[$i * $step];
}
$originals = [];
foreach ($edit_files as $path) {
    $originals[$path] = file_get_contents($path);
}
register_shutdown_function(static function () use ($originals): void {
    foreach ($originals as $path => $contents) {
        file_put_contents($path, $contents);
    }
});
fwrite(STDERR, "edit files:\n  " . implode("\n  ", $edit_files) . "\n");

function rss(): array
{
    $status = (string) @file_get_contents('/proc/self/status');
    preg_match('/VmRSS:\s+(\d+)/', $status, $rss);
    preg_match('/VmHWM:\s+(\d+)/', $status, $hwm);

    return [(int) (($rss[1] ?? 0) / 1024), (int) (($hwm[1] ?? 0) / 1024)];
}

function mark(): array
{
    [$rss, $hwm] = rss();

    return [
        'used' => (int) (memory_get_usage() / 1048576),
        'heap' => (int) (memory_get_usage(true) / 1048576),
        'peak' => (int) (memory_get_peak_usage() / 1048576),
        'rss' => $rss,
        'hwm' => $hwm,
        'roots' => gc_status()['roots'],
    ];
}

$log = fopen($out, 'w');
$call = static function (int $i, string $name, array $arguments) use ($worker, $log, $side, $session): void {
    $t = hrtime(true);
    $answer = json_decode($worker->handle(json_encode([
        'name' => $name,
        'arguments' => $arguments,
        'report_path' => sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'psalm-mcp-0123456789abcdef' . DIRECTORY_SEPARATOR . 'check-1.json',
    ])), true);
    $row = ['i' => $i, 'call' => $name, 'status' => $answer['status'], 'len' => strlen($answer['text']),
        'secs' => round((hrtime(true) - $t) / 1e9, 1)] + mark();
    if ($answer['status'] !== 'text') {
        fwrite(STDERR, substr($answer['text'], 0, 2000) . "\n");
    }
    if ($answer['status'] === 'outdated') {
        // which setup file looks written since the session started
        $started_at = (new ReflectionProperty($session, 'started_at'))->getValue($session);
        $setup = (new ReflectionProperty($session, 'setup_states'))->getValue($session);
        $states = (new ReflectionProperty($setup, 'states'))->getValue($setup);
        fwrite(STDERR, "OUTDATED started_at=$started_at\n");
        foreach ($states as $path => $state) {
            if ($state[0] >= $started_at - 2 || $state[4] >= $started_at - 2) {
                fwrite(STDERR, "OUTDATED $path mtime={$state[0]} ctime={$state[4]} read={$state[3]}\n");
            }
        }
    }
    if ($side === 'memcaches') {
        $t = hrtime(true);
        $row['mem_caches'] = (int) (gc_mem_caches() / 1048576);
        $row['gc_secs'] = round((hrtime(true) - $t) / 1e9, 2);
        foreach (mark() as $k => $v) {
            $row['after_' . $k] = $v;
        }
    }
    if ($side === 'gc') {
        $t = hrtime(true);
        $row['cycles'] = gc_collect_cycles();
        $row['mem_caches'] = (int) (gc_mem_caches() / 1048576);
        $row['gc_secs'] = round((hrtime(true) - $t) / 1e9, 2);
        foreach (mark() as $k => $v) {
            $row['after_' . $k] = $v;
        }
    }
    fwrite($log, json_encode($row) . "\n");
    fwrite(STDERR, json_encode($row) . "\n");
};

// first calls: the scan alone (what a language server does when it starts), then the analysis of everything
$call(-1, 'psalm_symbols', ['query' => 'zzzzzz']);
$call(0, 'psalm_check', []);

for ($i = 1; $i <= $iterations; $i++) {
    $file = $edit_files[($i - 1) % count($edit_files)];
    // a new line at the end of the file each time: always a change, never two identical contents
    file_put_contents($file, $originals[$file] . str_repeat("\n// psalm-mem\n", $i));
    // file states compare mtimes
    touch($file, time() + $i);
    clearstatcache();

    switch ($scenario) {
        case 'edits':
            $call($i, 'psalm_check', ['paths' => [$file]]);
            preg_match('/^(?:final |abstract )?class \w+/m', $originals[$file], $m, PREG_OFFSET_CAPTURE);
            $line = substr_count(substr($originals[$file], 0, $m[0][1]), "\n") + 1;
            $call($i, 'psalm_inspect', ['file' => $file, 'line' => $line]);
            break;
        case 'project':
            $call($i, 'psalm_check', []);
            break;
        case 'trace':
            $call($i, 'psalm_trace', []);
            break;
        case 'refs':
            preg_match('/^(?:final |abstract )?class (\w+)/m', $originals[$file], $m, PREG_OFFSET_CAPTURE);
            $line = substr_count(substr($originals[$file], 0, $m[0][1]), "\n") + 1;
            $call($i, 'psalm_references', ['file' => $file, 'line' => $line, 'text' => $m[1][0]]);
            break;
        default:
            throw new RuntimeException('unknown scenario ' . $scenario);
    }
}
