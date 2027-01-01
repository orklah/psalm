<?php
// php select.php <project dir> <vendor dir> <psalm dir> <out.json>: the files that only declare things (safe to load one by one), and the class map of the project.
[, $root, $vd, $psalm, $out] = $argv; require "$psalm/vendor/autoload.php"; ini_set('memory_limit', '-1');
use PhpParser\Node\Stmt;
$parser = (new PhpParser\ParserFactory())->createForHostVersion(); $files = $map = [];
$skip = ['node_modules', 'tests', 'test', 'fixtures', '.git', basename($vd)];
$it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), static fn($f) => !$f->isLink() && !($f->isDir() && in_array(strtolower($f->getFilename()), $skip, true))));
foreach ($it as $f) {
    if ($f->getExtension() !== 'php' || $f->getSize() > 2_000_000) continue;
    $p = $f->getPathname(); $ok = true; $n = 0;
    try { $stmts = $parser->parse(file_get_contents($p)) ?? []; } catch (Throwable) { continue; }
    $walk = static function (array $stmts, string $ns) use (&$walk, &$ok, &$n, &$map, $p): void {
        foreach ($stmts as $s) {
            if ($s instanceof Stmt\Namespace_) $walk($s->stmts, $s->name ? $s->name . '\\' : '');
            elseif ($s instanceof Stmt\ClassLike) { $n++; $map[strtolower($ns . $s->name)][] = $p; }
            elseif (!$s instanceof Stmt\Use_ && !$s instanceof Stmt\GroupUse && !$s instanceof Stmt\Declare_ && !$s instanceof Stmt\Nop && !$s instanceof Stmt\Const_ && !$s instanceof Stmt\InlineHTML
                // defined('ABSPATH') || exit; and if (!defined('X')) exit;
                && !($s instanceof Stmt\Expression && $s->expr instanceof PhpParser\Node\Expr\BinaryOp && str_contains(print_r($s->expr, true), 'Expr_Exit'))
                && !($s instanceof Stmt\If_ && count($s->stmts) === 1 && str_contains(print_r($s->stmts, true), 'Expr_Exit'))) $ok = false;
        }
    };
    $walk($stmts, '');
    if ($ok && $n) $files[] = $p;
}
// a class declared twice: its file is not guessed
$map = array_map(static fn($x) => $x[0], array_filter($map, static fn($x) => count($x) === 1));
file_put_contents($out, json_encode(['files' => $files, 'map' => $map], JSON_INVALID_UTF8_IGNORE)); echo count($files), " files to load\n";
