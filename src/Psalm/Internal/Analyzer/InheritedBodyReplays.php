<?php

declare(strict_types=1);

namespace Psalm\Internal\Analyzer;

use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use Psalm\Codebase;
use Psalm\Internal\Codebase\TaintFlowGraph;
use Psalm\Internal\MethodIdentifier;
use Psalm\Type\Union;

/** Prototype: replays the graph of an inherited body for the classes it can't tell apart */
final class InheritedBodyReplays
{
    /** @var array<string, array{props: array<string, true>, methods: array<string, true>, escapes: bool}> */
    private static array $uses = [];

    /** @var array<string, array{string, array<string, mixed>, list<MethodIdentifier>}> */
    private static array $records = [];

    public static int $replayed = 0;
    public static int $depth = 0;

    /** @var array<string, int> */
    private static array $times = [];

    public static function addTime(string $what, int $start): void
    {
        if (self::$times === []) {
            register_shutdown_function(static function (): void {
                fwrite(STDERR, "\ntimes: replayed=" . self::$replayed);
                foreach (self::$times as $k => $ns) {
                    fprintf(STDERR, ", %s=%.2f s", $k, $ns / 1e9);
                }
                fwrite(STDERR, "\n");
            });
        }
        self::$times[$what] = (self::$times[$what] ?? 0) + hrtime(true) - $start;
    }

    public static function clear(): void
    {
        self::$uses = self::$records = [];
    }

    public static function mayShare(Codebase $codebase, string $class): bool
    {
        $storage = $codebase->classlike_storage_provider->get($class);

        return $storage->dependent_classlikes === []
            && $storage->parent_class !== null
            && count($codebase->classlike_storage_provider->get($storage->parent_class)->dependent_classlikes) > 1;
    }

    public static function setUses(MethodIdentifier $id, Node\Stmt\ClassMethod $stmt): void
    {
        self::$uses[(string) $id] ??= self::scan($stmt);
    }

    public static function getKey(Codebase $codebase, string $class, MethodIdentifier $id): ?string
    {
        $uses = self::$uses[(string) $id] ?? null;
        if ($uses === null || ($uses['escapes'] && getenv('IB_REPLAY') !== 'loose')) {
            return null;
        }
        $storage = $codebase->classlike_storage_provider->get($class);
        $key = $id . ' ' . $storage->parent_class . ' ' . (int) $storage->final;
        foreach ($uses['props'] as $name => $_) {
            $declaring = $storage->declaring_property_ids[$name] ?? null;
            if ($declaring === null || strtolower($declaring) === strtolower($class)) {
                return null;
            }
            if (self::isStatic($codebase->classlike_storage_provider->get($declaring)->properties[$name]->type ?? null)) {
                return null;
            }
            $key .= ' $' . $name . '=' . $declaring;
        }
        foreach ($uses['methods'] as $name => $_) {
            $method_id = new MethodIdentifier($class, $name);
            $declaring = $codebase->methods->getDeclaringMethodId($method_id);
            $appearing = $codebase->methods->getAppearingMethodId($method_id);
            if ($declaring === null || $appearing === null
                || strtolower($appearing->fq_class_name) === strtolower($class)
            ) {
                return null;
            }
            $method = $codebase->methods->getStorage($declaring);
            if (self::isStatic($method->return_type) || self::isStatic($method->signature_return_type)) {
                return null;
            }
            $key .= ' ' . $declaring . '=' . $appearing;
        }
        foreach ($storage->template_extended_params ?? [] as $template_class => $params) {
            foreach ($params as $param => $type) {
                $key .= ' ' . $template_class . $param . $type->getId();
            }
        }

        return $key;
    }

    private static function isStatic(?Union $type): bool
    {
        if ($type === null || getenv('IB_REPLAY') === 'loose') {
            return false;
        }
        $id = $type->getId();
        return str_contains($id, 'static') || str_contains($id, '$this');
    }

    public static function has(string $key): bool
    {
        return isset(self::$records[$key]);
    }

    /** @param list<MethodIdentifier> $requests */
    public static function record(string $key, string $class, TaintFlowGraph $graph, array $requests): void
    {
        self::$records[$key] = [$class, $graph->__serialize(), $requests];
    }

    /** @return list<MethodIdentifier> */
    public static function replay(string $key, string $class, TaintFlowGraph $into): array
    {
        $start = hrtime(true);
        [$from, $data, $requests] = self::$records[$key];
        $pattern = [];
        $by = [];
        foreach ([$from => $class, strtolower($from) => strtolower($class)] as $old => $new) {
            $pattern[] = '/(?<![\w\\\\])' . preg_quote($old, '/') . '(?![\w\\\\]|\.php)/';
            $by[] = str_replace('\\', '\\\\', $new);
        }
        $data = self::rename($data, $pattern, $by);
        $graph = new TaintFlowGraph();
        $graph->__unserialize($data);
        $into->addGraph($graph);
        self::$replayed++;
        self::addTime('replays', $start);

        return $requests;
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    private static function rename(array $data, array $pattern, array $by): array
    {
        $new = [];
        foreach ($data as $key => $value) {
            if ($key === 'nodes' || $key === 'edges' || $key === 'paths' || $key === 'file_paths' || $key === 'file_names') {
                $new[$key] = $value;
                continue;
            }
            if ($key === 'ids' || $key === 'strings') {
                $new[$key] = preg_replace($pattern, $by, $value);
                continue;
            }
            if (is_string($key) && str_contains($key, '\\')) {
                $key = preg_replace($pattern, $by, $key);
            }
            if (is_array($value) && $value !== [] && $key !== 'sources' && $key !== 'sinks') {
                $value = self::rename($value, $pattern, $by);
            } elseif (is_string($value) && str_contains($value, '\\') && preg_match('//u', $value)) {
                $value = preg_replace($pattern, $by, $value);
            }
            $new[$key] = $value;
        }

        return $new;
    }

    /** @return array{props: array<string, true>, methods: array<string, true>, escapes: bool} */
    private static function scan(Node\Stmt\ClassMethod $stmt): array
    {
        $visitor = new class extends NodeVisitorAbstract {
            public array $uses = ['props' => [], 'methods' => [], 'escapes' => false];
            /** @var array<int, true> */
            private array $handled = [];

            public function enterNode(Node $node): ?int
            {
                if ($node instanceof Node\Stmt\Class_) {
                    return NodeVisitorAbstract::DONT_TRAVERSE_CHILDREN;
                }
                $is_prop = $node instanceof Node\Expr\PropertyFetch || $node instanceof Node\Expr\NullsafePropertyFetch;
                if (($is_prop || $node instanceof Node\Expr\MethodCall || $node instanceof Node\Expr\NullsafeMethodCall)
                    && $node->var instanceof Node\Expr\Variable && $node->var->name === 'this'
                    && $node->name instanceof Node\Identifier
                ) {
                    $this->handled[spl_object_id($node->var)] = true;
                    if ($is_prop) {
                        $this->uses['props'][$node->name->name] = true;
                    } else {
                        $this->uses['methods'][strtolower($node->name->name)] = true;
                    }
                } elseif ($node instanceof Node\Expr\Variable) {
                    if (($node->name === 'this' && !isset($this->handled[spl_object_id($node)]))
                        || $node->name instanceof Node\Expr
                    ) {
                        $this->uses['escapes'] = true;
                    }
                } elseif ($node instanceof Node\Name && strtolower($node->toString()) === 'static') {
                    $this->uses['escapes'] = true;
                } elseif ($node instanceof Node\Expr\FuncCall && $node->name instanceof Node\Name
                    && in_array(strtolower($node->name->toString()), ['get_class', 'get_called_class',
                        'get_object_vars', 'compact', 'extract'], true)
                ) {
                    $this->uses['escapes'] = true;
                }
                return null;
            }
        };
        (new NodeTraverser($visitor))->traverse([$stmt]);

        return $visitor->uses;
    }
}
