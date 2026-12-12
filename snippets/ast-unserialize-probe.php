<?php
// php ast-unserialize-probe.php <psalm checkout> <project dir> [max files]
// Memory held by the ASTs of the project's files: freshly parsed (A), after a native serialize round trip (B), after
// an igbinary round trip (C, if loaded), and after rebuilding B's objects without a property table (D).
require $argv[1] . '/vendor/autoload.php';

use Psalm\Internal\Provider\StatementsProvider;

$max = (int) ($argv[3] ?? 400);
$files = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($argv[2], FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if ($f->isFile() && str_ends_with($f->getFilename(), '.php') && !str_contains($f->getPathname(), '/vendor/')) {
        $files[] = $f->getPathname();
        if (count($files) >= $max) break;
    }
}
$contents = array_map('file_get_contents', $files);
StatementsProvider::parseStatements('<?php echo 1;', 80400);
gc_collect_cycles();

function mb(int $b): string { return sprintf('%.1f MB', $b / 1048576); }

$m0 = memory_get_usage();
$a = [];
foreach ($contents as $i => $c) { $a[$i] = StatementsProvider::parseStatements($c, 80400); }
$ma = memory_get_usage() - $m0;
echo 'files ', count($files), ' source ', mb(array_sum(array_map('strlen', $contents))), "\n";
echo 'A parsed:            ', mb($ma), "\n";

$ser = array_map('serialize', $a);
echo '  native serialized: ', mb(array_sum(array_map('strlen', $ser))), "\n";
$objects = 0; $classes = [];
$count = function ($v) use (&$count, &$objects, &$classes) {
    if (is_array($v)) { foreach ($v as $x) $count($x); return; }
    if (is_object($v)) { $objects++; $classes[$v::class] = ($classes[$v::class] ?? 0) + 1; foreach ((array) $v as $x) $count($x); }
};
$count($a);
arsort($classes);
echo "  objects $objects, top classes: ", json_encode(array_slice($classes, 0, 8)), "\n";
$a = null; gc_collect_cycles();

$m0 = memory_get_usage();
$b = array_map('unserialize', $ser);
$mb = memory_get_usage() - $m0;
echo 'B native unserialize:', mb($mb), sprintf(' (%+.0f %% vs A, %.0f B per object)', 100 * ($mb - $ma) / $ma, ($mb - $ma) / $objects), "\n";

$setters = [];
$rebuild = function ($v) use (&$rebuild, &$setters) {
    if (is_array($v)) { foreach ($v as $k => $x) $v[$k] = $rebuild($x); return $v; }
    if (!is_object($v)) return $v;
    $cls = $v::class;
    $s = $setters[$cls] ??= [
        (new ReflectionClass($cls))->newInstanceWithoutConstructor(...),
        Closure::bind(function (array $p) { foreach ($p as $k => $x) { $this->$k = $x; } }, null, $cls),
    ];
    $o = ($s[0])();
    $p = [];
    foreach ((array) $v as $k => $x) {
        $k = (string) $k;
        if ($k[0] === "\0") { $k = substr($k, strrpos($k, "\0") + 1); }
        $p[$k] = $rebuild($x);
    }
    $s[1]->call($o, $p);
    return $o;
};
$m0 = memory_get_usage();
$d = $rebuild($b);
$b = null; gc_collect_cycles();
$md = memory_get_usage() - $m0;
echo 'D rebuilt w/o table: ', mb($md + $mb), "\n";
$d = null; gc_collect_cycles();

if (function_exists('igbinary_serialize')) {
    $a = [];
    foreach ($contents as $i => $c) { $a[$i] = StatementsProvider::parseStatements($c, 80400); }
    $ig = array_map('igbinary_serialize', $a);
    $a = null; gc_collect_cycles();
    echo '  igbinary serialized: ', mb(array_sum(array_map('strlen', $ig))), "\n";
    $m0 = memory_get_usage();
    $c2 = array_map('igbinary_unserialize', $ig);
    $mc = memory_get_usage() - $m0;
    echo 'C igbinary unser.:   ', mb($mc), sprintf(' (%+.0f %% vs A)', 100 * ($mc - $ma) / $ma), "\n";
} else {
    echo "C igbinary not loaded\n";
}
echo 'PHP ', PHP_VERSION, "\n";
