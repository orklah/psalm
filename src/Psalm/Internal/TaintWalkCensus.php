<?php

declare(strict_types=1);

namespace Psalm\Internal;

use Psalm\Internal\DataFlow\Path;
use ReflectionObject;
use ReflectionProperty;

use function count;
use function file_put_contents;
use function getenv;
use function is_array;
use function is_int;
use function is_object;
use function json_encode;
use function memory_get_peak_usage;
use function memory_get_usage;
use function spl_object_id;
use function strlen;

use const JSON_PRETTY_PRINT;

/**
 * Diagnostic only: memory of the taint resolution's structures at the end of its walk.
 *
 * @internal
 */
final class TaintWalkCensus
{
    /** @var array<string, mixed> */
    public static array $data = [];

    private static int $max_round_usage = 0;

    private static int $rounds = 0;

    public static function on(): bool
    {
        return (string) getenv('PSALM_TAINT_CENSUS') !== '';
    }

    public static function mark(string $name): void
    {
        if (!self::on()) {
            return;
        }
        self::$data['marks'][$name] = [
            'usage_mb' => (int) (memory_get_usage() / 1048576),
            'peak_mb' => (int) (memory_get_peak_usage() / 1048576),
        ];
    }

    public static function round(): void
    {
        if (!self::on()) {
            return;
        }
        ++self::$rounds;
        $usage = memory_get_usage();
        if ($usage > self::$max_round_usage) {
            self::$max_round_usage = $usage;
            self::$data['max_round'] = [self::$rounds, (int) ($usage / 1048576)];
        }
    }

    private static function get(object $object, string $name): mixed
    {
        return (new ReflectionProperty($object, $name))->getValue($object);
    }

    private static function set(object $object, string $name, mixed $value): void
    {
        (new ReflectionProperty($object, $name))->setValue($object, $value);
    }

    public static function census(object $resolution, object $table): void
    {
        self::mark('walk_end');
        self::$data['rounds'] = self::$rounds;

        // states per node
        /** @var array<string, array<int, int>> $state_ids */
        $state_ids = self::get($resolution, 'state_ids');
        $hist = ['1' => 0, '2' => 0, '3-4' => 0, '5-8' => 0, '9-16' => 0, '17+' => 0];
        $states = 0;
        foreach ($state_ids as $map) {
            $n = count($map);
            $states += $n;
            $hist[$n === 1 ? '1' : ($n === 2 ? '2' : ($n <= 4 ? '3-4' : ($n <= 8 ? '5-8'
                : ($n <= 16 ? '9-16' : '17+'))))]++;
        }
        self::$data['state_ids'] = ['nodes' => count($state_ids), 'states' => $states, 'hist' => $hist];

        // saving of a node with a single state holding the state itself
        $compact = [];
        foreach ($state_ids as $node => $map) {
            if (count($map) === 1) {
                foreach ($map as $state) {
                    $compact[$node] = $state;
                }
            } else {
                $compact[$node] = $map;
            }
        }
        unset($state_ids, $map);
        $before = memory_get_usage();
        self::set($resolution, 'state_ids', $compact);
        unset($compact);
        self::$data['state_ids']['single_int_saving_kb'] = (int) (($before - memory_get_usage()) / 1024);

        // edges
        /** @var array<string, array<string, Path>> $edges */
        $edges = self::get($resolution, 'forward_edges');
        $hist = ['1' => 0, '2' => 0, '3-4' => 0, '5+' => 0];
        $paths = [];
        $tuples = [];
        $total = 0;
        foreach ($edges as $destinations) {
            $n = count($destinations);
            $total += $n;
            $hist[$n === 1 ? '1' : ($n === 2 ? '2' : ($n <= 4 ? '3-4' : '5+'))]++;
            foreach ($destinations as $path) {
                $paths[spl_object_id($path)] = true;
                $tuples[$path->type . ' ' . $path->length . ' ' . $path->added_taints . ' ' . $path->removed_taints
                    . ' ' . $path->restored_taints] = true;
            }
        }
        self::$data['forward_edges'] = [
            'from' => count($edges),
            'edges' => $total,
            'hist' => $hist,
            'path_objects' => count($paths),
            'distinct_paths' => count($tuples),
        ];
        unset($edges, $destinations, $path, $paths, $tuples);

        // open assignments
        /** @var list<array{array{list<int>, list<int>}, array{int, int}}> $oa */
        $oa = self::get($resolution, 'open_assignments');
        $ints = 0;
        foreach ($oa as [$made]) {
            $ints += count($made[0]) + count($made[1]);
        }
        self::$data['open_assignments'] = ['count' => count($oa), 'made_ints' => $ints];
        unset($oa, $made);

        // counts of the other big ones
        foreach (['entry_callers', 'entry_caller_states', 'entry_taint_dependents', 'later_reaches', 'state_links',
            'nodes', 'sources', 'convergence_open_assignments', 'entry_facts', 'entry_ids', 'observable_depths',
            'specialization_links', 'derived_nodes', 'entry_sinks', 'entry_exits', 'call_entries_reaching',
        ] as $name) {
            $value = self::get($resolution, $name);
            $count = is_array($value) ? count($value) : -1;
            $bytes = 0;
            if (is_array($value)) {
                foreach ($value as $v) {
                    if (!is_array($v) && !is_int($v) && $v !== null && !is_object($v)) {
                        $bytes += strlen((string) $v);
                    }
                }
            }
            self::$data['counts'][$name] = [$count, $bytes];
        }
        unset($value, $v);

        // what freeing each array gives back
        foreach ((new ReflectionObject($resolution))->getProperties() as $prop) {
            if ($prop->isStatic() || $prop->isReadOnly() || !$prop->isInitialized($resolution)) {
                continue;
            }
            $value = $prop->getValue($resolution);
            if (!is_array($value) || $value === []) {
                continue;
            }
            $count = count($value);
            unset($value);
            $before = memory_get_usage();
            $prop->setValue($resolution, []);
            $freed = (int) (($before - memory_get_usage()) / 1024);
            if ($freed > 64) {
                self::$data['freed_kb'][$prop->getName()] = [$freed, $count];
            }
        }
        foreach (['string_ids', 'file_ids', 'strings', 'file_paths'] as $name) {
            $prop = new ReflectionProperty($table, $name);
            $value = $prop->getValue($table);
            $count = is_array($value) ? count($value) : -1;
            unset($value);
            $before = memory_get_usage();
            $prop->setValue($table, []);
            self::$data['table_freed_kb'][$name] = [(int) (($before - memory_get_usage()) / 1024), $count];
        }
        self::mark('after_free');

        file_put_contents((string) getenv('PSALM_TAINT_CENSUS'), json_encode(self::$data, JSON_PRETTY_PRINT));
        exit(0);
    }
}
