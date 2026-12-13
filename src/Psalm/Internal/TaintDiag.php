<?php

declare(strict_types=1);

namespace Psalm\Internal;

use function array_keys;
use function arsort;
use function count;
use function file_put_contents;
use function getenv;
use function hrtime;
use function json_encode;
use function strpos;
use function substr;

use const FILE_APPEND;

/**
 * Diagnostic only (branch r3-taint-diag): env PSALM_TAINT_DIAG = output file.
 *
 * @internal
 * @psalm-suppress all
 */
final class TaintDiag
{
    public static function enabled(): bool
    {
        return (bool) getenv('PSALM_TAINT_DIAG');
    }

    public static function write(string $kind, array $data): void
    {
        $file = getenv('PSALM_TAINT_DIAG');
        if (!$file) {
            return;
        }
        $data['kind'] = $kind;
        $data['t'] = hrtime(true) / 1e9;
        file_put_contents($file, json_encode($data) . "\n", FILE_APPEND);
    }

    /** @var array<string, int> */
    private static array $index = [];
    /** @var list<int> */
    private static array $parent = [];
    /** @var array<string, int> node id => component root */
    public static array $component_of = [];

    private static function id(string $id): int
    {
        if (!isset(self::$index[$id])) {
            self::$index[$id] = count(self::$parent);
            self::$parent[] = count(self::$parent);
        }
        return self::$index[$id];
    }

    private static function find(int $x): int
    {
        while (self::$parent[$x] !== $x) {
            self::$parent[$x] = self::$parent[self::$parent[$x]];
            $x = self::$parent[$x];
        }
        return $x;
    }

    private static function union(int $a, int $b): void
    {
        $a = self::find($a);
        $b = self::find($b);
        if ($a !== $b) {
            self::$parent[$a] = $b;
        }
    }

    /**
     * Weakly connected components of the graph, with specializations joined to their base.
     */
    public static function components(array $forward_edges, array $nodes, array $sources, array $sinks): void
    {
        $start = hrtime(true);
        self::$index = [];
        self::$parent = [];
        $sep = ' specialized in ';
        $edges = 0;
        foreach ($forward_edges as $from => $map) {
            $f = self::id((string) $from);
            foreach ($map as $to => $_) {
                $edges++;
                self::union($f, self::id((string) $to));
            }
        }
        foreach ([$nodes, $sources, $sinks] as $rows) {
            foreach ($rows as $id => $_) {
                self::id((string) $id);
            }
        }
        foreach (self::$index as $id => $i) {
            $pos = strpos($id, $sep);
            if ($pos !== false) {
                self::union($i, self::id(substr($id, 0, $pos)));
            }
        }
        $sizes = [];
        $src = [];
        $snk = [];
        self::$component_of = [];
        foreach (self::$index as $id => $i) {
            $r = self::find($i);
            self::$component_of[$id] = $r;
            $sizes[$r] = ($sizes[$r] ?? 0) + 1;
        }
        foreach ($sources as $id => $_) {
            $r = self::$component_of[$id];
            $src[$r] = ($src[$r] ?? 0) + 1;
        }
        foreach ($sinks as $id => $_) {
            $r = self::$component_of[$id];
            $snk[$r] = ($snk[$r] ?? 0) + 1;
        }
        $with_both = 0;
        foreach ($src as $r => $_) {
            if (isset($snk[$r])) {
                $with_both++;
            }
        }
        arsort($sizes);
        $top = [];
        foreach ($sizes as $r => $n) {
            $top[] = ['nodes' => $n, 'sources' => $src[$r] ?? 0, 'sinks' => $snk[$r] ?? 0];
            if (count($top) >= 15) {
                break;
            }
        }
        self::write('wcc', [
            'ids' => count(self::$index),
            'edges' => $edges,
            'components' => count($sizes),
            'with_sources_and_sinks' => $with_both,
            'top' => $top,
            'time' => (hrtime(true) - $start) / 1e9,
        ]);
        self::$index = [];
        self::$parent = [];
    }

    /**
     * @param list<string> $state_nodes
     */
    public static function statesPerComponent(array $state_nodes, float $resolve_time): void
    {
        $per = [];
        $missing = 0;
        foreach ($state_nodes as $id) {
            $r = self::$component_of[$id] ?? null;
            if ($r === null) {
                $pos = strpos($id, ' specialized in ');
                $r = $pos !== false ? (self::$component_of[substr($id, 0, $pos)] ?? null) : null;
            }
            if ($r === null) {
                $missing++;
                continue;
            }
            $per[$r] = ($per[$r] ?? 0) + 1;
        }
        arsort($per);
        $top = [];
        foreach ($per as $r => $n) {
            $top[] = $n;
            if (count($top) >= 15) {
                break;
            }
        }
        self::write('states', [
            'states' => count($state_nodes),
            'missing' => $missing,
            'components_walked' => count($per),
            'top' => $top,
            'resolve_time' => $resolve_time,
        ]);
        self::$component_of = [];
    }
}
