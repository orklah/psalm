<?php
// auto_prepend_file: tells at the end of the run where the classes of php-parser came from, and the autoloaders in order.
// The first time FuncCall is asked for, the stack that asked is printed too.
spl_autoload_register(static function (string $class): void {
    static $done = false;
    if (!$done && $class === 'PhpParser\Node\Expr\FuncCall') {
        $done = true;
        ob_start(); debug_print_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 14); $t = ob_get_clean();
        fwrite(STDERR, "FuncCall first asked by:\n$t");
    }
}, true, true);
register_shutdown_function(static function (): void {
    foreach (['PhpParser\Node\Expr\FuncCall', 'PhpParser\Node\Expr\CallLike', 'PhpParser\NodeAbstract', 'PhpParser\ParserAbstract', 'PhpParser\NodeTraverser'] as $c) {
        fwrite(STDERR, "WHERE $c: " . (class_exists($c, false) ? (new ReflectionClass($c))->getFileName() : 'not loaded') . "\n");
    }
    foreach (spl_autoload_functions() as $i => $f) {
        if (is_array($f) && $f[0] instanceof Composer\Autoload\ClassLoader) {
            $d = array_search($f[0], Composer\Autoload\ClassLoader::getRegisteredLoaders(), true);
            fwrite(STDERR, "LOADER $i $d: " . var_export($f[0]->findFile('PhpParser\Node\Expr\FuncCall'), true) . "\n");
        } else fwrite(STDERR, "LOADER $i other\n");
    }
});
