<?php

declare(strict_types=1);

namespace Psalm\Internal;

use ReflectionClass;
use ReflectionObject;
use ReflectionProperty;

use function count;
use function file_put_contents;
use function gc_collect_cycles;
use function get_declared_classes;
use function getenv;
use function is_array;
use function is_object;
use function microtime;
use function serialize;
use function spl_object_id;
use function strlen;
use function json_encode;
use function memory_get_peak_usage;
use function memory_get_usage;
use function str_starts_with;

use const JSON_PRETTY_PRINT;

/**
 * Diagnostic only: memory held by each structure, measured as what freeing it gives back.
 *
 * @internal
 */
final class MemCensus
{
    /** @var array<string, mixed> */
    public static array $data = [];

    public static function on(): bool
    {
        return (string) getenv('PSALM_MEM_CENSUS') !== '';
    }

    public static function mark(string $name): void
    {
        if (!self::on()) {
            return;
        }
        self::$data['marks'][$name] = [
            'usage_mb' => (int) (memory_get_usage() / 1048576),
            'peak_mb' => (int) (memory_get_peak_usage() / 1048576),
            'real_mb' => (int) (memory_get_usage(true) / 1048576),
            'rss_mb' => self::rss(),
        ];
    }

    /** Frees $object->$name (an array) and records what it gave back. */
    public static function free(object $object, string $name, string $section): void
    {
        $prop = new ReflectionProperty($object, $name);
        $value = $prop->getValue($object);
        $count = is_array($value) ? count($value) : -1;
        unset($value);
        $before = memory_get_usage();
        $prop->setValue($object, []);
        if (self::on()) {
            self::$data[$section][$name] = [(int) (($before - memory_get_usage()) / 1024), $count];
        }
    }

    /** Frees every non-empty array property of $object, recording each. */
    public static function freeArrays(object $object, string $section): void
    {
        foreach ((new ReflectionObject($object))->getProperties() as $prop) {
            if ($prop->isStatic() || $prop->isReadOnly() || !$prop->isInitialized($object)) {
                continue;
            }
            $value = $prop->getValue($object);
            if (!is_array($value) || $value === []) {
                continue;
            }
            unset($value);
            $before = memory_get_usage();
            $count = count($prop->getValue($object));
            $prop->setValue($object, []);
            self::$data[$section][$prop->getName()] = [(int) (($before - memory_get_usage()) / 1024), $count];
        }
    }

    /** Frees the object properties of $object one by one (only gives back what nothing else holds). */
    public static function freeObjects(object $object, string $section): void
    {
        foreach ((new ReflectionObject($object))->getProperties() as $prop) {
            if ($prop->isStatic() || $prop->isReadOnly() || !$prop->isInitialized($object)) {
                continue;
            }
            $type = $prop->getType();
            if ($type !== null && !$type->allowsNull()) {
                continue;
            }
            if (!is_object($prop->getValue($object))) {
                continue;
            }
            $before = memory_get_usage();
            $prop->setValue($object, null);
            gc_collect_cycles();
            self::$data[$section][$prop->getName()] = (int) (($before - memory_get_usage()) / 1024);
        }
    }

    /**
     * Frees, field by field, the array fields of every storage, recording what each field gives back over all.
     *
     * @param array<object> $storages
     */
    public static function freeStorageFields(array $storages, string $section): void
    {
        $first = null;
        foreach ($storages as $first) {
            break;
        }
        if ($first === null) {
            return;
        }
        self::$data[$section]['_count'] = count($storages);
        foreach ((new ReflectionObject($first))->getProperties() as $prop) {
            if ($prop->isStatic() || $prop->isReadOnly()) {
                continue;
            }
            $name = $prop->getName();
            $before = memory_get_usage();
            $items = 0;
            foreach ($storages as $storage) {
                if (!$prop->isInitialized($storage)) {
                    continue;
                }
                $value = $prop->getValue($storage);
                if (!is_array($value) || $value === []) {
                    continue;
                }
                $items += count($value);
                unset($value);
                $prop->setValue($storage, []);
            }
            $freed = (int) (($before - memory_get_usage()) / 1024);
            if ($freed > 256) {
                self::$data[$section][$name] = [$freed, $items];
            }
        }
    }

    public static function freeStatics(): void
    {
        foreach (get_declared_classes() as $class) {
            if (!str_starts_with($class, 'Psalm\\') || $class === self::class) {
                continue;
            }
            foreach ((new ReflectionClass($class))->getProperties(ReflectionProperty::IS_STATIC) as $prop) {
                if ($prop->isReadOnly() || !$prop->isInitialized()) {
                    continue;
                }
                $value = $prop->getValue();
                if (!is_array($value) || $value === []) {
                    continue;
                }
                $count = count($value);
                unset($value);
                $before = memory_get_usage();
                $prop->setValue(null, []);
                $freed = (int) (($before - memory_get_usage()) / 1024);
                if ($freed > 1024) {
                    self::$data['statics'][$class . '::$' . $prop->getName()] = [$freed, $count];
                }
            }
        }
    }

    /**
     * Breaks down the MethodStorage objects of every class: counts by origin, then what each parameter field and each
     * method field gives back once reset, by origin, and last what the objects themselves (shells) give back.
     *
     * @param array<string, \Psalm\Storage\ClassLikeStorage> $classlikes
     */
    public static function methodCensus(array $classlikes, \Psalm\Config $config): void
    {
        $methods = [];
        $params = [];
        $counts = [];
        foreach ($classlikes as $storage) {
            $group = self::classGroup($storage, $config);
            $counts[$group] ??= ['classes' => 0, 'methods' => 0, 'params' => 0, 'own_signatures' => 0,
                'inherited_return_types' => 0];
            $counts[$group]['classes']++;
            foreach ($storage->methods as $method) {
                $counts[$group]['methods']++;
                $methods[$group][] = $method;
                foreach ($method->params as $param) {
                    $params[$group][spl_object_id($param)] = $param;
                }
                if ($method->own_signature !== null) {
                    $counts[$group]['own_signatures']++;
                    foreach ($method->own_signature->params as $param) {
                        $params[$group][spl_object_id($param)] = $param;
                    }
                }
                $counts[$group]['inherited_return_types'] += count($method->inherited_return_types);
            }
            $counts[$group]['params'] = count($params[$group] ?? []);
        }
        self::$data['method_census']['counts'] = $counts;
        self::$data['method_census']['declared_properties'] = [
            'MethodStorage' => count((new ReflectionClass(\Psalm\Storage\MethodStorage::class))->getProperties()),
            'FunctionLikeParameter' => count(
                (new ReflectionClass(\Psalm\Storage\FunctionLikeParameter::class))->getProperties(),
            ),
        ];
        self::mark('method_census_start');
        self::internUnions($params, $methods);
        self::mark('unions_interned');
        self::resetFields($params, 'param_fields');
        self::mark('param_fields_freed');
        self::resetFields($methods, 'method_fields');
        self::mark('method_fields_freed');
        unset($methods, $params);
        foreach (['stub', 'internal', 'project', 'vendor'] as $group) {
            $before = memory_get_usage();
            foreach ($classlikes as $storage) {
                if (self::classGroup($storage, $config) === $group) {
                    $storage->methods = [];
                }
            }
            gc_collect_cycles();
            self::$data['method_census']['shells'][$group] = (int) (($before - memory_get_usage()) / 1024);
        }
        self::mark('method_shells_freed');
    }

    /**
     * Replaces each Union of the parameter and method type fields with one shared instance per serialized value,
     * recording per field the Unions seen, distinct instances, distinct values, then what that gives back.
     *
     * @param array<string, array<object>> $param_groups
     * @param array<string, array<object>> $method_groups
     */
    private static function internUnions(array $param_groups, array $method_groups): void
    {
        $table = [];
        $key_bytes = 0;
        $before = memory_get_usage();
        $t = microtime(true);
        foreach ([
            'param' => [$param_groups, ['type', 'signature_type', 'default_type', 'out_type', 'closure_this_type']],
            'method' => [$method_groups, ['return_type', 'signature_return_type', 'self_out_type', 'if_this_is_type']],
        ] as $kind => [$groups, $fields]) {
            foreach ($fields as $field) {
                $seen = 0;
                $ids = [];
                $values = [];
                foreach ($groups as $objects) {
                    foreach ($objects as $object) {
                        $value = $object->$field;
                        if (!$value instanceof \Psalm\Type\Union) {
                            continue;
                        }
                        $seen++;
                        $ids[spl_object_id($value)] = true;
                        $key = serialize($value);
                        $values[$key] = true;
                        if (!isset($table[$key])) {
                            $table[$key] = $value;
                            $key_bytes += strlen($key);
                        } else {
                            $object->$field = $table[$key];
                        }
                    }
                }
                self::$data['method_census']['intern'][$kind . '.' . $field] = [
                    'unions' => $seen,
                    'instances' => count($ids),
                    'values' => count($values),
                ];
            }
        }
        $seconds = microtime(true) - $t;
        gc_collect_cycles();
        self::$data['method_census']['intern']['_gain_kb_with_table'] = (int) (($before - memory_get_usage()) / 1024);
        self::$data['method_census']['intern']['_table'] = ['entries' => count($table), 'key_bytes' => $key_bytes];
        self::$data['method_census']['intern']['_seconds'] = round($seconds, 2);
        unset($table);
        gc_collect_cycles();
        self::$data['method_census']['intern']['_gain_kb'] = (int) (($before - memory_get_usage()) / 1024);
    }

    private static function classGroup(\Psalm\Storage\ClassLikeStorage $storage, \Psalm\Config $config): string
    {
        if ($storage->stubbed) {
            return 'stub';
        }
        if (!$storage->user_defined) {
            return 'internal';
        }
        $file = $storage->location?->file_path;
        return $file !== null && $config->isInProjectDirs($file) ? 'project' : 'vendor';
    }

    /**
     * Resets each array, object or nullable field of the objects to its default, by group, recording [KB, objects set].
     *
     * @param array<string, array<object>> $groups
     */
    private static function resetFields(array $groups, string $section): void
    {
        $first = null;
        foreach ($groups as $objects) {
            foreach ($objects as $first) {
                break 2;
            }
        }
        if ($first === null) {
            return;
        }
        foreach ((new ReflectionObject($first))->getProperties() as $prop) {
            if ($prop->isStatic() || $prop->isReadOnly()) {
                continue;
            }
            $type = $prop->getType();
            if ($prop->hasDefaultValue()) {
                $reset = $prop->getDefaultValue();
            } elseif ($type !== null && $type->allowsNull()) {
                $reset = null;
            } else {
                continue;
            }
            if ($reset !== null && !is_array($reset)) {
                continue;
            }
            $name = $prop->getName();
            foreach ($groups as $group => $objects) {
                $set = 0;
                $before = memory_get_usage();
                foreach ($objects as $object) {
                    if (!$prop->isInitialized($object)) {
                        continue;
                    }
                    $value = $prop->getValue($object);
                    if ($value === null || $value === []) {
                        continue;
                    }
                    unset($value);
                    $set++;
                    $prop->setValue($object, $reset);
                }
                if ($set > 0) {
                    self::$data['method_census'][$section][$name][$group] = [
                        (int) (($before - memory_get_usage()) / 1024),
                        $set,
                    ];
                }
            }
        }
    }

    public static function rss(): int
    {
        $status = (string) @\file_get_contents('/proc/self/status');
        return \preg_match('/VmRSS:\s+(\d+)/', $status, $m) ? (int) ((int) $m[1] / 1024) : -1;
    }

    private static int $forks = 0;

    /** Before each pool forks: what the parent holds, and what gc_mem_caches() hands back (PSALM_FORK_GC). */
    public static function beforeFork(): void
    {
        if (!self::on()) {
            return;
        }
        $n = ++self::$forks;
        if ($n === 1 && (string) getenv("PSALM_CENSUS_AT") === "") {
            $pid = \getmypid();
            \register_shutdown_function(static function () use ($pid): void {
                if (\getmypid() === $pid) {
                    self::dump();
                }
            });
        }
        self::mark('fork' . $n . '_before');
        if ((string) getenv('PSALM_FORK_GC') !== '') {
            $t = microtime(true);
            \gc_mem_caches();
            self::mark('fork' . $n . '_after_gc_mem_caches');
            self::$data['fork_gc_s'][$n] = \round(microtime(true) - $t, 3);
        }
    }

    /** At the end of the analysis: what each structure the main process holds gives back, then exits. */
    public static function analysisEnd(\Psalm\Codebase $codebase): void
    {
        if (!self::on() || (string) getenv('PSALM_CENSUS_AT') !== 'analysis_end') {
            return;
        }
        self::$data['igbinary'] = \extension_loaded('igbinary');
        gc_collect_cycles();
        self::mark('census_start');

        // issues rebuilt with their repeated strings shared
        $prop = new ReflectionProperty(\Psalm\IssueBuffer::class, 'issues_data');
        /** @var array<string, list<\Psalm\Internal\Analyzer\IssueData>> $issues */
        $issues = $prop->getValue();
        $strings = [];
        $intern = static function (string $s) use (&$strings): string {
            return $strings[$s] ??= $s;
        };
        $count = 0;
        $new = [];
        foreach ($issues as $file_path => $file_issues) {
            foreach ($file_issues as $i) {
                $count++;
                $copy = new \Psalm\Internal\Analyzer\IssueData(
                    $intern($i->severity),
                    $i->line_from,
                    $i->line_to,
                    $intern($i->type),
                    $i->message,
                    $intern($i->file_name),
                    $intern($i->file_path),
                    $i->snippet,
                    $i->selected_text,
                    $i->from,
                    $i->to,
                    $i->snippet_from,
                    $i->snippet_to,
                    $i->column_from,
                    $i->column_to,
                    $i->shortcode,
                    $i->error_level,
                    $i->taint_trace,
                    $i->other_references,
                    $i->dupe_key,
                    $intern($i->link),
                    $i->is_security,
                    $i->group_key,
                    $i->cwe_ids,
                    $i->is_fixable,
                );
                $copy->headline = $i->headline;
                $copy->headline_outline = $i->headline_outline;
                $new[$file_path][] = $copy;
            }
        }
        unset($i, $copy, $file_issues);
        $before = memory_get_usage();
        $prop->setValue(null, $new);
        unset($issues);
        self::$data['issues'] = [
            'count' => $count,
            'interning_gain_kb' => (int) (($before - memory_get_usage()) / 1024),
        ];
        unset($new);
        self::mark('issues_interned');

        if ($codebase->taint_flow_graph) {
            self::freeArrays($codebase->taint_flow_graph, 'taint_graph');
            $codebase->taint_flow_graph = null;
            gc_collect_cycles();
            self::mark('taint_graph_freed');
        }
        self::freeArrays($codebase->code_use_graph, 'code_use_graph');
        self::mark('code_use_graph_freed');
        self::freeArrays($codebase->analyzer, 'analyzer');
        self::mark('analyzer_freed');
        self::freeArrays($codebase->file_reference_provider, 'file_reference_provider');
        self::freeArrays($codebase, 'codebase_arrays');
        self::freeArrays($codebase->classlikes, 'classlikes');
        self::freeArrays($codebase->scanner, 'scanner');
        self::freeArrays($codebase->functions, 'functions');
        self::freeArrays($codebase->statements_provider, 'statements_provider');
        self::mark('services_freed');
        self::freeStorageFields(\Psalm\Internal\Provider\ClassLikeStorageProvider::getAll(), 'classlike_storage_fields');
        self::freeStorageFields(\Psalm\Internal\Provider\FileStorageProvider::getAll(), 'file_storage_fields');
        self::mark('storage_fields_freed');
        self::freeStatics();
        self::mark('statics_freed');
        self::dump();
        exit(0);
    }

    public static function dump(): void
    {
        self::mark('end');
        file_put_contents((string) getenv('PSALM_MEM_CENSUS'), json_encode(self::$data, JSON_PRETTY_PRINT));
    }
}
