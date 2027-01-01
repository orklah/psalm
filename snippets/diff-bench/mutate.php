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
    'constant_value' => 1, 'function_shadow' => 1, 'class_shadow' => 1, 'class_duplicate' => 1, 'alias_added' => 1, 'class_renamed' => 1,
    'class_casing' => 1, 'enum_case' => 1, 'attribute_removed' => 1, 'abstract_method' => 1, 'magic_added' => 1, 'static_toggle' => 1, 'by_ref' => 1,
    'param_default' => 1, 'variadic' => 1, 'property_removed' => 1, 'property_visibility' => 1, 'property_readonly' => 1, 'purity_added' => 1,
    'class_doc_tag' => 1, 'include_removed' => 1, 'use_removed' => 1, 'method_moved' => 1, 'syntax_error' => 1, 'emptied' => 1, 'touched' => 1,
    'killed' => 1, 'concurrent' => 1, 'php_version' => 1,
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

    if ($mutation === 'php_version') {
        $version = ['8.1', '8.3', '8.4', '8.5'][mt_rand(0, 3)];
        $write_config('', $version);

        return $version;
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
        case 'constant_value':
            $c = pick(array_values(array_filter($finder->findInstanceOf($stmts, Stmt\Const_::class), static fn(Node $c): bool => true)));
            $d = pick($finder->find($stmts, static fn(Node $n): bool => $n instanceof Node\Expr\FuncCall && $n->name instanceof Node\Name
                && strtolower($n->name->toString()) === 'define' && isset($n->args[1])));
            if ($c === null && $d === null) {
                return null;
            }
            $value = ['12345', "'mutation'", 'null', "['a' => 1]"][mt_rand(0, 3)];
            $what = $c !== null ? $c->consts[0]->name->name : 'line ' . $d->getStartLine();
            $replace($c !== null ? $c->consts[0]->value : $d->args[1]->value, $value);
            break;
        case 'function_shadow':
            // a function of the namespace now answers the unqualified calls of every file of the namespace
            $calls = $finder->find($stmts, static fn(Node $n): bool => $n instanceof Node\Expr\FuncCall && $n->name instanceof Node\Name && $n->name->isUnqualified());
            $n = pick($finder->findInstanceOf($stmts, Stmt\Namespace_::class));
            $c = pick($calls);
            if ($c === null || $n === null || $n->name === null) {
                return null;
            }
            $what = $n->name->toString() . '\\' . $c->name->toString();
            $new = "$dir/" . explode('/', $file)[0] . '/MutationFunction' . mt_rand(1, 1000) . '.php';
            if (count(explode('/', $file)) === 1) {
                return null;
            }
            file_put_contents($new, "<?php\n\nnamespace {$n->name->toString()};\n\nfunction {$c->name->toString()}(int ...\$a): int { return count(\$a); }\n");

            return "$file $what";
        case 'class_shadow':
        case 'class_duplicate':
        case 'alias_added':
            // a class with the name another file uses, in the namespace of this one
            $n = pick($finder->findInstanceOf($stmts, Stmt\Namespace_::class));
            $c = pick($classes);
            $used = pick(array_values(array_filter($finder->findInstanceOf($stmts, Node\Name::class), static fn(Node $x): bool => $x->isUnqualified()
                && preg_match('/^[A-Z]\w+$/', $x->toString()) === 1)));
            if ($n === null || $n->name === null || $c === null || $used === null) {
                return null;
            }
            $name = $mutation === 'class_duplicate' ? $c->name->name : $used->toString();
            $what = $n->name->toString() . '\\' . $name;
            file_put_contents(dirname($path) . '/Mutation' . mt_rand(1, 1000) . '.php', "<?php\n\nnamespace {$n->name->toString()};\n\n"
                . ($mutation === 'alias_added'
                    ? "class_alias(\\stdClass::class, '" . $n->name->toString() . '\\' . $name . "Alias');\nclass_alias(\\ArrayObject::class, '" . $n->name->toString() . '\\' . $name . "');\n"
                    : "class $name { public int \$mutation = 1; public function mutation(): string { return 'a'; } }\n"));

            return "$file $what";
        case 'class_renamed':
        case 'class_casing':
            $c = pick($classes);
            if ($c === null) {
                return null;
            }
            $what = $c->name->name;
            $replace($c->name, $mutation === 'class_casing' ? strtoupper($c->name->name) : $c->name->name . 'Renamed');
            break;
        case 'enum_case':
            $c = pick($finder->findInstanceOf($stmts, Stmt\EnumCase::class));
            if ($c === null) {
                return null;
            }
            $what = $c->name->name;
            $replace($c, '');
            break;
        case 'attribute_removed':
            $c = pick($finder->findInstanceOf($stmts, Node\AttributeGroup::class));
            if ($c === null) {
                return null;
            }
            $what = 'line ' . $c->getStartLine();
            $replace($c, '');
            break;
        case 'abstract_method':
            $c = pick(array_values(array_filter($classes, static fn(Node $c): bool => ($c->flags & Modifiers::ABSTRACT) !== 0)));
            if ($c === null) {
                return null;
            }
            $what = $c->name->name;
            $edits[] = [$c->getEndFilePos(), $c->getEndFilePos(), "    abstract protected function mutation(int \$a): string;\n"];
            break;
        case 'magic_added':
            $c = pick($classes);
            if ($c === null) {
                return null;
            }
            $what = $c->name->name;
            $edits[] = [$c->getEndFilePos(), $c->getEndFilePos(), [
                "    public function __get(string \$n): int { return 1; }\n",
                "    public function __call(string \$n, array \$a): string { return \$n; }\n",
                "    public function __toString(): string { return 'a'; }\n",
                "    public static function __callStatic(string \$n, array \$a): string { return \$n; }\n",
            ][mt_rand(0, 3)]];
            break;
        case 'static_toggle':
        case 'by_ref':
        case 'param_default':
        case 'variadic':
            $m = pick(array_values(array_filter($methods, static fn(Node $m): bool => match ($mutation) {
                'static_toggle' => $m instanceof Stmt\ClassMethod,
                'param_default' => array_filter($m->params, static fn(Node $p): bool => $p->default !== null) !== [],
                default => isset($m->params[0]) && !$m->params[0]->byRef && !$m->params[0]->variadic && $m->params[0]->flags === 0
                    && ($mutation === 'by_ref' || count($m->params) === 1 && $m->params[0]->default === null),
            })));
            if ($m === null) {
                return null;
            }
            $what = $m->name->name;
            if ($mutation === 'static_toggle') {
                $at = strrpos(substr($code, 0, $m->name->getStartFilePos()), 'function');
                if ($m->isStatic()) {
                    $from = strrpos(substr($code, 0, $at), 'static');
                    $edits[] = [$from, $from + 6, ''];
                } else {
                    $edits[] = [$at, $at, 'static '];
                }
            } elseif ($mutation === 'param_default') {
                $p = pick(array_values(array_filter($m->params, static fn(Node $p): bool => $p->default !== null)));
                $edits[] = [$p->var->getEndFilePos() + 1, $p->getEndFilePos() + 1, ''];
            } else {
                $at = $m->params[0]->var->getStartFilePos();
                $edits[] = [$at, $at, $mutation === 'by_ref' ? '&' : '...'];
            }
            break;
        case 'property_removed':
        case 'property_visibility':
        case 'property_readonly':
            $p = pick(array_values(array_filter($finder->findInstanceOf($stmts, Stmt\Property::class), static fn(Node $p): bool => match ($mutation) {
                'property_visibility' => ($p->flags & (Modifiers::PUBLIC | Modifiers::PROTECTED)) !== 0,
                'property_readonly' => $p->type !== null && $p->props[0]->default === null && ($p->flags & (Modifiers::READONLY | Modifiers::STATIC)) === 0,
                default => true,
            })));
            if ($p === null) {
                return null;
            }
            $what = $p->props[0]->name->name;
            if ($mutation === 'property_removed') {
                $replace($p, '');
            } elseif ($mutation === 'property_readonly') {
                $edits[] = [$p->type->getStartFilePos(), $p->type->getStartFilePos(), 'readonly '];
            } else {
                $word = ($p->flags & Modifiers::PUBLIC) !== 0 ? 'public' : 'protected';
                $at = strpos($code, $word, $p->getStartFilePos());
                $edits[] = [$at, $at + strlen($word), 'private'];
            }
            break;
        case 'purity_added':
            $m = pick(array_values(array_filter($methods, static fn(Node $m): bool => $m->getDocComment() === null && $m->attrGroups === [])));
            if ($m === null) {
                return null;
            }
            $what = $m->name->name;
            $tag = ['@psalm-pure', '@psalm-mutation-free', '@internal', '@deprecated', '@psalm-taint-source input', '@return never', '@no-named-arguments',
                '@psalm-taint-escape html', '@throws \\LogicException'][mt_rand(0, 8)];
            $what .= " $tag";
            $edits[] = [$m->getStartFilePos(), $m->getStartFilePos(), "/** $tag */\n    "];
            break;
        case 'class_doc_tag':
            // one line of the docblock of a class-like: a template, a mixin, a magic property or method, an import...
            $n = pick($finder->find($stmts, static fn(Node $n): bool => $n instanceof Stmt\ClassLike
                && preg_match('/^\s*\*\s*@(?!author|see|link|since|package|copyright|license)\S.*$/m', $n->getDocComment()?->getText() ?? '') === 1));
            if ($n === null) {
                return null;
            }
            $doc = $n->getDocComment();
            preg_match_all('/^\s*\*\s*@(?!author|see|link|since|package|copyright|license)\S.*\n/m', $doc->getText(), $m);
            if ($m[0] === []) {
                return null;
            }
            $line = $m[0][mt_rand(0, count($m[0]) - 1)];
            $what = trim($line);
            $edits[] = [$doc->getStartFilePos(), $doc->getEndFilePos() + 1, str_replace($line, '', $doc->getText())];
            break;
        case 'include_removed':
            $s = pick($finder->find($stmts, static fn(Node $s): bool => $s instanceof Stmt\Expression && $s->expr instanceof Node\Expr\Include_));
            if ($s === null) {
                return null;
            }
            $what = 'line ' . $s->getStartLine();
            $replace($s, '');
            break;
        case 'use_removed':
            $s = pick($finder->findInstanceOf($stmts, Stmt\Use_::class));
            if ($s === null) {
                return null;
            }
            $what = $s->uses[0]->name->toString();
            $replace($s, '');
            break;
        case 'method_moved':
            // the line of each method changes, and the last one becomes the first
            $c = pick(array_values(array_filter($finder->findInstanceOf($stmts, Stmt\ClassLike::class), static fn(Node $c): bool => count($c->getMethods()) > 1)));
            if ($c === null) {
                return null;
            }
            $all = $c->getMethods();
            $last = $all[count($all) - 1];
            $from = $last->getDocComment()?->getStartFilePos() ?? $last->getStartFilePos();
            $at = $all[0]->getDocComment()?->getStartFilePos() ?? $all[0]->getStartFilePos();
            $what = $last->name->name;
            $edits[] = [$at, $at, substr($code, $from, $last->getEndFilePos() + 1 - $from) . "\n\n    "];
            $edits[] = [$from, $last->getEndFilePos() + 1, ''];
            break;
        case 'syntax_error':
            $edits[] = [strlen($code), strlen($code), "\nclass {"];
            break;
        case 'emptied':
            $edits[] = [0, strlen($code), "<?php\n"];
            break;
        case 'touched':
            touch($path, time() + 5);

            return $file;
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
