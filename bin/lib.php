<?php

declare(strict_types=1);

/** Shared by pick.php and record.php. See README.md. PHP 8.3 (system PHP of ubuntu-latest). */

const START_TAG = '7.0.0-beta1';
/** A step is suspect on one measurement, confirmed when the same reason shows on at least 2 and most of them. */
const MB_PROJECT_ALERT_PCT = 2.0;
const MB_INDEX_ALERT_PCT = 1.0;
const WALL_INDEX_ALERT_PCT = 5.0;
const MAX_MEASUREMENTS = 4;
/** A span whose memory index differs from the sum of its measured steps by more than this gets bisected. */
const SPAN_UNEXPLAINED_MB_PCT = 1.0;
const SPAN_UNEXPLAINED_WALL_PCT = 5.0;
/** Unmeasured steps committed this recently are measured first, newest first. */
const NEW_WINDOW_HOURS = 6;
/** Paths that cannot change how fast Psalm runs (the harness comes from master anyway). */
const IRRELEVANT_PATH = '#^(docs/|tests/|\.github/|\.agents/|skills/|bin/perf/)|\.md$#';

/** @return array<mixed> */
function readJson(string $path): array
{
    $raw = @file_get_contents($path);
    if ($raw === false) {
        throw new RuntimeException("cannot read {$path}");
    }
    $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($data)) {
        throw new RuntimeException("{$path} is not a JSON object or array");
    }

    return $data;
}

function writeJson(string $path, mixed $data): void
{
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION);
    if ($json === false || file_put_contents($path, $json . "\n") === false) {
        throw new RuntimeException("cannot write {$path}");
    }
}

/** @return array<string, string> */
function options(array $argv, array $names): array
{
    $out = [];
    for ($i = 1, $n = count($argv); $i < $n; $i++) {
        if (preg_match('/^--([a-z-]+)$/', $argv[$i], $m) !== 1 || !in_array($m[1], $names, true) || !isset($argv[$i + 1])) {
            throw new RuntimeException("bad argument {$argv[$i]}");
        }
        $out[$m[1]] = $argv[++$i];
    }

    return $out;
}

/** Must match PERF_PHP_VERSION in perf-history.yml; measurements on another PHP are ignored. */
const MEASURED_PHP = '8.5';

/** @return list<array<string, mixed>> oldest first */
function loadMeasurements(string $dir): array
{
    $files = glob("{$dir}/*.json") ?: [];
    $all = array_values(array_filter(
        array_map(readJson(...), $files),
        static fn(array $m): bool => ($m['php'] ?? null) === MEASURED_PHP,
    ));
    usort($all, static fn(array $a, array $b): int => [$a['measured_at'], $a['run_id']] <=> [$b['measured_at'], $b['run_id']]);

    return $all;
}

function lnOf(float $pct): float
{
    return log(1 + $pct / 100);
}

function pctOf(float $ln): float
{
    return (exp($ln) - 1) * 100;
}

function mean(array $xs): ?float
{
    return $xs === [] ? null : array_sum($xs) / count($xs);
}

/**
 * Log ratios head/base of the projects that ran on both sides, with the corpus ref they ran on.
 *
 * @return array<string, array{ref: string, mb: float, wall: float}>
 */
function projectEffects(array $m): array
{
    $out = [];
    foreach ($m['projects'] ?? [] as $name => $p) {
        $b = $p['base'];
        $h = $p['head'];
        if ($b['status'] === 'ok' && $h['status'] === 'ok' && $b['psalm_mb'] > 0 && $b['wall'] > 0
            && $h['psalm_mb'] > 0 && $h['wall'] > 0) {
            $out[$name] = [
                'ref' => (string) $p['ref'],
                'mb' => log($h['psalm_mb'] / $b['psalm_mb']),
                'wall' => log($h['wall'] / $b['wall']),
            ];
        }
    }

    return $out;
}

/**
 * Why one measurement looks like a regression: `crash:<project>`, `mb:<project>`, `mb:index`, `wall:index`.
 *
 * @return list<string>
 */
function measurementReasons(array $m): array
{
    $reasons = [];
    foreach ($m['projects'] ?? [] as $name => $p) {
        if ($p['base']['status'] === 'ok' && $p['head']['status'] !== 'ok' && in_array($p['head']['status'], ['crash', 'timeout'], true)) {
            $reasons[] = "crash:{$name}";
        }
    }
    $effects = projectEffects($m);
    foreach ($effects as $name => $e) {
        if (pctOf($e['mb']) > MB_PROJECT_ALERT_PCT) {
            $reasons[] = "mb:{$name}";
        }
    }
    if ($effects !== []) {
        if (pctOf(mean(array_column($effects, 'mb'))) > MB_INDEX_ALERT_PCT) {
            $reasons[] = 'mb:index';
        }
        if (pctOf(mean(array_column($effects, 'wall'))) > WALL_INDEX_ALERT_PCT) {
            $reasons[] = 'wall:index';
        }
    }

    return $reasons;
}

/**
 * First-parent history of vimeo/psalm master since START_TAG, oldest first. A merged PR's subject is its title.
 *
 * @return list<array{sha: string, parent: string, time: int, subject: string, pr: ?int, relevant: bool}>
 */
function gitHistory(string $repo): array
{
    $cmd = sprintf(
        'git -C %s log --first-parent --diff-merges=first-parent --name-only --format=%%x1e%%H%%x1f%%P%%x1f%%ct%%x1f%%s %s..HEAD',
        escapeshellarg($repo),
        escapeshellarg(START_TAG),
    );
    exec($cmd, $lines, $rc);
    if ($rc !== 0) {
        throw new RuntimeException("git log failed ({$rc})");
    }

    $history = [];
    $current = null;
    foreach ($lines as $line) {
        if (str_starts_with($line, "\x1e")) {
            if ($current !== null) {
                $history[] = $current;
            }
            [$sha, $parents, $time, $subject] = explode("\x1f", substr($line, 1), 4);
            $current = [
                'sha' => $sha,
                'parent' => explode(' ', $parents)[0],
                'time' => (int) $time,
                'subject' => $subject,
                'pr' => preg_match('/^Merge pull request #(\d+)/', $subject, $m) === 1 ? (int) $m[1] : null,
                'relevant' => false,
            ];
        } elseif ($current !== null && trim($line) !== '' && preg_match(IRRELEVANT_PATH, trim($line)) !== 1) {
            $current['relevant'] = true;
        }
    }
    if ($current !== null) {
        $history[] = $current;
    }

    $titles = [];
    $cmd = sprintf('git -C %s log --first-parent --format=%%H%%x1f%%b%%x1e %s..HEAD', escapeshellarg($repo), escapeshellarg(START_TAG));
    foreach (explode("\x1e", (string) shell_exec($cmd)) as $entry) {
        $parts = explode("\x1f", trim($entry), 2);
        if (count($parts) === 2 && preg_match('/^\s*(\S.*)$/m', $parts[1], $m) === 1) {
            $titles[$parts[0]] = trim($m[1]);
        }
    }
    foreach ($history as &$h) {
        if ($h['pr'] !== null && isset($titles[$h['sha']])) {
            $h['subject'] = $titles[$h['sha']];
        }
    }
    unset($h);

    return array_reverse($history);
}

/**
 * Everything pick.php and record.php need from the history and the measurements.
 *
 * Effects are mean log ratios per project, only from measurements on the corpus ref the project has in the latest
 * measurement (a bumped project starts over). A step's index is the mean of its project effects.
 *
 * @param list<array<string, mixed>> $history
 * @param list<array<string, mixed>> $measurements
 * @return array<string, mixed>
 */
function aggregate(array $history, array $measurements): array
{
    $refs = [];
    foreach ($measurements as $m) {
        foreach ($m['projects'] ?? [] as $name => $p) {
            $refs[$name] = (string) $p['ref'];
        }
    }

    $position = [];
    foreach ($history as $i => $h) {
        $position[$h['sha']] = $i;
    }

    $byStep = [];
    $spans = [];
    $aa = [];
    foreach ($measurements as $m) {
        $head = $m['head'];
        if ($m['base'] === $head) {
            $aa[] = $m;
        } elseif (isset($position[$head]) && $history[$position[$head]]['parent'] === $m['base']) {
            $byStep[$head][] = $m;
        } elseif (isset($position[$head]) && ($m['base'] === $history[0]['parent'] || isset($position[$m['base']]))) {
            $spans[] = $m;
        }
    }

    $effectOf = static function (array $list) use ($refs): array {
        $per = [];
        foreach ($list as $m) {
            foreach (projectEffects($m) as $name => $e) {
                if ($e['ref'] === ($refs[$name] ?? null)) {
                    $per[$name]['mb'][] = $e['mb'];
                    $per[$name]['wall'][] = $e['wall'];
                }
            }
        }
        $projects = array_map(static fn(array $p): array => ['mb' => mean($p['mb']), 'wall' => mean($p['wall'])], $per);
        ksort($projects);

        return [
            'projects' => $projects,
            'mb' => mean(array_column($projects, 'mb')),
            'wall' => mean(array_column($projects, 'wall')),
        ];
    };

    $steps = [];
    foreach ($history as $i => $h) {
        $list = $byStep[$h['sha']] ?? [];
        $n = count($list);
        $counts = [];
        foreach ($list as $m) {
            foreach (array_unique(measurementReasons($m)) as $r) {
                $counts[$r] = ($counts[$r] ?? 0) + 1;
            }
        }
        $confirmed = $pending = [];
        foreach ($counts as $r => $c) {
            if ($c >= 2 && $c * 2 > $n) {
                $confirmed[] = $r;
            } elseif ($n < MAX_MEASUREMENTS) {
                $pending[] = $r;
            }
        }
        $steps[] = $h + [
            'index' => $i,
            'n' => $n,
            'runs' => array_map(static fn(array $m): array => [
                'run_id' => $m['run_id'],
                'run_url' => $m['run_url'],
                'kind' => $m['kind'],
                'failed' => $m['failed'] ?? false,
                'reasons' => measurementReasons($m),
            ], $list),
            'confirmed' => $confirmed,
            'pending' => $confirmed === [] ? $pending : [],
        ] + ($n > 0 ? ['effect' => $effectOf($list)] : []);
    }

    $spanRows = [];
    foreach ($spans as $m) {
        $from = $m['base'] === $history[0]['parent'] ? 0 : $position[$m['base']] + 1;
        $to = $position[$m['head']];
        $effect = $effectOf([$m]);
        $sumMb = $sumWall = 0.0;
        $unmeasured = [];
        for ($i = $from; $i <= $to; $i++) {
            $s = $steps[$i];
            if (isset($s['effect']['mb'])) {
                $sumMb += $s['effect']['mb'];
                $sumWall += $s['effect']['wall'];
            } elseif ($s['relevant'] && $s['n'] === 0) {
                $unmeasured[] = $s['sha'];
            }
        }
        $spanRows[] = [
            'base' => $m['base'],
            'head' => $m['head'],
            'from' => $from,
            'to' => $to,
            'run_id' => $m['run_id'],
            'run_url' => $m['run_url'],
            'measured_at' => $m['measured_at'],
            'mb' => $effect['mb'],
            'wall' => $effect['wall'],
            'steps_mb' => $sumMb,
            'steps_wall' => $sumWall,
            'unmeasured' => $unmeasured,
        ];
    }

    $noise = ['n' => 0, 'mb_sd' => null, 'wall_sd' => null];
    $aaMb = $aaWall = [];
    foreach ($aa as $m) {
        $e = $effectOf([$m]);
        if ($e['mb'] !== null) {
            $aaMb[] = pctOf($e['mb']);
            $aaWall[] = pctOf($e['wall']);
        }
    }
    $sd = static fn(array $xs): ?float => count($xs) < 2 ? null
        : sqrt(array_sum(array_map(static fn(float $x): float => ($x - mean($xs)) ** 2, $xs)) / (count($xs) - 1));
    $noise = ['n' => count($aaMb), 'mb_sd' => $sd($aaMb), 'wall_sd' => $sd($aaWall)];

    return ['refs' => $refs, 'steps' => $steps, 'spans' => $spanRows, 'noise' => $noise, 'measurements' => count($measurements)];
}

/**
 * Unmeasured relevant steps inside spans that their measured steps do not explain.
 *
 * @return list<string>
 */
function hotSteps(array $agg): array
{
    $hot = [];
    foreach ($agg['spans'] as $s) {
        if ($s['mb'] === null) {
            continue;
        }
        $mbGap = abs(pctOf($s['mb'] - $s['steps_mb']));
        $wallGap = abs(pctOf($s['wall'] - $s['steps_wall']));
        if ($mbGap > SPAN_UNEXPLAINED_MB_PCT || $wallGap > SPAN_UNEXPLAINED_WALL_PCT) {
            array_push($hot, ...$s['unmeasured']);
        }
    }

    return array_values(array_unique($hot));
}
