<?php
// Time, memory and peak of each part instrument.php marks, and a hash of the graph, written to $UNUSED_CODE_LOG.
// With $EXCIMER_OUT, the CPU profile of the marked parts only.
$GLOBALS['__uc'] = ['time' => 0, 'mem' => 0];

function unused_code_mark(string $name, object $graph): void
{
    $now = hrtime(true);
    $memory = memory_get_usage();
    if ($name !== 'start') {
        $line = sprintf(
            "%-32s %9.1f ms  %+8.1f MB  peak +%.1f MB",
            $name,
            ($now - $GLOBALS['__uc']['time']) / 1e6,
            ($memory - $GLOBALS['__uc']['mem']) / 1048576,
            (memory_get_peak_usage() - $GLOBALS['__uc']['mem']) / 1048576,
        );
        file_put_contents(getenv('UNUSED_CODE_LOG'), $line . "\n", FILE_APPEND);
    } elseif (getenv('EXCIMER_OUT') !== false) {
        $p = $GLOBALS['__excimer'] = new ExcimerProfiler();
        $p->setPeriod(0.0005);
        $p->setEventType(EXCIMER_CPU);
        $p->start();
    }
    if ($name === 'checks' && isset($GLOBALS['__excimer'])) {
        $GLOBALS['__excimer']->stop();
        file_put_contents(getenv('EXCIMER_OUT'), $GLOBALS['__excimer']->getLog()->formatCollapsed());
    }
    if (($name === 'rebuildStructuralEdges' || $name === 'start') && getenv('GRAPH_HASH') !== false) {
        $edges = (static fn(object $g): array => $g->forward_edges)->bindTo(null, $graph::class)($graph);
        $back = (static fn(object $g): array => $g->backward_edges)->bindTo(null, $graph::class)($graph);
        $count = 0;
        $types = [];
        $sum = $back_sum = 0;
        foreach ($edges as $source => $targets) {
            foreach ($targets as $target => $type) {
                $count++;
                $types[$type] = ($types[$type] ?? 0) + 1;
                $sum ^= crc32("$source>$target>$type") << 16 ^ crc32("$type<$target<$source");
            }
        }
        foreach ($back as $target => $sources) {
            foreach ($sources as $source => $type) {
                $back_sum ^= crc32("$source>$target>$type") << 16 ^ crc32("$type<$target<$source");
            }
        }
        ksort($types);
        $line = "graph after $name: $count edges " . json_encode($types) . ' ' . dechex($sum) . ' ' . dechex($back_sum);
        file_put_contents(getenv('UNUSED_CODE_LOG'), $line . "\n", FILE_APPEND);
        if (($dump = getenv("GRAPH_DUMP")) !== false) {
            $lines = [];
            foreach ($edges as $source => $targets) {
                foreach ($targets as $target => $type) {
                    $lines[] = "$source > $target > $type";
                }
            }
            sort($lines);
            file_put_contents("$dump-$name.txt", implode("\n", $lines) . "\n");
        }
        unset($edges, $back);
    }
    if ($name === 'resolve' && ($dump = getenv('GRAPH_DUMP')) !== false) {
        foreach (['used', 'possibly_used'] as $property) {
            $nodes = array_keys((static fn(object $g): array => $g->{$property})->bindTo(null, $graph::class)($graph));
            sort($nodes);
            file_put_contents("$dump-$property.txt", implode("\n", $nodes) . "\n");
        }
    }
    memory_reset_peak_usage();
    $GLOBALS['__uc'] = ['time' => hrtime(true), 'mem' => memory_get_usage()];
}
