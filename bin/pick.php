<?php

declare(strict_types=1);

/**
 * Picks the next pair to measure and writes the first-parent history for record.php. See README.md.
 *
 * usage: php pick.php --repo <vimeo/psalm checkout> --data <dir> --out-history <file> [--base <sha> --head <sha>]
 * Prints the target as JSON: {kind, base, head, why}.
 */

require __DIR__ . '/lib.php';

/** Shares of the random draws once confirmations and new merges are done (the rest measures a step). */
const CONTROL_SHARE = 0.07;
const AA_SHARE = 0.03;
const SPAN_SHARE = 0.15;
/** Share of the spans that measure everything since START_TAG. */
const ANCHOR_SHARE = 0.2;
/** Share of the step draws taken from steps of unexplained spans, when there are some. */
const HOT_SHARE = 0.6;

function draw(): float
{
    return random_int(0, PHP_INT_MAX - 1) / PHP_INT_MAX;
}

/** @template T @param non-empty-list<T> $xs @return T */
function any(array $xs): mixed
{
    return $xs[array_rand($xs)];
}

/**
 * @param list<array<string, mixed>> $measurements
 * @param list<array{head: string, base?: string, times?: int, why?: string}> $queue queue.json, in order
 */
function pick(array $history, array $agg, array $measurements, array $queue, ?string $base, ?string $head): array
{
    if ($base !== null || $head !== null) {
        if ($base === null || $head === null) {
            throw new RuntimeException('give both --base and --head');
        }

        return ['kind' => 'manual', 'base' => $base, 'head' => $head, 'why' => 'manual run'];
    }

    $steps = $agg['steps'];
    $stepTarget = static fn(array $s, string $kind, string $why): array => ['kind' => $kind, 'base' => $s['parent'], 'head' => $s['sha'], 'why' => $why];

    $pending = array_values(array_filter($steps, static fn(array $s): bool => $s['pending'] !== []));
    if ($pending !== []) {
        $s = end($pending);

        return $stepTarget($s, 'confirm', 'confirm ' . implode(', ', $s['pending']));
    }

    $parents = array_column($history, 'parent', 'sha');
    foreach ($queue as $q) {
        $qBase = $q['base'] ?? $parents[$q['head']] ?? null;
        if ($qBase === null) {
            fwrite(STDERR, "pick: queued {$q['head']} is not on the first-parent history, give its base\n");
            continue;
        }
        $done = count(array_filter($measurements, static fn(array $m): bool => $m['base'] === $qBase && $m['head'] === $q['head']));
        if ($done < ($q['times'] ?? 2)) {
            return ['kind' => 'queued', 'base' => $qBase, 'head' => $q['head'], 'why' => $q['why'] ?? 'queued'];
        }
    }

    $cut = time() - NEW_WINDOW_HOURS * 3600;
    $unmeasured = array_values(array_filter($steps, static fn(array $s): bool => $s['relevant'] && $s['n'] === 0));
    $new = array_values(array_filter($unmeasured, static fn(array $s): bool => $s['time'] >= $cut));
    if ($new !== []) {
        return $stepTarget(end($new), 'step', 'new merge');
    }

    $measured = array_values(array_filter($steps, static fn(array $s): bool => $s['n'] > 0));
    $r = draw();
    if ($r < CONTROL_SHARE && $measured !== []) {
        return $stepTarget(any($measured), 'control', 'repeat a measured step');
    }
    if ($r < CONTROL_SHARE + AA_SHARE) {
        $sha = any($history)['sha'];

        return ['kind' => 'aa', 'base' => $sha, 'head' => $sha, 'why' => 'same commit on both sides (noise)'];
    }
    if ($r < CONTROL_SHARE + AA_SHARE + SPAN_SHARE || $unmeasured === []) {
        $count = count($history);
        if (draw() < ANCHOR_SHARE || $count < 8) {
            return ['kind' => 'span', 'base' => $history[0]['parent'], 'head' => $history[$count - 1]['sha'], 'why' => 'since ' . START_TAG];
        }
        $length = min($count, 2 ** random_int(3, 6));
        $from = random_int(0, $count - $length);

        return [
            'kind' => 'span',
            'base' => $history[$from]['parent'],
            'head' => $history[$from + $length - 1]['sha'],
            'why' => "{$length} steps",
        ];
    }

    $hot = hotSteps($agg);
    if ($hot !== [] && draw() < HOT_SHARE) {
        $sha = any($hot);
        foreach ($unmeasured as $s) {
            if ($s['sha'] === $sha) {
                return $stepTarget($s, 'step', 'inside an unexplained span');
            }
        }
    }

    return $stepTarget(any($unmeasured), 'step', 'random unmeasured step');
}

try {
    $o = options($argv, ['repo', 'data', 'queue', 'out-history', 'base', 'head']);
    $history = gitHistory($o['repo']);
    if ($history === []) {
        throw new RuntimeException('no commit after ' . START_TAG);
    }
    writeJson($o['out-history'], $history);
    $measurements = loadMeasurements($o['data']);
    $queue = isset($o['queue']) && is_file($o['queue']) ? readJson($o['queue']) : [];
    $target = pick($history, aggregate($history, $measurements), $measurements, $queue, $o['base'] ?? null, $o['head'] ?? null);
    echo json_encode($target, JSON_UNESCAPED_SLASHES), "\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'pick: ' . $e->getMessage() . "\n");
    exit(1);
}
