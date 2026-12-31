<?php

declare(strict_types=1);

// Compares what the parsers of Psalm and of nikic/php-parser make of files: php bin/parser/compare.php <version> <path>...
// With --time, also gives the time each takes (three rounds, the best one).

namespace Psalm;

use FilesystemIterator;
use PhpParser\Comment;
use PhpParser\ErrorHandler\Collecting;
use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\ParserFactory;
use PhpParser\PhpVersion;
use Psalm\Internal\PhpVisitor\PartialApplicationVisitor;
use Psalm\Internal\PhpVisitor\SimpleNameResolver;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

use function array_slice;
use function count;
use function file_get_contents;
use function get_object_vars;
use function hrtime;
use function in_array;
use function is_array;
use function is_dir;
use function is_object;
use function ksort;
use function md5;
use function min;
use function printf;
use function serialize;
use function str_ends_with;

require __DIR__ . '/../../vendor/autoload.php';

$time = in_array('--time', $argv, true);
$args = array_values(array_filter(array_slice($argv, 1), static fn(string $arg): bool => $arg !== '--time'));
$version = PhpVersion::fromString($args[0]);
$files = [];
foreach (array_slice($args, 1) as $path) {
    if (!is_dir($path)) {
        $files[] = $path;
        continue;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
        $path,
        FilesystemIterator::SKIP_DOTS,
    )) as $file) {
        if (str_ends_with((string) $file, '.php') && $file->isFile()) {
            $files[] = (string) $file;
        }
    }
}

function normalize(mixed $value): mixed
{
    if (is_array($value)) {
        return array_map(normalize(...), $value);
    }
    if (!is_object($value)) {
        return $value;
    }
    if ($value instanceof Node) {
        $attributes = $value->getAttributes();
        ksort($attributes);
        $data = ['class' => $value::class, 'attributes' => normalize($attributes)];
        foreach ($value->getSubNodeNames() as $name) {
            $data[$name] = normalize($value->$name);
        }
        return $data;
    }
    if ($value instanceof Comment) {
        return [$value::class, $value->jsonSerialize()];
    }
    return [$value::class, get_object_vars($value)];
}

$old = (new ParserFactory())->createForVersion($version);
$new = Internal\Parser\ParserFactory::create($version);
$parse_old = static function (string $code) use ($old): array {
    $errors = new Collecting();
    try {
        $stmts = $old->parse($code, $errors) ?: [];
    } catch (\Throwable $e) {
        $stmts = [];
    }
    (new NodeTraverser(new SimpleNameResolver($errors), new PartialApplicationVisitor()))->traverse($stmts);
    return [$stmts, $errors->getErrors()];
};
$parse_new = static function (string $code) use ($new): array {
    $errors = new Collecting();
    try {
        $stmts = $new->parse($code, $errors) ?: [];
    } catch (\Throwable $e) {
        $stmts = [];
    }
    return [(new SimpleNameResolver($errors))->resolve($stmts), $errors->getErrors()];
};
$errors_of = static fn(array $errors): array => array_map(
    static fn(\PhpParser\Error $e): array => [$e->getRawMessage(), $e->getAttributes()],
    $errors,
);

$different = $with_errors = 0;
foreach ($files as $file) {
    $code = (string) file_get_contents($file);
    [$old_stmts, $old_errors] = $parse_old($code);
    [$new_stmts, $new_errors] = $parse_new($code);
    $with_errors += $old_errors === [] ? 0 : 1;
    if (md5(serialize([normalize($old_stmts), $errors_of($old_errors)]))
        !== md5(serialize([normalize($new_stmts), $errors_of($new_errors)]))
    ) {
        $different++;
        echo "DIFFERENT $file\n";
    }
}
printf("%d files, %d with errors, %d different\n", count($files), $with_errors, $different);

if ($time) {
    $best = [PHP_INT_MAX, PHP_INT_MAX];
    $codes = array_map(file_get_contents(...), $files);
    for ($round = 0; $round < 4; $round++) {
        foreach ([$parse_old, $parse_new] as $i => $parse) {
            $start = hrtime(true);
            foreach ($codes as $code) {
                $parse($code);
            }
            $best[$i] = min($best[$i], hrtime(true) - $start);
        }
    }
    printf("php-parser %.0f ms, Psalm %.0f ms (%.1f %%)\n", $best[0] / 1e6, $best[1] / 1e6, 100 * $best[1] / $best[0] - 100);
}

exit($different === 0 ? 0 : 1);
