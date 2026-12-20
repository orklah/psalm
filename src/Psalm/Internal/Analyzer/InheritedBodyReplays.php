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
    /** @var array<string, array{props: array<string, true>, methods: array<string, true>, names: array<string, true>, escapes: bool}> */
    private static array $uses = [];

    /**
     * class, graph, requests, siblings named, whether a second class gave the same graph, failures
     *
     * @var array<string, array{string, array<string, mixed>, list<MethodIdentifier>, array<string, true>, bool, int}>
     */
    private static array $records = [];

    /** @var array<string, int> */
    private static array $counts = [];

    private static function count(string $what): void
    {
        self::$counts[$what] = (self::$counts[$what] ?? 0) + 1;
    }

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
                ksort(self::$counts);
                foreach (self::$counts as $k => $n) {
                    fwrite(STDERR, "count: $k = $n\n");
                }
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

        $events = $codebase->config->eventDispatcher;
        if ($events->hasAfterMethodCallAnalysisHandlers()) {
            return false;
        }
        foreach ([...$events->add_taints_checks, ...$events->remove_taints_checks, ...$events->add_call_taints_checks,
            ...$events->remove_call_taints_checks, ...$events->before_expression_checks,
            ...$events->after_expression_checks, ...$events->before_statement_checks,
            ...$events->after_statement_checks, ...$events->after_function_checks,
            ...$events->after_every_function_checks, ...$events->after_functionlike_checks] as $handler
        ) {
            if (!str_starts_with($handler, 'Psalm\\Internal\\')) {
                return false;
            }
        }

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
        // what a class can change without declaring any of the members used
        $key = $id . ' ' . $storage->parent_class . ' ' . json_encode([
            $storage->final,
            $storage->abstract,
            $storage->class_implements,
            $storage->used_traits,
            $storage->taint_specialize,
            $storage->inherits_taint_specialize,
            $storage->taint_property_bag,
            $storage->cli_only,
            $storage->cli_only_instances,
            array_keys($storage->property_taint_sources),
            $storage->sealed_properties,
            $storage->sealed_methods,
            $storage->namedMixins !== [],
            $storage->capabilities_type?->getId(),
        ], JSON_THROW_ON_ERROR);
        if (isset($uses['names'][strtolower($storage->name)])) {
            return null;
        }
        foreach ($uses['props'] as $name => $_) {
            if (isset($storage->declared_pseudo_property_get_names[$name])
                || isset($storage->declared_pseudo_property_set_names[$name])
                || isset($storage->declared_pseudo_property_get_names['$' . $name])
                || isset($storage->declared_pseudo_property_set_names['$' . $name])
            ) {
                return null;
            }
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
            if (isset($storage->pseudo_methods[$name])) {
                return null;
            }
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

    public static function canReplay(string $key, string $class): bool
    {
        $record = self::$records[$key] ?? null;
        if ($record === null || !$record[4]) {
            return false;
        }
        if (isset($record[3][strtolower($class)])) {
            self::count('not replayed, class named in the graph');
            return false;
        }
        return true;
    }

    /**
     * Records the graph of the body for $class. It is only replayed once another class gave the same graph but for
     * its name: a name of the first class that doesn't come from `$this` stays in the graph of the second one.
     *
     * @param list<MethodIdentifier> $requests
     */
    public static function record(
        Codebase $codebase,
        string $key,
        string $class,
        TaintFlowGraph $graph,
        array $requests,
    ): void {
        $old = self::$records[$key] ?? null;
        if ($old !== null && ($old[4] || $old[5] >= 3)) {
            return;
        }
        $data = $graph->__serialize();
        // only caches, which addGraph() leaves out
        unset($data['override_array_sinks'], $data['empty_dispatches'], $data['canonical_paths'],
            $data['empty_arrays']);
        $named = self::getSiblingsNamed($codebase, $class, $data);
        if ($old === null) {
            self::$records[$key] = [$class, $data, $requests, $named, false, 0];
            self::count('first records');
            return;
        }
        $why = null;
        if (isset($named[strtolower($old[0])]) || isset($old[3][strtolower($class)])) {
            $why = 'names the other class';
        } elseif (array_map('strval', $requests) !== array_map('strval', $old[2])) {
            $why = 'requests';
        } else {
            $renamed = self::renameClass($old[1], $old[0], $class);
            foreach ($data as $property => $value) {
                // phpcs:ignore SlevomatCodingStandard.Operators.DisallowEqualOperators
                if ($renamed[$property] != $value) {
                    $why = $property;
                    break;
                }
            }
        }
        if ($why === null) {
            self::$records[$key][3] += $named;
            self::$records[$key][4] = true;
            self::count('verified');
            return;
        }
        self::count('not verified: ' . $why);
        self::$records[$key] = $old[5] >= 2
            ? [$class, [], [], [], false, 3]
            : [$class, $data, $requests, $named, false, $old[5] + 1];
    }

    /** @return array<string, true> */
    private static function getSiblingsNamed(Codebase $codebase, string $class, array $data): array
    {
        unset($data['nodes'], $data['edges'], $data['paths'], $data['file_paths'], $data['file_names'],
            $data['sources'], $data['sinks']);
        preg_match_all('/[\w\\\\\x80-\xff]+/', strtolower(serialize($data)), $matches);
        $tokens = [];
        foreach ($matches[0] as $token) {
            $tokens[ltrim($token, '\\')] = true;
        }
        $storages = $codebase->classlike_storage_provider;
        $parent = $storages->get($class)->parent_class;
        $named = [];
        foreach ($parent === null ? [] : $storages->get($parent)->dependent_classlikes as $name => $_) {
            $name = strtolower($name);
            if ($name !== strtolower($class) && isset($tokens[$name])) {
                $named[$name] = true;
            }
        }
        return $named;
    }

    /** @return list<MethodIdentifier> */
    public static function replay(string $key, string $class, TaintFlowGraph $into): array
    {
        $start = hrtime(true);
        [$from, $data, $requests] = self::$records[$key];
        $graph = new TaintFlowGraph();
        $graph->__unserialize(self::renameClass($data, $from, $class));
        $into->addGraph($graph);
        self::$replayed++;
        self::addTime('replays', $start);

        return $requests;
    }

    private static function renameClass(array $data, string $from, string $class): array
    {
        $pattern = [];
        $by = [];
        foreach ([$from => $class, strtolower($from) => strtolower($class)] as $old => $new) {
            $pattern[] = '/(?<![\w\\\\])' . preg_quote($old, '/') . '(?![\w\\\\]|\.php)/';
            $by[] = str_replace('\\', '\\\\', $new);
        }
        return self::rename($data, $pattern, $by);
    }

    private const KEY_REMOVED = 'key removed: ';

    /** An id holds the lengths of the label and id of a removed key (see DataFlowNode::getForKeyRemoval()) */
    private static function renameString(string $string, array $pattern, array $by): string
    {
        $at = strpos($string, self::KEY_REMOVED);
        if ($at === false || !preg_match('/\G(\d+):/', $string, $m, 0, $at + strlen(self::KEY_REMOVED))) {
            return preg_replace($pattern, $by, $string) ?? $string;
        }
        $offset = $at + strlen(self::KEY_REMOVED) + strlen($m[0]);
        $label = substr($string, $offset, (int) $m[1]);
        $offset += (int) $m[1];
        if (!preg_match('/\G(\d+):/', $string, $m, 0, $offset)) {
            return preg_replace($pattern, $by, $string) ?? $string;
        }
        $offset += strlen($m[0]);
        $label = self::renameString($label, $pattern, $by);
        $id = self::renameString(substr($string, $offset, (int) $m[1]), $pattern, $by);

        return (preg_replace($pattern, $by, substr($string, 0, $at)) ?? '')
            . self::KEY_REMOVED . strlen($label) . ':' . $label . strlen($id) . ':' . $id
            . self::renameString(substr($string, $offset + (int) $m[1]), $pattern, $by);
    }

    /** @return list<string> */
    private static function renameStrings(array $strings, array $pattern, array $by): array
    {
        $new = preg_replace($pattern, $by, $strings);
        foreach ($strings as $i => $string) {
            if ($new[$i] !== $string && str_contains($string, self::KEY_REMOVED)) {
                $new[$i] = self::renameString($string, $pattern, $by);
            }
        }
        return $new;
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
                $new[$key] = self::renameStrings($value, $pattern, $by);
                continue;
            }
            if (is_string($key)) {
                $key = self::renameString($key, $pattern, $by);
            }
            if (is_array($value) && $value !== [] && $key !== 'sources' && $key !== 'sinks') {
                $value = self::rename($value, $pattern, $by);
            } elseif (is_string($value)) {
                $value = self::renameString($value, $pattern, $by);
            }
            $new[$key] = $value;
        }

        return $new;
    }

    /** @return array{props: array<string, true>, methods: array<string, true>, names: array<string, true>, escapes: bool} */
    private static function scan(Node\Stmt\ClassMethod $stmt): array
    {
        $visitor = new class extends NodeVisitorAbstract {
            public array $uses = ['props' => [], 'methods' => [], 'names' => [], 'escapes' => false];
            /** @var array<int, true> */
            private array $handled = [];

            public function enterNode(Node $node): ?int
            {
                if ($node instanceof Node\Scalar\String_) {
                    $this->uses['names'][strtolower(ltrim(strtok($node->value, ':') ?: '', '\\'))] = true;
                } elseif ($node instanceof Node\Name) {
                    $name = $node->getAttribute('resolvedName');
                    $this->uses['names'][strtolower(ltrim(is_string($name) ? $name : $node->toString(), '\\'))] = true;
                }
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
