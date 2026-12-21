<?php

declare(strict_types=1);

namespace Psalm\Internal\Analyzer;

use Psalm\Codebase;
use Psalm\Context;
use Psalm\Internal\Analyzer\Statements\Expression\Call\ParamPropertyMutationResolver;
use Psalm\Internal\Analyzer\Statements\Expression\ObjectHandOffAnalyzer;
use Psalm\Internal\Analyzer\Statements\GlobalAnalyzer;
use Psalm\Type\Union;

/** Measurement only: what the body of a class asks to the root file, and whether a second analysis finds anything */
final class IncludeBodiesProbe
{
    /** @var list<array{trace: array<string, string>, poison: array<string, int>, root: string, global: ?Context,
     *     t: int, child: int, issues: int, edges: int, nodes: int}> */
    private static array $stack = [];

    /** @var array<string, list<array<string, string>>> */
    private static array $traces = [];

    /** @var array<string, int> */
    private static array $passes = [];

    /** @var list<string> */
    public static array $new_issues = [];
    /** @var list<string> */
    public static array $new_edges = [];
    public static string $mode = 'probe';
    /** @var array<string, array{0: mixed, 1: mixed}> */
    public static array $changed = [];
    public static int $issues = 0;
    public static int $edges = 0;
    public static int $nodes = 0;

    public static function note(string $kind, string $name, Codebase $codebase, string $root): void
    {
        if (!self::$stack) {
            return;
        }
        foreach (self::$stack as $i => $frame) {
            // a lookup from another root would not be this body's
            if ($frame['root'] !== $root) {
                self::$stack[$i]['poison']['other-root'] = 1 + ($frame['poison']['other-root'] ?? 0);
                continue;
            }
            self::$stack[$i]['trace']["$kind:$name"] ??= self::answer($kind, $name, $codebase, $root, $frame['global']);
        }
    }

    public static function poison(string $why): void
    {
        foreach (self::$stack as $i => $frame) {
            self::$stack[$i]['poison'][$why] = 1 + ($frame['poison'][$why] ?? 0);
        }
    }

    private static function answer(string $kind, string $name, Codebase $codebase, string $root, ?Context $global): string
    {
        if ($kind === 'k') {
            return self::type($global->constants[$name] ?? null) . '|' . self::type($global->vars_in_scope[$name] ?? null);
        }
        $storage = $codebase->file_storage_provider->get($root);

        return $kind === 'f'
            ? ($storage->declaring_function_ids[$name] ?? '-')
            : ($storage->declaring_constants[$name] ?? '-');
    }

    private static function type(?Union $type): string
    {
        return $type === null ? '-' : $type->getId() . '#' . implode(',', array_keys($type->parent_nodes));
    }

    public static function start(string $root, ?Context $global, Context $class_context, string $class, string $file, Codebase $codebase): bool
    {
        GlobalAnalyzer::clearCache();
        ParamPropertyMutationResolver::clearCache();
        ObjectHandOffAnalyzer::clearCache();
        $phantoms = array_keys($class_context->phantom_classes);
        sort($phantoms);
        $phantom = implode(',', $phantoms) . '|' . implode(',', array_keys($class_context->negated_phantom_classes));
        if (self::$mode === 'skip' && self::matches("$file\0$class", $phantom, $root, $global, $codebase)) {
            file_put_contents((string) getenv('INC_OUT'), json_encode(['class' => $class, 'file' => $file, 'root' => $root, 'pass' => 2, 'us' => 0, 'depth' => 0, 'verify_us' => 0, 'lookups' => 0, 'hit' => true, 'issues' => 0, 'edges' => 0, 'nodes' => 0, 'poison' => []]) . "\n", FILE_APPEND);

            return false;
        }
        self::$stack[] = [
            'trace' => ['p:' => $phantom],
            'poison' => [], 'root' => $root, 'global' => $global, 't' => hrtime(true), 'child' => 0,
            'issues' => self::$issues, 'edges' => self::$edges, 'nodes' => self::$nodes,
        ];
        if (count(self::$stack) === 1) {
            self::$new_issues = self::$new_edges = self::$changed = [];
        }

        return true;
    }

    private static function matches(string $key, string $phantom, string $root, ?Context $global, Codebase $codebase): bool
    {
        foreach (self::$traces[$key] ?? [] as $trace) {
            foreach ($trace as $lookup => $answer) {
                [$kind, $name] = explode(':', $lookup, 2);
                if (($kind === 'p' ? $phantom : self::answer($kind, $name, $codebase, $root, $global)) !== $answer) {
                    continue 2;
                }
            }

            return true;
        }

        return false;
    }

    public static function stop(string $class, string $file, Codebase $codebase): void
    {
        $frame = array_pop(self::$stack);
        $total = hrtime(true) - $frame['t'];
        if (self::$stack) {
            self::$stack[count(self::$stack) - 1]['child'] += $total;
        }
        $key = "$file\0$class";
        $t = hrtime(true);
        $hit = self::matches($key, $frame['trace']['p:'], $frame['root'], $frame['global'], $codebase);
        $verify = hrtime(true) - $t;
        $self_poisoned = $frame['poison'] !== [];
        if (!$hit && !$self_poisoned) {
            self::$traces[$key][] = $frame['trace'];
        }
        $pass = self::$passes[$key] = 1 + (self::$passes[$key] ?? 0);
        $row = [
            'class' => $class, 'file' => $file, 'root' => $frame['root'], 'pass' => $pass, 'us' => intdiv($total, 1000),
            'child_us' => intdiv($frame['child'], 1000), 'verify_us' => intdiv($verify, 1000), 'depth' => count(self::$stack),
            'hit' => $hit, 'poison' => $frame['poison'], 'lookups' => count($frame['trace']),
            'issues' => self::$issues - $frame['issues'], 'edges' => self::$edges - $frame['edges'],
            'nodes' => self::$nodes - $frame['nodes'],
        ];
        $net = array_keys(array_filter(self::$changed, static fn(array $c): bool => $c[0] !== $c[1]));
        $row['net_edges'] = count($net);
        $row['pid'] = getmypid();
        if ($pass > 1) {
            $row['net'] = array_map(static fn(string $k): array => [$k, self::$changed[$k][0] ? (array) self::$changed[$k][0] : null, (array) self::$changed[$k][1]], array_slice($net, 0, 10));
            $row['new_issues'] = array_slice(self::$new_issues, 0, 40);
            $row['new_edges'] = array_slice(self::$new_edges, 0, 10);
        }
        file_put_contents((string) getenv('INC_OUT'), json_encode($row, JSON_INVALID_UTF8_SUBSTITUTE) . "\n", FILE_APPEND);
    }
}

IncludeBodiesProbe::$mode = getenv('INC_MODE') ?: 'off';
