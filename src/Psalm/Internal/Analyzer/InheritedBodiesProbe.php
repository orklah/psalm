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
    public static function stop(array $row): void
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
        file_put_contents((string) getenv('IB_OUT'), json_encode($row) . "\n", FILE_APPEND);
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
