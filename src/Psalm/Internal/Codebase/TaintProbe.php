<?php

declare(strict_types=1);

namespace Psalm\Internal\Codebase;

use Psalm\Internal\DataFlow\Path;

/**
 * Probe: which code adds which edges to the taint graph
 *
 * @internal
 */
final class TaintProbe
{
    public static bool $on = false;
    public static string $owner = '';

    /** @var array<string, int> */
    public static array $ids = [];

    /** @var array<string, array<int, true>> owner => edge (from << 31 | to) */
    public static array $edges = [];

    /** @var array<string, array<int, true>> owner => node added */
    public static array $nodes = [];

    /** @var array<string, array<string, int>> kind => owner => ... */
    public static array $marks = [];

    /** @var array<string, array{0: float, 1: float, 2: string}> body => [start, exclusive time, base] */
    public static array $bodies = [];

    /** @var array<string, array<string, int>> requester => bodies */
    public static array $requests = [];

    /** @var list<array{string, float}> */
    private static array $stack = [];

    /** @var array<string, float> */
    public static array $time = [];

    public static function id(string $id): int
    {
        return self::$ids[$id] ??= count(self::$ids);
    }

    public static function edge(string $from, string $to): void
    {
        self::$edges[self::$owner][(self::id($from) << 31) | self::id($to)] = true;
    }

    public static function mark(string $kind, string $id): void
    {
        self::$marks[$kind . "\t" . self::$owner][$id] = 1;
    }

    public static function enter(string $owner): void
    {
        self::$stack[] = [self::$owner, (float) hrtime(true)];
        self::$owner = $owner;
    }

    public static function leave(): void
    {
        [$owner, $start] = array_pop(self::$stack);
        $elapsed = (float) hrtime(true) - $start;
        self::$time[self::$owner] = (self::$time[self::$owner] ?? 0.0) + $elapsed;
        self::$time[$owner] = (self::$time[$owner] ?? 0.0) - $elapsed;
        self::$owner = $owner;
    }

    /**
     * @param array<string, array<string, Path>> $forward_edges
     * @param array<string, int> $sources
     * @param array<string, int> $sinks
     * @param array<string, string> $unspecialized
     * @param array<string, array<string, mixed>> $extra
     */
    public static function dump(
        array $forward_edges,
        array $sources,
        array $sinks,
        array $unspecialized,
        array $extra,
    ): void {
        self::$on = false;
        $dir = (string) getenv('PROBE_OUT');
        @mkdir($dir, 0777, true);

        $f = gzopen($dir . '/edges.gz', 'wb5');
        $paths = [];
        $path_rows = [];
        foreach ($forward_edges as $from => $tos) {
            $line = (string) self::id((string) $from);
            foreach ($tos as $to => $path) {
                $o = spl_object_id($path);
                if (!isset($paths[$o])) {
                    $paths[$o] = count($paths);
                    $path_rows[] = [
                        $path->type, $path->added_taints, $path->removed_taints, $path->restored_taints, $path->length,
                    ];
                }
                $line .= ' ' . self::id((string) $to) . ':' . $paths[$o];
            }
            gzwrite($f, $line . "\n");
        }
        gzclose($f);
        self::json($dir . '/paths.gz', $path_rows);

        foreach (['sources' => $sources, 'sinks' => $sinks] as $name => $rows) {
            $f = gzopen($dir . '/' . $name . '.gz', 'wb5');
            foreach ($rows as $id => $taints) {
                gzwrite($f, self::id((string) $id) . ' ' . $taints . "\n");
            }
            gzclose($f);
        }

        $f = gzopen($dir . '/unspecialized.gz', 'wb5');
        foreach ($unspecialized as $id => $u) {
            gzwrite($f, self::id((string) $id) . ' ' . self::id($u) . "\n");
        }
        gzclose($f);

        $f = gzopen($dir . '/owners.gz', 'wb5');
        foreach (self::$edges as $owner => $edges) {
            $prev = -1;
            $line = '';
            foreach ($edges as $e => $_) {
                $from = $e >> 31;
                $line .= $from === $prev ? ' ' . ($e & 0x7FFFFFFF) : ' >' . $from . ' ' . ($e & 0x7FFFFFFF);
                $prev = $from;
            }
            gzwrite($f, $owner . "\t" . $line . "\n");
        }
        gzclose($f);

        self::json($dir . '/marks.gz', self::$marks);
        self::json($dir . '/requests.gz', self::$requests);
        self::json($dir . '/bodies.gz', self::$bodies);
        self::json($dir . '/time.gz', self::$time);
        self::json($dir . '/extra.gz', $extra);

        $f = gzopen($dir . '/ids.gz', 'wb5');
        foreach (self::$ids as $id => $_) {
            gzwrite($f, str_replace("\n", '\n', (string) $id) . "\n");
        }
        gzclose($f);
    }

    private static function json(string $file, array $data): void
    {
        file_put_contents(
            $file,
            gzencode((string) json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES), 5),
        );
    }
}
