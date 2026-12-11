<?php

declare(strict_types=1);

namespace Psalm\Internal;

use ReflectionClass;
use ReflectionObject;
use ReflectionProperty;

use function array_key_exists;
use function array_slice;
use function arsort;
use function count;
use function file_put_contents;
use function gc_collect_cycles;
use function get_declared_classes;
use function getenv;
use function is_array;
use function is_object;
use function json_encode;
use function memory_get_peak_usage;
use function memory_get_usage;
use function str_starts_with;
use function strlen;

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
            'unions' => \Psalm\Type\Union::$census_live,
            'mutable_unions' => \Psalm\Type\MutableUnion::$census_live,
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

    /** Sizes of IssueBuffer::$issues_data: counts, strings, then what each slimming of the IssueData gives back. */
    public static function issueBreakdown(): void
    {
        $prop = new ReflectionProperty(\Psalm\IssueBuffer::class, 'issues_data');
        /** @var array<string, list<\Psalm\Internal\Analyzer\IssueData>> $data */
        $data = $prop->getValue();
        $s = ['files' => count($data), 'issues' => 0, 'severity' => [], 'types' => [], 'tainted' => 0,
            'with_taint_trace' => 0, 'taint_trace_entries' => 0, 'with_other_refs' => 0, 'other_refs_entries' => 0,
            'with_cwe' => 0];
        $fields = ['snippet', 'selected_text', 'message', 'file_name', 'file_path', 'type', 'link', 'dupe_key',
            'group_key', 'headline', 'headline_outline'];
        $len = [];
        $distinct = [];
        foreach ($data as $issues) {
            foreach ($issues as $i) {
                $s['issues']++;
                $s['severity'][$i->severity] = ($s['severity'][$i->severity] ?? 0) + 1;
                $s['types'][$i->type] = ($s['types'][$i->type] ?? 0) + 1;
                if (str_starts_with($i->type, 'Tainted')) {
                    $s['tainted']++;
                }
                if ($i->taint_trace) {
                    $s['with_taint_trace']++;
                    $s['taint_trace_entries'] += count($i->taint_trace);
                }
                if ($i->other_references) {
                    $s['with_other_refs']++;
                    $s['other_refs_entries'] += count($i->other_references);
                }
                if ($i->cwe_ids) {
                    $s['with_cwe']++;
                }
                foreach ($fields as $f) {
                    $v = $i->$f;
                    if ($v === null) {
                        continue;
                    }
                    $len[$f] ??= [0, 0];
                    $len[$f][0] += strlen($v);
                    $len[$f][1]++;
                    $distinct[$f][$v] = true;
                }
                $lines = $i->line_to - $i->line_from + 1;
                $s['issue_lines'][$lines > 5 ? '>5' : $lines] = ($s['issue_lines'][$lines > 5 ? '>5' : $lines] ?? 0) + 1;
            }
        }
        arsort($s['types']);
        $s['types'] = array_slice($s['types'], 0, 25, true);
        foreach ($len as $f => [$bytes, $n]) {
            $dbytes = 0;
            foreach ($distinct[$f] as $v => $_) {
                $dbytes += strlen((string) $v);
            }
            // [total bytes, non-null count, distinct count, distinct bytes]
            $s['strings'][$f] = [$bytes, $n, count($distinct[$f]), $dbytes];
        }
        unset($distinct, $len);
        foreach (['grouped_issues', 'held_back_issues', 'emitted', 'recorded_issues'] as $other) {
            $p = new ReflectionProperty(\Psalm\IssueBuffer::class, $other);
            $v = $p->getValue();
            $s['other_statics'][$other] = is_array($v) ? count($v) : -1;
        }

        // one IssueData object, its strings shared
        $first = null;
        foreach ($data as $issues) {
            $first = $issues[0];
            break;
        }
        if ($first !== null) {
            gc_collect_cycles();
            $before = memory_get_usage();
            $objs = [];
            for ($k = 0; $k < 10000; $k++) {
                $objs[] = self::rebuildIssue($first, []);
            }
            $s['object_bytes'] = (int) ((memory_get_usage() - $before) / 10000);
            unset($objs);
        }

        $steps = [
            'control_rebuild' => static fn($i, &$m): array => [],
            'no_traces' => static fn($i, &$m): array => ['taint_trace' => null, 'other_references' => null],
            'no_headlines' => static fn($i, &$m): array => ['headline' => null, 'headline_outline' => null],
            'intern_path_name_type_link' => static function ($i, &$m): array {
                return [
                    'file_path' => $m['p'][$i->file_path] ??= $i->file_path,
                    'file_name' => $m['n'][$i->file_name] ??= $i->file_name,
                    'type' => $m['t'][$i->type] ??= $i->type,
                    'documentation_url' => $i->link === '' ? null : ($m['l'][$i->link] ??= $i->link),
                ];
            },
            'intern_message' => static fn($i, &$m): array => ['message' => $m['m'][$i->message] ??= $i->message],
            'intern_snippet' => static fn($i, &$m): array => ['snippet' => $m['s'][$i->snippet] ??= $i->snippet],
            'no_snippet' => static fn($i, &$m): array => ['snippet' => ''],
            'no_selected_text' => static fn($i, &$m): array => ['selected_text' => ''],
            'no_message' => static fn($i, &$m): array => ['message' => ''],
        ];
        foreach ($steps as $name => $step) {
            gc_collect_cycles();
            $before = memory_get_usage();
            $memo = [];
            foreach ($data as $file => $issues) {
                foreach ($issues as $k => $i) {
                    $data[$file][$k] = self::rebuildIssue($i, $step($i, $memo));
                }
            }
            $prop->setValue(null, $data);
            unset($i, $issues);
            gc_collect_cycles();
            $s['steps_kb'][$name] = (int) (($before - memory_get_usage()) / 1024);
            unset($memo);
            gc_collect_cycles();
            $s['steps_kb'][$name . '_with_memo_freed'] = (int) (($before - memory_get_usage()) / 1024);
        }
        gc_collect_cycles();
        $before = memory_get_usage();
        $data = [];
        $prop->setValue(null, []);
        gc_collect_cycles();
        $s['steps_kb']['rest_freed'] = (int) (($before - memory_get_usage()) / 1024);
        self::$data['issue_breakdown'] = $s;
    }

    /** @param array<string, mixed> $over */
    private static function rebuildIssue(\Psalm\Internal\Analyzer\IssueData $i, array $over): \Psalm\Internal\Analyzer\IssueData
    {
        $args = [
            'severity' => $i->severity,
            'line_from' => $i->line_from,
            'line_to' => $i->line_to,
            'type' => $i->type,
            'message' => $i->message,
            'file_name' => $i->file_name,
            'file_path' => $i->file_path,
            'snippet' => $i->snippet,
            'selected_text' => $i->selected_text,
            'from' => $i->from,
            'to' => $i->to,
            'snippet_from' => $i->snippet_from,
            'snippet_to' => $i->snippet_to,
            'column_from' => $i->column_from,
            'column_to' => $i->column_to,
            'shortcode' => $i->shortcode,
            'error_level' => $i->error_level,
            'taint_trace' => $i->taint_trace,
            'other_references' => $i->other_references,
            'dupe_key' => $i->dupe_key,
            'documentation_url' => $i->link === '' ? null : $i->link,
            'is_security' => $i->is_security,
            'group_key' => $i->group_key,
            'cwe_ids' => $i->cwe_ids,
            'is_fixable' => $i->is_fixable,
        ];
        $headline = array_key_exists('headline', $over) ? $over['headline'] : $i->headline;
        $outline = array_key_exists('headline_outline', $over) ? $over['headline_outline'] : $i->headline_outline;
        unset($over['headline'], $over['headline_outline']);
        $n = new \Psalm\Internal\Analyzer\IssueData(...[...$args, ...$over]);
        $n->headline = $headline;
        $n->headline_outline = $outline;

        return $n;
    }

    public static function dump(): void
    {
        self::mark('end');
        file_put_contents((string) getenv('PSALM_MEM_CENSUS'), json_encode(self::$data, JSON_PRETTY_PRINT));
    }
}
