<?php

declare(strict_types=1);

namespace Psalm\Internal;

use Psalm\Codebase;
use ReflectionProperty;

use function count;
use function file_put_contents;
use function getenv;
use function is_array;
use function is_string;
use function json_encode;
use function memory_get_peak_usage;
use function memory_get_usage;
use function strlen;

use const JSON_PRETTY_PRINT;

/**
 * Diagnostic only (PSALM_MEM_AUDIT=<file>): sizes of the small audit items, measured as what freeing them gives back
 *
 * @internal
 */
final class MemAudit
{
    /** @var array<string, mixed> */
    private static array $data = [];

    private static function get(object|string $object, string $name): mixed
    {
        $prop = new ReflectionProperty($object, $name);

        return $prop->isStatic() ? $prop->getValue() : $prop->getValue($object);
    }

    private static function free(object|string $object, string $name, string $label): void
    {
        $prop = new ReflectionProperty($object, $name);
        $value = $prop->isStatic() ? $prop->getValue() : $prop->getValue($object);
        $count = is_array($value) ? count($value) : -1;
        unset($value);
        $before = memory_get_usage();
        if ($prop->isStatic()) {
            $prop->setValue(null, []);
        } else {
            $prop->setValue($object, []);
        }
        self::$data[$label] = ['kb' => (int) (($before - memory_get_usage()) / 1024), 'count' => $count];
    }

    public static function afterAnalysis(Codebase $codebase): void
    {
        $path = (string) getenv('PSALM_MEM_AUDIT');
        if ($path === '') {
            return;
        }

        self::$data['peak_mb'] = (int) (memory_get_peak_usage() / 1048576);
        self::$data['usage_mb'] = (int) (memory_get_usage() / 1048576);

        // NodeTable indexes
        $graph = $codebase->taint_flow_graph;
        if ($graph !== null) {
            $table = self::get($graph, 'table');
            self::$data['node_table_strings'] = count($table->strings);
            self::free($table, 'string_ids', 'node_table.string_ids');
            self::free($table, 'file_ids', 'node_table.file_ids');
        }

        // vendor statements
        $statements_provider = $codebase->statements_provider;
        /** @var array<string, array{mixed, ?string}> $vendor */
        $vendor = self::get($statements_provider, 'vendor_statements');
        $kept = 0;
        $bytes = 0;
        foreach ($vendor as [, $serialized]) {
            if (is_string($serialized)) {
                ++$kept;
                $bytes += strlen($serialized);
            }
        }
        self::$data['vendor_statements.serialized'] = ['count' => $kept, 'kb' => (int) ($bytes / 1024)];
        unset($vendor);
        self::free($statements_provider, 'vendor_statements', 'vendor_statements');

        // parser cache: packed entries of files analysed or not, live entries
        $parser_cache_provider = $statements_provider->parser_cache_provider;
        if ($parser_cache_provider !== null) {
            $cache = self::get($parser_cache_provider, 'stmtCache');
            /** @var array<string, string> $analyzed */
            $analyzed = self::get($codebase->analyzer, 'files_with_analysis_results');
            /** @var array<string, string> $packed */
            $packed = self::get($cache, 'packed');
            $counts = ['analyzed' => [0, 0], 'not_analyzed' => [0, 0]];
            foreach ($packed as $key => $payload) {
                $side = isset($analyzed[$key]) ? 'analyzed' : 'not_analyzed';
                $counts[$side][0]++;
                $counts[$side][1] += strlen($payload);
            }
            foreach ($counts as $side => [$n, $b]) {
                self::$data['parser.packed.' . $side] = ['count' => $n, 'kb' => (int) ($b / 1024)];
            }
            unset($packed);
            self::free($cache, 'packed', 'parser.packed');
            /** @var array<string, mixed> $live */
            $live = self::get($cache, 'cache');
            $not_analyzed = 0;
            foreach ($live as $key => $_) {
                if (!isset($analyzed[$key])) {
                    ++$not_analyzed;
                }
            }
            self::$data['parser.cache.not_analyzed_count'] = $not_analyzed;
            unset($live);
            self::free($cache, 'cache', 'parser.cache');
        }

        // perf collector
        foreach (['files', 'statements', 'functions', 'step_marks', 'marks', 'caps', 'hook_calls'] as $name) {
            self::free(Perf\Collector::class, $name, 'perf.' . $name);
        }

        file_put_contents($path, json_encode(self::$data, JSON_PRETTY_PRINT));
    }
}
