<?php

declare(strict_types=1);

use PhpParser\Modifiers;
use PhpParser\Node;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;

require $argv[4] . '/vendor/autoload.php';

const MUTATIONS = [
    'shift_lines' => 1, 'body_throw' => 1, 'body_delete_stmt' => 1, 'return_type' => 1, 'param_add' => 1,
    'param_type' => 1, 'visibility' => 1, 'rename_method' => 1, 'delete_method' => 1, 'extends_removed' => 1,
    'implements_removed' => 1, 'interface_add_method' => 1, 'trait_use_removed' => 1, 'const_value' => 1,
    'const_delete' => 1, 'property_type' => 1, 'docblock_removed' => 1, 'docblock_types' => 1, 'type_alias' => 1,
    'function_delete' => 1, 'delete_file' => 1, 'rename_file' => 1, 'class_moved' => 1, 'class_flags' => 1,
    'class_added' => 1, 'constructor_assignment' => 1, 'body_echo' => 1, 'config' => 1, 'composer_lock' => 1,
    'vendor_signature' => 1, 'property_default' => 1, 'body_return' => 1, 'taint_source' => 1, 'call_removed' => 1,
];

$vendor_originals = [];

function restore_vendor(string $dir): void
{
    global $vendor_originals;
    foreach ($vendor_originals as $path => $contents) {
        file_put_contents($path, $contents);
    }
    $vendor_originals = [];
}

/** @param array<Node> $nodes */
function pick(array $nodes): ?Node
{
    return $nodes === [] ? null : $nodes[mt_rand(0, count($nodes) - 1)];
}

/**
 * @param list<string> $files
 * @return string|null what was changed, null if this try found nothing
 */
function mutate(string $mutation, string $dir, array $files, Closure $write_config): ?string
{
    global $vendor_originals;

    if ($mutation === 'config') {
        $handlers = ['MixedAssignment', 'MissingReturnType', 'PossiblyNullReference', 'InvalidArgument'];
        $handler = $handlers[mt_rand(0, 3)];
        $write_config("    <issueHandlers><$handler errorLevel=\"suppress\"/></issueHandlers>\n");

        return "suppress $handler";
    }

    if ($mutation === 'composer_lock') {
        file_put_contents("$dir/composer.lock", " \n", FILE_APPEND);

        return 'touched';
    }

    $file = $files[mt_rand(0, count($files) - 1)];

    if ($mutation === 'vendor_signature') {
        static $vendor_files = null;
        if ($vendor_files === null) {
            $vendor_files = [];
            if (is_dir("$dir/vendor")) {
                $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$dir/vendor", FilesystemIterator::SKIP_DOTS));
                foreach ($it as $f) {
                    if ($f->getExtension() === 'php' && !str_contains($f->getPathname(), '/composer/')) {
                        $vendor_files[] = substr($f->getPathname(), strlen($dir) + 1);
                    }
                }
                sort($vendor_files);
            }
        }
        if ($vendor_files === []) {
            return null;
        }
        $file = $vendor_files[mt_rand(0, count($vendor_files) - 1)];
    }

    $path = "$dir/$file";
    if (!is_file($path)) {
        return null;
    }
    $code = (string) file_get_contents($path);

    if ($mutation === 'delete_file') {
        unlink($path);

        return $file;
    }
    if ($mutation === 'rename_file') {
        rename($path, substr($path, 0, -4) . 'Renamed.php');

        return $file;
    }

    try {
        $stmts = (new ParserFactory())->createForNewestSupportedVersion()->parse($code) ?? [];
    } catch (Throwable) {
        return null;
    }

    $finder = new NodeFinder();
    $methods = array_values(array_filter(
        [...$finder->findInstanceOf($stmts, Stmt\ClassMethod::class), ...$finder->findInstanceOf($stmts, Stmt\Function_::class)],
        static fn(Node $m): bool => true,
    ));
    $with_body = array_values(array_filter($methods, static fn(Node $m): bool => ($m->stmts ?? []) !== []));
    $classes = $finder->findInstanceOf($stmts, Stmt\Class_::class);
    $classes = array_values(array_filter($classes, static fn(Node $c): bool => $c->name !== null));
    $types = ['int', 'string', '?string', 'array', 'bool', '\stdClass', 'float'];
    $type = $types[mt_rand(0, count($types) - 1)];

    /** @var list<array{int, int, string}> $edits */
    $edits = [];
    $replace = static function (Node $node, string $with) use (&$edits): void {
        $edits[] = [$node->getStartFilePos(), $node->getEndFilePos() + 1, $with];
    };
    $what = '';

    switch ($mutation) {
        case 'shift_lines':
            $pos = strpos($code, "\n");
            if ($pos === false) {
                return null;
            }
            $edits[] = [$pos, $pos, "\n\n"];
            break;
        case 'body_throw':
        case 'body_echo':
        case 'body_return':
        case 'taint_source':
            $m = pick($with_body);
            if ($m === null) {
                return null;
            }
            $what = $m->name->name;
            $at = $m->stmts[0]->getStartFilePos();
            foreach ($m->stmts[0]->getComments() as $c) {
                $at = min($at, $c->getStartFilePos());
            }
            $edits[] = [$at, $at, match ($mutation) {
                'body_throw' => "if (\\rand(0, 1)) { throw new \\LogicException('m'); }\n        ",
                'body_echo' => "echo 'm';\n        ",
                'body_return' => "if (\\rand(0, 1)) { return " . ['1', "'a'", 'null', '[]', ''][mt_rand(0, 4)] . "; }\n        ",
                'taint_source' => isset($m->params[0]) && $m->params[0]->var instanceof Node\Expr\Variable
                    ? "echo \${$m->params[0]->var->name}; \${$m->params[0]->var->name} = \$_GET['m'];\n        "
                    : "echo \$_GET['m'];\n        ",
            }];
            break;
        case 'body_delete_stmt':
            $m = pick($with_body);
            if ($m === null) {
                return null;
            }
            $what = $m->name->name;
            $replace(pick($m->stmts), '');
            break;
        case 'constructor_assignment':
            $m = pick(array_values(array_filter($with_body, static fn(Node $m): bool => strtolower($m->name->name) === '__construct')));
            if ($m === null) {
                return null;
            }
            $a = pick(array_values(array_filter($m->stmts, static fn(Node $s): bool => $s instanceof Stmt\Expression
                && $s->expr instanceof Node\Expr\Assign && $s->expr->var instanceof Node\Expr\PropertyFetch)));
            if ($a === null) {
                return null;
            }
            $what = 'line ' . $a->getStartLine();
            $replace($a, '');
            break;
        case 'call_removed':
            $s = pick($finder->find($stmts, static fn(Node $s): bool => $s instanceof Stmt\Expression
                && ($s->expr instanceof Node\Expr\MethodCall || $s->expr instanceof Node\Expr\StaticCall || $s->expr instanceof Node\Expr\FuncCall)));
            if ($s === null) {
                return null;
            }
            $what = 'line ' . $s->getStartLine();
            $replace($s, '');
            break;
        case 'return_type':
        case 'vendor_signature':
            $m = pick(array_values(array_filter($methods, static fn(Node $m): bool => $m->returnType !== null)));
            if ($m === null) {
                return null;
            }
            $what = $m->name->name . ' ' . $type;
            $replace($m->returnType, $type);
            break;
        case 'param_type':
            $m = pick(array_values(array_filter($methods, static fn(Node $m): bool => ($m->params[0]->type ?? null) !== null)));
            if ($m === null) {
                return null;
            }
            $what = $m->name->name . ' ' . $type;
            $replace($m->params[0]->type, $type);
            break;
        case 'param_add':
            $m = pick($methods);
            if ($m === null) {
                return null;
            }
            $what = $m->name->name;
            $at = strpos($code, '(', $m->name->getEndFilePos());
            $edits[] = [$at + 1, $at + 1, 'int $mutation' . ($m->params === [] ? '' : ', ')];
            break;
        case 'visibility':
            $m = pick(array_values(array_filter($methods, static fn(Node $m): bool => $m instanceof Stmt\ClassMethod && ($m->flags & Modifiers::PUBLIC) !== 0)));
            if ($m === null) {
                return null;
            }
            $what = $m->name->name;
            $at = strpos($code, 'public', $m->getStartFilePos());
            $edits[] = [$at, $at + 6, ['private', 'protected'][mt_rand(0, 1)]];
            break;
        case 'rename_method':
            $m = pick($methods);
            if ($m === null) {
                return null;
            }
            $what = $m->name->name;
            $replace($m->name, $m->name->name . 'Renamed');
            break;
        case 'delete_method':
            $m = pick(array_values(array_filter($methods, static fn(Node $m): bool => $m instanceof Stmt\ClassMethod)));
            if ($m === null) {
                return null;
            }
            $what = $m->name->name;
            $replace($m, '');
            break;
        case 'function_delete':
            $m = pick(array_values(array_filter($methods, static fn(Node $m): bool => $m instanceof Stmt\Function_)));
            if ($m === null) {
                return null;
            }
            $what = $m->name->name;
            $replace($m, '');
            break;
        case 'extends_removed':
            $c = pick(array_values(array_filter($classes, static fn(Node $c): bool => $c->extends !== null)));
            if ($c === null) {
                return null;
            }
            $what = $c->name->name;
            $at = $c->name->getEndFilePos() + 1;
            $edits[] = [$at, $c->extends->getEndFilePos() + 1, ''];
            break;
        case 'implements_removed':
            $c = pick(array_values(array_filter($classes, static fn(Node $c): bool => $c->implements !== [])));
            if ($c === null) {
                return null;
            }
            $what = $c->name->name;
            $at = ($c->extends ?? $c->name)->getEndFilePos() + 1;
            $edits[] = [$at, $c->implements[count($c->implements) - 1]->getEndFilePos() + 1, ''];
            break;
        case 'interface_add_method':
            $c = pick($finder->findInstanceOf($stmts, Stmt\Interface_::class));
            if ($c === null) {
                return null;
            }
            $what = $c->name->name;
            $edits[] = [$c->getEndFilePos(), $c->getEndFilePos(), "    public function mutation(int \$a): string;\n"];
            break;
        case 'trait_use_removed':
            $c = pick($finder->findInstanceOf($stmts, Stmt\TraitUse::class));
            if ($c === null) {
                return null;
            }
            $replace($c, '');
            break;
        case 'const_value':
        case 'const_delete':
            $c = pick($finder->findInstanceOf($stmts, Stmt\ClassConst::class));
            if ($c === null) {
                return null;
            }
            $what = $c->consts[0]->name->name;
            if ($mutation === 'const_delete') {
                $replace($c, '');
            } else {
                $replace($c->consts[0]->value, ['12345', "'mutation'", 'null', "['a' => 1]"][mt_rand(0, 3)]);
            }
            break;
        case 'property_type':
        case 'property_default':
            $p = pick(array_values(array_filter(
                $finder->findInstanceOf($stmts, Stmt\Property::class),
                static fn(Node $p): bool => ($mutation === 'property_type' ? $p->type : $p->props[0]->default) !== null,
            )));
            if ($p === null) {
                return null;
            }
            $what = $p->props[0]->name->name;
            if ($mutation === 'property_type') {
                $replace($p->type, $type);
            } else {
                $edits[] = [$p->props[0]->name->getEndFilePos() + 1, $p->props[0]->getEndFilePos() + 1, ''];
            }
            break;
        case 'docblock_removed':
        case 'docblock_types':
        case 'type_alias':
            $n = pick($finder->find($stmts, static function (Node $n) use ($mutation): bool {
                $doc = $n->getDocComment()?->getText();

                return $doc !== null && preg_match(match ($mutation) {
                    'docblock_removed' => '/@/',
                    'docblock_types' => '/@\S*(param|return|var)\s+\S*(string|int|array|bool)/',
                    'type_alias' => '/@(psalm|phpstan)-type\s/',
                }, $doc) === 1;
            }));
            if ($n === null) {
                return null;
            }
            $doc = $n->getDocComment();
            $what = 'line ' . $doc->getStartLine();
            $text = $doc->getText();
            $edits[] = [$doc->getStartFilePos(), $doc->getEndFilePos() + 1, match ($mutation) {
                'docblock_removed' => '',
                'docblock_types' => preg_replace_callback(
                    '/(@\S*(?:param|return|var)\s+)(\S*?)(string|int|array|bool)\b/',
                    static fn(array $m): string => $m[1] . $m[2] . ['string' => 'int', 'int' => 'string', 'array' => 'bool', 'bool' => 'float'][$m[3]],
                    $text,
                ),
                'type_alias' => preg_replace('/(@(?:psalm|phpstan)-type\s+\w+\s*=?\s*)(\w)/', '$1 int|$2', $text, 1),
            }];
            break;
        case 'class_moved':
            $n = pick($finder->findInstanceOf($stmts, Stmt\Namespace_::class));
            if ($n === null || $n->name === null) {
                return null;
            }
            $what = $n->name->toString();
            $replace($n->name, $n->name->toString() . '\\Moved');
            break;
        case 'class_flags':
            $c = pick($classes);
            if ($c === null) {
                return null;
            }
            $what = $c->name->name;
            $at = strrpos(substr($code, 0, $c->name->getStartFilePos()), 'class');
            if ($c->flags & Modifiers::FINAL) {
                $from = strrpos(substr($code, 0, $at), 'final');
                $edits[] = [$from, $from + 5, ''];
            } elseif ($c->flags & Modifiers::ABSTRACT) {
                $from = strrpos(substr($code, 0, $at), 'abstract');
                $edits[] = [$from, $from + 8, ''];
            } else {
                $edits[] = [$at, $at, 'final '];
            }
            break;
        case 'class_added':
            $c = pick($classes);
            $n = pick($finder->findInstanceOf($stmts, Stmt\Namespace_::class));
            if ($c === null || $n === null || $n->name === null) {
                return null;
            }
            $new = dirname($path) . '/Mutation' . mt_rand(1, 1000) . '.php';
            $short = basename($new, '.php');
            file_put_contents($new, "<?php\n\nnamespace {$n->name->toString()};\n\nclass $short extends {$c->name->name}\n"
                . "{\n    public function __toString(): string { return \$this->undefinedInMutation(); }\n}\n");

            return substr($new, strlen($dir) + 1);
    }

    usort($edits, static fn(array $a, array $b): int => $b[0] <=> $a[0]);
    $new = $code;
    foreach ($edits as [$from, $to, $with]) {
        $new = substr($new, 0, $from) . $with . substr($new, $to);
    }
    if ($new === $code) {
        return null;
    }
    if ($mutation === 'vendor_signature') {
        $vendor_originals[$path] ??= $code;
    }
    file_put_contents($path, $new);

    return "$file $what";
}
