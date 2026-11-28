<?php

declare(strict_types=1);

/**
 * Stores one measurement in data/, regenerates timeline.json and the generated part of README.md, and lists the
 * confirmed regressions that have no issue yet. See README.md.
 *
 * usage: php record.php --target <target.json> --meta <meta.json> --history <history.json> [--summary <summary.json>]
 *            --run-id <id> --run-url <url> --root <branch checkout> --out-alerts <alerts.json>
 * Without --summary (the report job failed), the measurement is stored as failed.
 */

require __DIR__ . '/lib.php';

const REPO_URL = 'https://github.com/vimeo/psalm';
const README_START = '<!-- generated:start -->';
const README_END = '<!-- generated:end -->';
const TOP_STEPS = 15;
const LAST_MEASUREMENTS = 20;

/** @return array<string, mixed> */
function measurement(array $target, array $meta, ?array $summary, string $runId, string $runUrl): array
{
    $m = [
        'schema' => 1,
        'kind' => $target['kind'],
        'why' => $target['why'],
        'base' => $meta['base_sha'],
        'head' => $meta['head_sha'],
        'run_id' => $runId,
        'run_url' => $runUrl,
        'measured_at' => gmdate('Y-m-d\TH:i:s\Z'),
        'harness' => $meta['harness_sha'],
        'corpus' => $meta['corpus_hash'],
        'php' => $meta['php'] ?? null,
        'deps_changed' => $meta['deps_changed'] === '1',
    ];
    if ($summary === null) {
        return $m + ['failed' => true, 'projects' => []];
    }

    $side = static fn(array $r): array => array_intersect_key($r, array_flip(['status', 'reason', 'psalm_mb', 'wall', 'cpu']));
    $projects = [];
    foreach ($summary['projects'] as $name => $p) {
        $issues = $p['issues'] ?? null;
        $projects[$name] = [
            'ref' => $p['source']['ref'] ?? '',
            'verdict' => $p['verdict'],
            'notes' => $p['notes'],
            'mb_delta' => $p['mb_delta'],
            'wall_delta' => $p['wall_delta'],
            'base' => $side($p['base']),
            'head' => $side($p['head']),
            'issues' => $issues === null ? null : [
                'base' => $issues['base'],
                'head' => $issues['head'],
                'added' => $issues['added'],
                'removed' => $issues['removed'],
                'types' => $issues['types'],
            ],
        ];
    }

    return $m + ['verdict' => $summary['verdict'], 'total_wall_delta' => $summary['total_wall_delta'], 'projects' => $projects];
}

function fmt(?float $ln): string
{
    return $ln === null ? '—' : sprintf('%+.1f %%', pctOf($ln));
}

function short(string $sha): string
{
    return substr($sha, 0, 10);
}

function commitLink(string $sha): string
{
    return '[`' . short($sha) . '`](' . REPO_URL . '/commit/' . $sha . ')';
}

function stepLabel(array $s): string
{
    return $s['pr'] !== null ? '[#' . $s['pr'] . '](' . REPO_URL . '/pull/' . $s['pr'] . ')' : commitLink($s['sha']);
}

function cell(string $text): string
{
    return str_replace(['|', "\n"], ['\|', ' '], $text);
}

function runLinks(array $s): string
{
    return implode(' ', array_map(
        static fn(int $i, array $r): string => '[' . ($i + 1) . '](' . $r['run_url'] . ')' . ($r['failed'] ? '⚠️' : ''),
        array_keys($s['runs']),
        $s['runs'],
    ));
}

/** Project with the largest memory effect, as "name +x %". */
function worstProject(array $s): string
{
    $projects = $s['effect']['projects'] ?? [];
    if ($projects === []) {
        return '—';
    }
    uasort($projects, static fn(array $a, array $b): int => $b['mb'] <=> $a['mb']);

    return array_key_first($projects) . ' ' . fmt(reset($projects)['mb']);
}

/** @param list<array<string, mixed>> $steps */
function stepTable(array $steps, bool $reasons): string
{
    $rows = ["| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |" . ($reasons ? ' Raisons |' : ''),
        '|---|---|---|---|---|---|---|' . ($reasons ? '---|' : '')];
    foreach ($steps as $s) {
        $rows[] = sprintf(
            '| %s | %s | %s | %s | %s | %s | %s |%s',
            stepLabel($s),
            gmdate('Y-m-d', $s['time']),
            cell(mb_strimwidth($s['subject'], 0, 70, '…')),
            fmt($s['effect']['mb'] ?? null),
            fmt($s['effect']['wall'] ?? null),
            worstProject($s),
            runLinks($s),
            $reasons ? ' ' . implode(', ', $s['confirmed'] ?: $s['pending']) . ' |' : '',
        );
    }

    return implode("\n", $rows);
}

/** Cumulative index at the end of each day, measured steps only. */
function dailyCumulative(array $steps, string $metric): array
{
    $days = [];
    $sum = 0.0;
    foreach ($steps as $s) {
        $sum += $s['effect'][$metric] ?? 0.0;
        $days[gmdate('m-d', $s['time'])] = round(pctOf($sum), 2);
    }

    return $days;
}

function chart(string $title, array $days): string
{
    if (count($days) < 2) {
        return '';
    }
    $labels = implode(', ', array_map(static fn(string $d): string => '"' . $d . '"', array_keys($days)));

    return "```mermaid\nxychart-beta\n    title \"{$title}\"\n    x-axis [{$labels}]\n    y-axis \"%\"\n    line ["
        . implode(', ', $days) . "]\n```";
}

function renderReadme(array $agg, array $history, array $measurements): string
{
    $steps = $agg['steps'];
    $relevant = array_filter($steps, static fn(array $s): bool => $s['relevant']);
    $measured = array_values(array_filter($steps, static fn(array $s): bool => isset($s['effect']['mb'])));
    $confirmed = array_values(array_filter($steps, static fn(array $s): bool => $s['confirmed'] !== []));
    $pending = array_values(array_filter($steps, static fn(array $s): bool => $s['pending'] !== []));
    $measuredRelevant = count(array_filter($relevant, static fn(array $s): bool => $s['n'] > 0));
    $noise = $agg['noise'];

    $out = [];
    $out[] = sprintf(
        '_Mis à jour le %s UTC — %d mesures, %d/%d étapes pertinentes mesurées (%d étapes depuis `%s`, jusqu’à %s)._',
        gmdate('Y-m-d H:i'),
        $agg['measurements'],
        $measuredRelevant,
        count($relevant),
        count($steps),
        START_TAG,
        commitLink(end($history)['sha']),
    );
    $out[] = $noise['n'] >= 2
        ? sprintf('Bruit mesuré (A/A, %d mesures) : écart-type %.2f %% en mémoire, %.2f %% en temps.', $noise['n'], $noise['mb_sd'], $noise['wall_sd'])
        : 'Bruit : pas encore assez de mesures A/A.';

    $out[] = '## Régressions confirmées';
    $out[] = $confirmed === [] ? 'Aucune.' : stepTable(array_reverse($confirmed), true);

    $out[] = '## À confirmer';
    $out[] = $pending === [] ? 'Rien en attente.' : stepTable(array_reverse($pending), true);

    $out[] = '## Courbes cumulées (étapes mesurées seulement)';
    $out[] = 'Somme des effets des étapes mesurées, moyenne sur les projets (chaque projet pèse autant), en fin de journée.';
    $out[] = chart('Mémoire cumulée depuis ' . START_TAG . ' (%)', dailyCumulative($steps, 'mb'));
    $out[] = chart('Temps cumulé depuis ' . START_TAG . ' (%)', dailyCumulative($steps, 'wall'));

    $perProject = [];
    foreach ($measured as $s) {
        foreach ($s['effect']['projects'] as $name => $e) {
            $perProject[$name]['mb'] = ($perProject[$name]['mb'] ?? 0.0) + $e['mb'];
            $perProject[$name]['wall'] = ($perProject[$name]['wall'] ?? 0.0) + $e['wall'];
            $perProject[$name]['n'] = ($perProject[$name]['n'] ?? 0) + 1;
        }
    }
    ksort($perProject);
    $rows = ['| Projet | Ref | Mémoire cumulée | Temps cumulé | Étapes |', '|---|---|---|---|---|'];
    foreach ($perProject as $name => $p) {
        $rows[] = sprintf('| %s | `%s` | %s | %s | %d |', $name, substr($agg['refs'][$name] ?? '', 0, 10), fmt($p['mb']), fmt($p['wall']), $p['n']);
    }
    $out[] = implode("\n", $rows);

    $out[] = '## Spans';
    $out[] = 'Mesure directe d’un intervalle, comparée à la somme des étapes mesurées dedans. Un écart au-delà de '
        . sprintf('%.0f %% (mémoire) ou %.0f %% (temps)', SPAN_UNEXPLAINED_MB_PCT, SPAN_UNEXPLAINED_WALL_PCT)
        . ' fait mesurer en priorité ses étapes non mesurées.';
    $spans = array_slice(array_reverse($agg['spans']), 0, 20);
    if ($spans === []) {
        $out[] = 'Aucun span mesuré.';
    } else {
        $rows = ['| Base → head | Étapes | Mémoire (span / étapes) | Temps (span / étapes) | Non mesurées | Run |', '|---|---|---|---|---|---|'];
        foreach ($spans as $s) {
            $rows[] = sprintf(
                '| %s → %s | %d | %s / %s | %s / %s | %d | [run](%s) |',
                commitLink($s['base']),
                commitLink($s['head']),
                $s['to'] - $s['from'] + 1,
                fmt($s['mb']),
                fmt($s['steps_mb']),
                fmt($s['wall']),
                fmt($s['steps_wall']),
                count($s['unmeasured']),
                $s['run_url'],
            );
        }
        $out[] = implode("\n", $rows);
    }

    $byMb = $measured;
    usort($byMb, static fn(array $a, array $b): int => $b['effect']['mb'] <=> $a['effect']['mb']);
    $byWall = $measured;
    usort($byWall, static fn(array $a, array $b): int => $b['effect']['wall'] <=> $a['effect']['wall']);
    $out[] = '## Plus fortes hausses de mémoire';
    $out[] = $measured === [] ? '—' : stepTable(array_slice($byMb, 0, TOP_STEPS), false);
    $out[] = '## Plus fortes baisses de mémoire';
    $out[] = $measured === [] ? '—' : stepTable(array_slice(array_reverse($byMb), 0, TOP_STEPS), false);
    $out[] = '## Plus fortes hausses de temps';
    $out[] = $measured === [] ? '—' : stepTable(array_slice($byWall, 0, TOP_STEPS), false);

    $out[] = '## Dernières mesures';
    $rows = ['| Date (UTC) | Type | Base → head | Mémoire | Temps | Verdict | Run |', '|---|---|---|---|---|---|---|'];
    foreach (array_slice(array_reverse($measurements), 0, LAST_MEASUREMENTS) as $m) {
        $e = projectEffects($m);
        $rows[] = sprintf(
            '| %s | %s (%s) | %s → %s | %s | %s | %s | [run](%s) |',
            str_replace(['T', 'Z'], [' ', ''], $m['measured_at']),
            $m['kind'],
            cell($m['why']),
            commitLink($m['base']),
            commitLink($m['head']),
            fmt(mean(array_column($e, 'mb'))),
            fmt(mean(array_column($e, 'wall'))),
            ($m['failed'] ?? false) ? 'échec' : ($m['verdict'] ?? '—'),
            $m['run_url'],
        );
    }
    $out[] = implode("\n", $rows);

    return implode("\n\n", array_filter($out, static fn(string $s): bool => $s !== ''));
}

/** Issue text; links to PRs would add a cross-reference on vimeo/psalm, so the PR number stays plain text. */
function alertBody(array $s): string
{
    $lines = [
        '<!-- perf-history:' . $s['sha'] . ' -->',
        '@orklah régression confirmée sur ' . commitLink($s['sha']) . ($s['pr'] !== null ? ' (PR `#' . $s['pr'] . '`)' : '') . ' :',
        '',
        '> `' . str_replace('`', "'", $s['subject']) . '`',
        '',
        'Raisons : ' . implode(', ', $s['confirmed']),
        '',
        sprintf('Effet moyen (%d mesures) : mémoire %s, temps %s.', $s['n'], fmt($s['effect']['mb'] ?? null), fmt($s['effect']['wall'] ?? null)),
        '',
        '| Projet | Mémoire | Temps |',
        '|---|---|---|',
    ];
    foreach ($s['effect']['projects'] ?? [] as $name => $e) {
        $lines[] = sprintf('| %s | %s | %s |', $name, fmt($e['mb']), fmt($e['wall']));
    }
    $lines[] = '';
    $lines[] = 'Mesures :';
    foreach ($s['runs'] as $r) {
        $lines[] = sprintf('- [%s](%s) (%s) : %s', $r['run_id'], $r['run_url'], $r['kind'], $r['reasons'] === [] ? 'rien' : implode(', ', $r['reasons']));
    }
    $lines[] = '';
    $lines[] = 'Comparaison `' . short($s['parent']) . '` (premier parent) → `' . short($s['sha']) . '`, rapport complet dans l’artefact `perf-report` de chaque run.';

    return implode("\n", $lines);
}

try {
    $o = options($argv, ['target', 'meta', 'history', 'summary', 'run-id', 'run-url', 'root', 'out-alerts']);
    $root = $o['root'];
    $target = readJson($o['target']);
    $meta = readJson($o['meta']);
    $history = readJson($o['history']);
    $summary = isset($o['summary']) && is_file($o['summary']) ? readJson($o['summary']) : null;

    @mkdir("{$root}/data");
    writeJson("{$root}/data/{$o['run-id']}.json", measurement($target, $meta, $summary, $o['run-id'], $o['run-url']));

    $measurements = loadMeasurements("{$root}/data");
    $agg = aggregate($history, $measurements);
    $round = static function (mixed $v) use (&$round): mixed {
        return is_array($v) ? array_map($round, $v) : (is_float($v) ? round($v, 5) : $v);
    };
    writeJson("{$root}/timeline.json", $round([
        'generated_at' => gmdate('Y-m-d\TH:i:s\Z'),
        'start' => START_TAG,
        'noise' => $agg['noise'],
        'refs' => $agg['refs'],
        'steps' => array_map(static fn(array $s): array => array_diff_key($s, ['runs' => 1]), $agg['steps']),
        'spans' => array_map(static fn(array $s): array => ['unmeasured' => count($s['unmeasured'])] + $s, $agg['spans']),
    ]));

    $readme = file_get_contents("{$root}/README.md");
    $start = strpos($readme, README_START);
    $end = strpos($readme, README_END);
    if ($readme === false || $start === false || $end === false) {
        throw new RuntimeException('README.md lacks the generated markers');
    }
    $readme = substr($readme, 0, $start + strlen(README_START)) . "\n\n" . renderReadme($agg, $history, $measurements)
        . "\n\n" . substr($readme, $end);
    file_put_contents("{$root}/README.md", $readme);

    $alerted = is_file("{$root}/alerted.json") ? readJson("{$root}/alerted.json") : [];
    $alerts = [];
    foreach ($agg['steps'] as $s) {
        if ($s['confirmed'] !== [] && !in_array($s['sha'], $alerted, true)) {
            $alerts[] = [
                'sha' => $s['sha'],
                'title' => 'Régression perf : ' . ($s['pr'] !== null ? "PR {$s['pr']}, " : '') . mb_strimwidth($s['subject'], 0, 80, '…'),
                'body' => alertBody($s),
            ];
        }
    }
    writeJson($o['out-alerts'], $alerts);
} catch (Throwable $e) {
    fwrite(STDERR, 'record: ' . $e->getMessage() . "\n");
    exit(1);
}
