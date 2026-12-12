<?php

declare(strict_types=1);

namespace Psalm\Internal;

use Psalm\Codebase;
use Psalm\Config;
use Psalm\Internal\Provider\ClassLikeStorageProvider;
use Psalm\Internal\Provider\FileStorageProvider;
use Psalm\Storage\ClassLikeStorage;
use ReflectionObject;
use ReflectionProperty;

use function count;
use function file_put_contents;
use function gc_collect_cycles;
use function getenv;
use function is_array;
use function is_object;
use function json_encode;
use function memory_get_peak_usage;
use function memory_get_usage;
use function microtime;
use function round;
use function serialize;
use function spl_object_id;
use function strtolower;

use const JSON_PRETTY_PRINT;

/**
 * Diagnostic only (PSALM_STORAGE_CENSUS=<file>, PSALM_STORAGE_CENSUS_AT=start|end): what the storages hold, by field and
 * origin, measured as what resetting each field gives back, plus what sharing equal values would give back.
 *
 * @internal
 */
final class StorageCensus
{
    /** @var array<string, mixed> */
    private static array $data = [];

    public static bool $tracking = false;

    /** @var array<string, true> */
    public static array $read_classes = [];

    /** @var array<string, true> */
    public static array $read_methods = [];

    public static function on(): bool
    {
        return (string) getenv('PSALM_STORAGE_CENSUS') !== '';
    }

    public static function at(): string
    {
        return (string) getenv('PSALM_STORAGE_CENSUS_AT') ?: 'start';
    }

    public static function readClass(string $name): void
    {
        if (self::$tracking) {
            self::$read_classes[strtolower($name)] = true;
        }
    }

    public static function readMethod(string $id): void
    {
        if (self::$tracking) {
            self::$read_methods[strtolower($id)] = true;
        }
    }

    private static function mark(string $name): void
    {
        gc_collect_cycles();
        self::$data['marks'][$name] = [
            'usage_mb' => round(memory_get_usage() / 1048576, 1),
            'peak_mb' => round(memory_get_peak_usage() / 1048576, 1),
        ];
    }

    public static function run(Codebase $codebase): never
    {
        self::$tracking = false;
        $config = $codebase->config;
        $classlikes = ClassLikeStorageProvider::getAll();
        self::mark('start');
        self::counts($classlikes, $config);
        self::mark('counted');

        // scan leftovers held next to the storages
        $parser_cache = $codebase->statements_provider->parser_cache_provider;
        if ($parser_cache !== null) {
            $stmt_cache = (new ReflectionProperty($parser_cache, 'stmtCache'))->getValue($parser_cache);
            self::freeArrays($stmt_cache, 'parser_stmt_cache');
        }
        self::freeArrays($codebase->statements_provider, 'statements_provider');
        self::freeArrays($codebase->scanner, 'scanner');
        self::freeArrays($codebase->file_reference_provider, 'file_reference_provider');
        self::mark('scan_leftovers_freed');

        self::internMethodIds($classlikes);
        self::mark('method_ids_interned');
        self::internArrays($classlikes);
        self::mark('arrays_interned');

        $methods = [];
        $params = [];
        $properties = [];
        $constants = [];
        foreach ($classlikes as $storage) {
            $group = self::classGroup($storage, $config);
            foreach ($storage->methods as $method) {
                $methods[$group][] = $method;
                foreach ($method->params as $param) {
                    $params[$group][spl_object_id($param)] = $param;
                }
            }
            foreach ($storage->properties as $property) {
                $properties[$group][] = $property;
            }
            foreach ($storage->constants as $constant) {
                $constants[$group][] = $constant;
            }
        }
        self::resetFields($params, 'param_fields');
        self::mark('param_fields_freed');
        self::resetFields($methods, 'method_fields');
        self::mark('method_fields_freed');
        self::resetFields($properties, 'property_fields');
        self::resetFields($constants, 'constant_fields');
        self::mark('property_constant_fields_freed');
        unset($methods, $params, $properties, $constants);

        $groups = [];
        foreach ($classlikes as $name => $storage) {
            $groups[self::classGroup($storage, $config)][$name] = $storage;
        }
        self::resetFields($groups, 'classlike_fields');
        self::mark('classlike_fields_freed');
        unset($groups);

        $file_groups = [];
        foreach (FileStorageProvider::getAll() as $path => $file_storage) {
            $file_groups[$config->isInProjectDirs($file_storage->file_path) ? 'project' : 'other'][$path]
                = $file_storage;
        }
        self::resetFields($file_groups, 'file_fields');
        self::mark('file_fields_freed');
        unset($file_groups, $classlikes);

        self::mark('end');
        file_put_contents((string) getenv('PSALM_STORAGE_CENSUS'), json_encode(self::$data, JSON_PRETTY_PRINT));
        exit(0);
    }

    private static function classGroup(ClassLikeStorage $storage, Config $config): string
    {
        if ($storage->stubbed) {
            $group = 'stub';
        } elseif (!$storage->user_defined) {
            $group = 'internal';
        } else {
            $file = $storage->location?->file_path;
            $group = $file !== null && $config->isInProjectDirs($file) ? 'project' : 'vendor';
        }
        if (self::at() === 'end' && !isset(self::$read_classes[strtolower($storage->name)])) {
            $group .= '.unread';
        }
        return $group;
    }

    /** @param array<string, ClassLikeStorage> $classlikes */
    private static function counts(array $classlikes, Config $config): void
    {
        $counts = [];
        foreach ($classlikes as $storage) {
            $group = self::classGroup($storage, $config);
            $c = $counts[$group] ?? [];
            $c['classes'] = ($c['classes'] ?? 0) + 1;
            $c['methods'] = ($c['methods'] ?? 0) + count($storage->methods);
            foreach ($storage->methods as $method_lc => $method) {
                $c['params'] = ($c['params'] ?? 0) + count($method->params);
                if (isset(self::$read_methods[strtolower($storage->name) . '::' . $method_lc])) {
                    $c['methods_read'] = ($c['methods_read'] ?? 0) + 1;
                }
            }
            foreach ([
                'properties', 'constants', 'declaring_method_ids', 'appearing_method_ids', 'inheritable_method_ids',
                'overridden_method_ids', 'documenting_method_ids', 'inherited_method_sources', 'class_implements',
                'parent_classes', 'parent_interfaces', 'declaring_property_ids', 'appearing_property_ids',
                'inheritable_property_ids', 'overridden_property_ids', 'pseudo_methods', 'inheriting_trait_methods',
                'dependent_classlikes', 'used_traits', 'attributes', 'docblock_issues',
            ] as $field) {
                $c[$field] = ($c[$field] ?? 0) + count($storage->$field);
            }
            foreach ($storage->overridden_method_ids as $inner) {
                $c['overridden_method_ids.inner'] = ($c['overridden_method_ids.inner'] ?? 0) + count($inner);
            }
            $counts[$group] = $c;
        }
        self::$data['counts'] = $counts;
        self::$data['read'] = ['classes' => count(self::$read_classes), 'methods' => count(self::$read_methods)];
    }

    /** Frees each non-empty array property of $object, recording [KB, entries]. */
    private static function freeArrays(object $object, string $section): void
    {
        foreach ((new ReflectionObject($object))->getProperties() as $prop) {
            if ($prop->isStatic() || $prop->isReadOnly() || !$prop->isInitialized($object)) {
                continue;
            }
            $value = $prop->getValue($object);
            if (!is_array($value) || $value === []) {
                continue;
            }
            $count = count($value);
            unset($value);
            $before = memory_get_usage();
            $prop->setValue($object, []);
            gc_collect_cycles();
            self::$data[$section][$prop->getName()] = [(int) (($before - memory_get_usage()) / 1024), $count];
        }
    }

    /**
     * One MethodIdentifier instance per value in every method id map.
     *
     * @param array<string, ClassLikeStorage> $classlikes
     */
    private static function internMethodIds(array $classlikes): void
    {
        $table = [];
        $refs = 0;
        $instances = [];
        $before = memory_get_usage();
        $t = microtime(true);
        $fields = [
            'declaring_method_ids', 'appearing_method_ids', 'inheritable_method_ids', 'documenting_method_ids',
            'declaring_pseudo_method_ids', 'declaring_pseudo_static_method_ids',
        ];
        foreach ($classlikes as $storage) {
            foreach ($fields as $field) {
                $map = $storage->$field;
                foreach ($map as $k => $id) {
                    $refs++;
                    $instances[spl_object_id($id)] = true;
                    $key = (string) $id;
                    if (isset($table[$key])) {
                        $map[$k] = $table[$key];
                    } else {
                        $table[$key] = $id;
                    }
                }
                $storage->$field = $map;
            }
            $overridden = $storage->overridden_method_ids;
            foreach ($overridden as $name => $inner) {
                foreach ($inner as $k => $id) {
                    $refs++;
                    $instances[spl_object_id($id)] = true;
                    $key = (string) $id;
                    if (isset($table[$key])) {
                        $inner[$k] = $table[$key];
                    } else {
                        $table[$key] = $id;
                    }
                }
                $overridden[$name] = $inner;
            }
            $storage->overridden_method_ids = $overridden;
        }
        $distinct_instances = count($instances);
        unset($instances);
        $values = count($table);
        unset($table, $map, $overridden, $inner);
        gc_collect_cycles();
        self::$data['intern_method_ids'] = [
            'refs' => $refs,
            'instances' => $distinct_instances,
            'values' => $values,
            'gain_kb' => (int) (($before - memory_get_usage()) / 1024),
            'seconds' => round(microtime(true) - $t, 2),
        ];
    }

    /**
     * One array instance per value for each array field of the class-likes whose values are scalars or method ids.
     *
     * @param array<string, ClassLikeStorage> $classlikes
     */
    private static function internArrays(array $classlikes): void
    {
        $fields = [
            'class_implements', 'parent_classes', 'parent_interfaces', 'direct_class_interfaces',
            'direct_interface_parents', 'declaring_method_ids', 'appearing_method_ids', 'inheritable_method_ids',
            'overridden_method_ids', 'documenting_method_ids', 'inherited_method_sources', 'declaring_property_ids',
            'appearing_property_ids', 'inheritable_property_ids', 'overridden_property_ids', 'used_traits',
            'dependent_classlikes', 'invalid_dependencies', 'suppressed_issues', 'initialized_properties',
            'internal', 'string_starts', 'declaring_pseudo_method_ids', 'declaring_pseudo_static_method_ids',
            'template_type_extends_count', 'template_type_implements_count', 'template_type_uses_count',
            'trait_alias_map', 'trait_alias_map_cased', 'trait_visibility_map', 'trait_final_map',
        ];
        foreach ($fields as $field) {
            $table = [];
            $arrays = 0;
            $t = microtime(true);
            $before = memory_get_usage();
            foreach ($classlikes as $storage) {
                $value = $storage->$field;
                if (!is_array($value) || $value === []) {
                    continue;
                }
                $arrays++;
                $key = serialize($value);
                if (isset($table[$key])) {
                    $storage->$field = $table[$key];
                } else {
                    $table[$key] = $value;
                }
            }
            $values = count($table);
            unset($table, $value);
            gc_collect_cycles();
            self::$data['intern_arrays'][$field] = [
                'arrays' => $arrays,
                'values' => $values,
                'gain_kb' => (int) (($before - memory_get_usage()) / 1024),
                'seconds' => round(microtime(true) - $t, 2),
            ];
        }
        // inner arrays of overridden_method_ids
        $table = [];
        $arrays = 0;
        $before = memory_get_usage();
        foreach ($classlikes as $storage) {
            $overridden = $storage->overridden_method_ids;
            foreach ($overridden as $name => $inner) {
                $arrays++;
                $key = serialize($inner);
                if (isset($table[$key])) {
                    $overridden[$name] = $table[$key];
                } else {
                    $table[$key] = $inner;
                }
            }
            $storage->overridden_method_ids = $overridden;
        }
        $values = count($table);
        unset($table, $overridden, $inner);
        gc_collect_cycles();
        self::$data['intern_arrays']['overridden_method_ids.inner'] = [
            'arrays' => $arrays,
            'values' => $values,
            'gain_kb' => (int) (($before - memory_get_usage()) / 1024),
        ];
    }

    /**
     * Resets each array, object or nullable field of the objects to its default, by group, recording [KB, objects set];
     * last, drops the objects themselves (_shells: only what nothing else holds).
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
        foreach ($groups as $group => $objects) {
            self::$data[$section]['_count'][$group] = count($objects);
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
                    if ($value === null || $value === [] || (!is_array($value) && !is_object($value))) {
                        continue;
                    }
                    unset($value);
                    $set++;
                    $prop->setValue($object, $reset);
                }
                gc_collect_cycles();
                $kb = (int) (($before - memory_get_usage()) / 1024);
                if ($set > 0 && $kb > 64) {
                    self::$data[$section][$name][$group] = [$kb, $set];
                }
            }
        }
    }
}
