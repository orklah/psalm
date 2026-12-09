<?php

// usage: php timed-bench.php <psalm dir> <calls>
// ns per Collector::timed() call of a static handler, minus a direct call of the same handler

declare(strict_types=1);

require $argv[1] . '/vendor/autoload.php';

use Psalm\Internal\Perf\Collector;

final class TimedBenchHandler
{
    public static function afterExpressionAnalysis(object $event): ?bool
    {
        return null;
    }
}

$calls = (int) $argv[2];
$event = new stdClass();
$handler = TimedBenchHandler::class;

$t = hrtime(true);
for ($i = 0; $i < $calls; ++$i) {
    $handler::afterExpressionAnalysis($event);
}
$direct = hrtime(true) - $t;

$t = hrtime(true);
for ($i = 0; $i < $calls; ++$i) {
    Collector::timed([$handler, 'afterExpressionAnalysis'], $event, $handler, 'AfterExpressionAnalysis');
}
$timed = hrtime(true) - $t;

printf("%.1f\n", ($timed - $direct) / $calls);
