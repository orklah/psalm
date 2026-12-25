<?php

declare(strict_types=1);

namespace Psalm\Internal;

/** Diagnostic only: what each part of the results of a worker weighs, serialized and in memory. */
final class MemCensus
{
    /** @var array<string, mixed> */
    private static array $d = [];

    public static function mode(): string
    {
        return (string) getenv('PSALM_CENSUS');
    }

    public static function mark(string $name): void
    {
        if (self::mode() === '') {
            return;
        }
        self::$d['marks'][$name] = [memory_get_usage() >> 20, memory_get_peak_usage() >> 20];
        self::write();
    }

    private static function write(): void
    {
        file_put_contents(getenv('PSALM_CENSUS_DIR') . '/' . self::mode() . '-' . getmypid() . '.json', json_encode(self::$d, JSON_PRETTY_PRINT));
    }

    private static function items(array $a): int
    {
        $n = 0;
        foreach ($a as $v) {
            $n += is_array($v) ? count($v) : 1;
        }
        return $n;
    }

    /** @return array<string, array{object, \ReflectionProperty}> */
    private static function props(object $o, string $prefix): array
    {
        $r = [];
        foreach ((new \ReflectionObject($o))->getProperties() as $p) {
            if ($p->isStatic() || $p->isReadOnly() || !$p->isInitialized($o)) {
                continue;
            }
            $v = $p->getValue($o);
            if (is_array($v) && $v !== []) {
                $r[$prefix . $p->getName()] = [$o, $p];
            } elseif ($v instanceof \Psalm\Internal\DataFlow\NodeTable) {
                $r += self::props($v, $prefix . $p->getName() . '.');
            }
        }
        return $r;
    }

    private static function size(mixed $v): int
    {
        return strlen((string) igbinary_serialize($v));
    }

    /** Sizes of the parts of the result, and the cost of serializing it whole */
    public static function sizes(array $data): void
    {
        self::mark('collect');
        foreach ($data as $k => $v) {
            $before = memory_get_usage();
            if (is_object($v)) {
                foreach (self::props($v, $k . '.') as $n => [$o, $p]) {
                    $a = $p->getValue($o);
                    self::$d['sent'][$n] = ['bytes' => self::size($a), 'keys' => count($a), 'items' => self::items($a)];
                    unset($a);
                    self::write();
                }
            } elseif ($v !== [] && $v !== null) {
                self::$d['sent'][$k] = ['bytes' => self::size($v), 'keys' => is_array($v) ? count($v) : 1, 'items' => is_array($v) ? self::items($v) : 1];
                self::write();
            }
        }
        $before = memory_get_usage();
        memory_reset_peak_usage();
        $t = microtime(true);
        $s = igbinary_serialize($data);
        self::$d['whole'] = ['bytes' => strlen((string) $s), 'extra_peak' => memory_get_peak_usage() - $before, 'seconds' => microtime(true) - $t];
        self::write();
    }

    private static function freeProp(string $section, string $n, ?object $o, \ReflectionProperty $p): void
    {
        $v = $p->getValue($o);
        $c = count($v);
        unset($v);
        $b = memory_get_usage();
        $p->setValue($o, []);
        $f = $b - memory_get_usage();
        if ($f > 1 << 20) {
            self::$d[$section][$n] = ['mb' => round($f / 1048576, 1), 'keys' => $c];
        }
    }

    public static function free(\Psalm\Codebase $c): void
    {
        self::mark('before_free');
        $objects = ['taint_data' => $c->taint_flow_graph, 'code_use_data' => $c->code_use_graph, 'references' => $c->file_reference_provider,
            'analyzer' => $c->analyzer, 'codebase' => $c, 'statements' => $c->statements_provider, 'files' => $c->file_provider,
            'classlikes' => $c->classlikes, 'methods' => $c->methods, 'functions' => $c->functions, 'properties' => $c->properties,
            'scanner' => $c->scanner, 'populator' => $c->populator, 'config' => $c->config];
        foreach ($objects as $name => $o) {
            if ($o === null) {
                continue;
            }
            foreach (self::props($o, $name . '.') as $n => [$obj, $p]) {
                try {
                    self::freeProp('freed', $n, $obj, $p);
                } catch (\Throwable $e) {
                    self::$d['errors'][] = $n . ': ' . $e->getMessage();
                }
            }
            self::write();
        }
        foreach (get_declared_classes() as $class) {
            if (!str_starts_with($class, 'Psalm\\') || $class === self::class) {
                continue;
            }
            foreach ((new \ReflectionClass($class))->getProperties(\ReflectionProperty::IS_STATIC) as $p) {
                if ($p->isReadOnly() || !$p->isInitialized() || $p->getDeclaringClass()->getName() !== $class) {
                    continue;
                }
                $v = $p->getValue();
                if (!is_array($v) || $v === []) {
                    continue;
                }
                unset($v);
                try {
                    self::freeProp('statics', $class . '::$' . $p->getName(), null, $p);
                } catch (\Throwable $e) {
                    self::$d['errors'][] = $class . '::' . $p->getName() . ': ' . $e->getMessage();
                }
            }
        }
        self::mark('after_free');
    }
}
