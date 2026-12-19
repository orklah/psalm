<?php

declare(strict_types=1);

namespace Psalm\Internal\Analyzer;

use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use Psalm\Codebase;
use Psalm\Internal\MethodIdentifier;

/** Measurement only: what each body analyzed again for an inheriting class uses of its object, and its time */
final class InheritedBodiesProbe
{
    /** @var list<array{0: int, 1: int}> [start, time of the nested bodies] */
    private static array $stack = [];

    /** @var array<string, array<string, mixed>> */
    private static array $features = [];

    public static function start(): void
    {
        self::$stack[] = [hrtime(true), 0];
    }

    public static function setup(int $ns): void
    {
        self::$stack[count(self::$stack) - 1][2] = $ns;
    }

    /** @param array<string, mixed> $row */
    public static function stop(array $row, ?\Psalm\Internal\Codebase\TaintFlowGraph $graph = null): void
    {
        $top = array_pop(self::$stack);
        $total = hrtime(true) - $top[0];
        if (self::$stack) {
            self::$stack[count(self::$stack) - 1][1] += $total;
        }
        $row['total_us'] = intdiv($total, 1000);
        $row['self_us'] = intdiv($total - $top[1], 1000);
        $row['setup_us'] = intdiv($top[2] ?? 0, 1000);
        $row['depth'] = count(self::$stack);
        if ($graph && isset($row['class'])) {
            $t = hrtime(true);
            self::compare($row, $graph);
            if (self::$stack) {
                self::$stack[count(self::$stack) - 1][1] += hrtime(true) - $t;
            }
        }
        file_put_contents((string) getenv('IB_OUT'), json_encode($row) . "\n", FILE_APPEND);
    }

    /** @var array<string, string> */
    private static array $first = [];
    private static int $diffs = 0;

    private static function normalize(string $text, string $class): string
    {
        return (string) preg_replace('/(?<![\w\\\\])' . preg_quote($class, '/') . '(?![\w\\\\]|\.php)/i', '<C>', $text);
    }

    /** @param array<string, mixed> $row */
    private static function compare(array &$row, \Psalm\Internal\Codebase\TaintFlowGraph $graph): void
    {
        $lines = explode("\n", self::normalize(implode("\n", $graph->toLines()), $row['class']));
        sort($lines);
        $text = implode("\n", $lines);
        $row['hash'] = md5($text);
        $row['requests'] = json_decode(
            self::normalize((string) json_encode($row['requests'], JSON_UNESCAPED_SLASHES), str_replace("\\", "\\\\", $row['class'])),
            true,
        );
        $key = $row['method'] . json_encode([$row['props'], $row['methods'], $row['parent_calls'], $row['templates']]);
        if (!isset(self::$first[$key])) {
            self::$first[$key] = (string) gzcompress($row['class'] . "\n" . $text, 1);
            return;
        }
        $first = explode("\n", (string) gzuncompress(self::$first[$key]));
        $first_class = array_shift($first);
        if (implode("\n", $first) !== $text && self::$diffs++ < 1500) {
            file_put_contents((string) getenv('IB_OUT') . '.diff', json_encode([
                'method' => $row['method'],
                'first' => $first_class,
                'class' => $row['class'],
                'flags' => $row['flags'],
                'minus' => array_slice(array_values(array_diff($first, $lines)), 0, 6),
                'plus' => array_slice(array_values(array_diff($lines, $first)), 0, 6),
                'total' => count($lines),
            ]) . "\n", FILE_APPEND);
        }
    }

    /** @return array<string, mixed> */
    public static function describe(
        Codebase $codebase,
        string $class,
        string $declaring_class,
        MethodIdentifier $id,
        Node\Stmt\ClassMethod $stmt,
    ): array {
        $f = self::$features[(string) $id] ??= self::scan($stmt);
        $storage = $codebase->classlike_storage_provider->get($class);
        $props = $methods = [];
        foreach ($f['props'] as $p => $_) {
            $props[$p] = strtolower($storage->declaring_property_ids[$p] ?? '?');
        }
        foreach ($f['methods'] as $m => $_) {
            $methods[$m] = strtolower((string) ($codebase->methods->getDeclaringMethodId(
                new MethodIdentifier($class, $m),
            ) ?? '?'));
        }
        $calls = [];
        foreach ($f['parent_calls'] as $m => $_) {
            $calls[$m] = strtolower((string) ($codebase->methods->getDeclaringMethodId(
                new MethodIdentifier($declaring_class, $m),
            ) ?? '?'));
        }
        return [
            'class' => $class,
            'leaf' => $storage->dependent_classlikes === [],
            'static_types' => self::hasStaticTypes($codebase, $storage, $props, $methods),
            'method' => strtolower((string) $id),
            'props' => $props,
            'methods' => $methods,
            'parent_calls' => $calls,
            'flags' => array_keys($f['flags']),
            'templates' => md5(serialize(array_map(
                static fn(array $t): array => array_map(static fn($u): string => $u->getId(), $t),
                $storage->template_extended_params ?? [],
            ))),
            'lines' => $stmt->getEndLine() - $stmt->getStartLine() + 1,
        ];
    }

    /** @param array<string, string> $props @param array<string, string> $methods */
    private static function hasStaticTypes(Codebase $codebase, \Psalm\Storage\ClassLikeStorage $storage, array $props, array $methods): bool
    {
        $is_static = static fn(?\Psalm\Type\Union $t): bool => $t !== null
            && (str_contains($t->getId(), 'static') || str_contains($t->getId(), '$this'));
        foreach ($props as $p => $c) {
            if ($codebase->classlike_storage_provider->has($c)
                && $is_static($codebase->classlike_storage_provider->get($c)->properties[$p]->type ?? null)
            ) {
                return true;
            }
        }
        foreach ($methods as $id) {
            if ($id === '?') {
                return true;
            }
            $m = $codebase->methods->getStorage(MethodIdentifier::wrap($id));
            if ($is_static($m->return_type) || $is_static($m->signature_return_type)) {
                return true;
            }
        }
        return false;
    }

    /** @return array<string, mixed> */
    private static function scan(Node\Stmt\ClassMethod $stmt): array
    {
        $visitor = new class extends NodeVisitorAbstract {
            public array $f = ['props' => [], 'methods' => [], 'parent_calls' => [], 'flags' => []];
            /** @var array<int, true> */
            private array $handled = [];

            public function enterNode(Node $node): ?int
            {
                if ($node instanceof Node\Stmt\Class_) {
                    return NodeVisitorAbstract::DONT_TRAVERSE_CHILDREN;
                }
                if (($node instanceof Node\Expr\PropertyFetch || $node instanceof Node\Expr\NullsafePropertyFetch)
                    && $node->var instanceof Node\Expr\Variable && $node->var->name === 'this'
                ) {
                    $this->handled[spl_object_id($node->var)] = true;
                    if ($node->name instanceof Node\Identifier) {
                        $this->f['props'][$node->name->name] = true;
                    } else {
                        $this->f['flags']['dynamic'] = true;
                    }
                } elseif (($node instanceof Node\Expr\MethodCall || $node instanceof Node\Expr\NullsafeMethodCall)
                    && $node->var instanceof Node\Expr\Variable && $node->var->name === 'this'
                ) {
                    $this->handled[spl_object_id($node->var)] = true;
                    if ($node->name instanceof Node\Identifier) {
                        $this->f['methods'][strtolower($node->name->name)] = true;
                    } else {
                        $this->f['flags']['dynamic'] = true;
                    }
                } elseif ($node instanceof Node\Expr\Variable) {
                    if ($node->name === 'this' && !isset($this->handled[spl_object_id($node)])) {
                        $this->f['flags']['bare'] = true;
                    } elseif ($node->name instanceof Node\Expr) {
                        $this->f['flags']['dynamic'] = true;
                    }
                } elseif ($node instanceof Node\Expr\StaticCall && $node->class instanceof Node\Name
                    && $node->name instanceof Node\Identifier
                    && in_array(strtolower($node->class->toString()), ['self', 'parent'], true)
                ) {
                    $this->f['parent_calls'][strtolower($node->name->name)] = true;
                    if (strtolower($node->class->toString()) === 'parent') {
                        $this->f['flags']['parent'] = true;
                    }
                } elseif ($node instanceof Node\Name && strtolower($node->toString()) === 'static') {
                    $this->f['flags']['static'] = true;
                } elseif ($node instanceof Node\Expr\FuncCall && $node->name instanceof Node\Name
                    && in_array(strtolower($node->name->toString()), ['get_class', 'get_called_class',
                        'get_object_vars', 'func_get_args', 'compact', 'extract'], true)
                ) {
                    $this->f['flags']['classfn'] = true;
                }
                return null;
            }
        };
        (new NodeTraverser($visitor))->traverse([$stmt]);

        return $visitor->f;
    }
}
