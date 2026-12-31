<?php

declare(strict_types=1);

namespace Psalm\Internal;

use function array_diff_key;
use function file_put_contents;
use function getenv;
use function getrusage;
use function json_encode;
use function register_shutdown_function;

use const JSON_PRETTY_PRINT;
use const JSON_INVALID_UTF8_SUBSTITUTE;
use const JSON_UNESCAPED_SLASHES;

/** @internal */
final class InitProbe
{
    public static int $depth = 0;
    private static float $start = 0.0;
    /** @var array<string, string> issue key => class of the pass */
    private static array $in = [];
    /** @var array<string, true> */
    private static array $out = [];
    /** @var list<array<string, mixed>> */
    public static array $passes = [];
    private static bool $registered = false;
    private static string $class = '';

    public static function now(): float
    {
        $u = getrusage();

        return $u['ru_utime.tv_sec'] + $u['ru_utime.tv_usec'] / 1e6;
    }

    private static function register(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;
        register_shutdown_function(static function (): void {
            $only = array_diff_key(self::$in, self::$out);
            $sum = 0.0;
            foreach (self::$passes as $pass) {
                $sum += $pass['s'];
            }
            file_put_contents((string) getenv('PSALM_INIT_PROBE'), json_encode([
                'total' => self::now(),
                'pass_total' => $sum,
                'only_in_pass' => $only,
                'passes' => self::$passes,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        });
    }

    public static function enter(string $class): void
    {
        self::register();
        if (self::$depth++ === 0) {
            self::$start = self::now();
            self::$class = $class;
        }
    }

    /** @param array<string, mixed> $info */
    public static function leave(array $info): void
    {
        if (--self::$depth === 0) {
            self::$passes[] = $info + ['class' => self::$class, 's' => self::now() - self::$start];
        }
    }

    public static function issue(string $key): void
    {
        if (self::$depth > 0) {
            self::$in[$key] ??= self::$class;
        } else {
            self::$out[$key] = true;
        }
    }
}
