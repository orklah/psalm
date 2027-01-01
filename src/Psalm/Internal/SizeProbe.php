<?php

declare(strict_types=1);

namespace Psalm\Internal;

/** Probe, not to be merged: time of some functions by the size of what they are given */
final class SizeProbe
{
    /** @var array<string, int> */
    private static array $open = [];
    /** @var array<string, array{int, int}> */
    private static array $total = [];
    /** @var list<array{int, string, int}> start, function, time of the functions inside */
    private static array $functions = [];
    /** @var array<string, int> */
    private static array $by_function = [];
    private static int $start = 0;

    public static function enter(string $what): int
    {
        self::$open[$what] ??= 0;

        if (self::$open[$what]++ > 0) {
            return 0;
        }

        return hrtime(true);
    }

    public static function leave(string $what, int $start, string|int $size): void
    {
        self::$open[$what]--;
        if ($start === 0) {
            return;
        }
        $t = hrtime(true) - $start;
        if (is_int($size)) {
            $b = 1;
            while ($b < $size) {
                $b *= 2;
            }
            $size = sprintf('<=%05d', $b);
        }
        $key = "$what\t$size";
        self::$total[$key] ??= [0, 0];
        self::$total[$key][0] += $t;
        self::$total[$key][1]++;
    }

    public static function enterFunction(string $name): void
    {
        self::$functions[] = [hrtime(true), $name, 0];
    }

    public static function leaveFunction(): void
    {
        [$start, $name, $inside] = array_pop(self::$functions);
        $t = hrtime(true) - $start;
        self::$by_function[$name] = (self::$by_function[$name] ?? 0) + $t - $inside;
        if (self::$functions !== []) {
            self::$functions[count(self::$functions) - 1][2] += $t;
        }
    }

    public static function start(): void
    {
        self::$start = hrtime(true);
        register_shutdown_function(static function (): void {
            fprintf(STDERR, "STAT run %.1f\n", (hrtime(true) - self::$start) / 1e9);
            uasort(self::$total, static fn(array $a, array $b): int => $b[0] <=> $a[0]);
            foreach (array_slice(self::$total, 0, 300, true) as $key => [$t, $n]) {
                fprintf(STDERR, "STATS\t%.3f\t%d\t%s\n", $t / 1e9, $n, $key);
            }
            arsort(self::$by_function);
            $n = 0;
            $sum = 0;
            foreach (self::$by_function as $name => $t) {
                $n++;
                $sum += $t;
                if ($n <= 40) {
                    fprintf(STDERR, "STATFN\t%.3f\t%s\n", $t / 1e9, $name);
                }
                if (in_array($n, [1, 10, 50, 100, 200, 500, 1000, 2000, 5000, 10000, 20000], true)) {
                    fprintf(STDERR, "STATFC\t%d\t%.1f\n", $n, $sum / 1e9);
                }
            }
            fprintf(STDERR, "STATFC\t%d\t%.1f\n", $n, $sum / 1e9);
        });
    }
}
