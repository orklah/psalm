<?php

declare(strict_types=1);

namespace Psalm\Internal\Analyzer;

use function in_array;

/**
 * Experiment: where the analysis stops. The workflow replaces the list.
 *
 * @internal
 */
final class StopVariants
{
    private const ON = [/*VARIANTS*/];

    public static bool $function_stops = false;

    public static function has(string $variant): bool
    {
        return in_array($variant, self::ON, true);
    }
}
