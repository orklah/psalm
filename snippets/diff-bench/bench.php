<?php

declare(strict_types=1);

/*
 * Replays successive commits (then mutations) of a project and compares `psalm --diff`, whose cache is kept from one
 * step to the next, with a full `--no-cache` run of the same tree.
 *
 * php bench.php <corpus.json> <project> <mode> <psalm dir> <work dir> <out dir> <commits> <mutations> <seed>
 *   mode: plain | taint | unused | all
 */

require __DIR__ . '/mutate.php';

[, $corpus_path, $name, $mode, $psalm, $work, $out, $commit_count, $mutation_count, $seed] = $argv;
$threads = (string) max(1, (int) ($argv[10] ?? 1));
$commit_count = (int) $commit_count;
$mutation_count = (int) $mutation_count;

$corpus = json_decode((string) file_get_contents($corpus_path), true, 512, JSON_THROW_ON_ERROR);
$request = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/diff-request.json'), true, 512, JSON_THROW_ON_ERROR);
// the plugins of each project, and whether it keeps its require-dev: {"library_plugins": true, "plugins": ["Class"], "dev": true}
$setup = $request['setups'][$name] ?? [];
$commit_count = (int) ($setup['commits'] ?? $commit_count);
$mutation_count = (int) ($setup['mutations'] ?? $mutation_count);
$threads = (string) ($setup['threads'] ?? $threads);
$corpus['projects'] = array_replace_recursive($corpus['projects'], $request['extra_projects'] ?? []);
file_put_contents($corpus_path, json_encode($corpus, JSON_THROW_ON_ERROR));
$project = $corpus['projects'][$name];
$dir = "$work/$name-$mode";
@mkdir($out, 0777, true);

function sh(string $command, ?string $cwd = null, bool $check = true): string
{
    $p = proc_open(['bash', '-c', $command], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, $cwd);
    $output = stream_get_contents($pipes[1]);
    $code = proc_close($p);
    if ($check && $code !== 0) {
        fwrite(STDERR, "FAILED ($code): $command\n" . substr($output, -3000) . "\n");
        exit(1);
    }

    return $output;
}

// ---- the project and its commits
$prs = $project['prs'] ?? null;
if ($prs !== null || isset($setup['mutations'])) {
    sh('git clone -q --filter=blob:none ' . escapeshellarg($project['repo']) . ' ' . escapeshellarg($dir));
} else {
    if (!is_dir("$work/$name.git")) {
        sh('git clone -q --bare ' . escapeshellarg($project['repo']) . ' ' . escapeshellarg("$work/$name.git"));
    }
    sh('git clone -q ' . escapeshellarg("$work/$name.git") . ' ' . escapeshellarg($dir));
}
$paths = implode(' ', array_map(
    static fn(string $d): string => escapeshellarg(':(glob)' . $d . (str_ends_with($d, '.php') ? '' : '/**/*.php')),
    $project['psalm']['dirs'],
));
$ignored = implode(' ', array_map(
    static fn(string $d): string => escapeshellarg(':(exclude,glob)' . $d . '/**'),
    $project['psalm']['ignore'] ?? [],
));
$commits = $prs !== null ? [] : array_reverse(array_values(array_filter(explode("\n", sh(
    "git log --first-parent -n " . ($commit_count + 1) . " --format=%H {$project['ref']} -- $paths $ignored",
    $dir,
)))));

$write_config = static function (string $extra = '', ?string $php_version = null) use ($corpus_path, $name, $mode, $dir, $setup): void {
    $xml = sh('php ' . escapeshellarg(dirname(__DIR__, 2) . '/bin/perf/perf.php') . ' config --corpus '
        . escapeshellarg($corpus_path) . ' --project ' . escapeshellarg($name)
        . (($setup['library_plugins'] ?? false) ? '' : ' --no-library-plugins'));
    if (isset($setup['plugins'])) {
        $extra .= '<plugins>' . implode('', array_map(
            static fn(string $class): string => '<pluginClass class="' . $class . '"/>',
            $setup['plugins'],
        )) . '</plugins>';
    }
    $xml = preg_replace('/\s+(findUnusedCode|runTaintAnalysis)="[^"]*"/', '', $xml);
    $xml = str_replace("<psalm\n", "<psalm\n    cacheDirectory=\"$dir-cache\"\n"
        . '    runTaintAnalysis="' . (in_array($mode, ['taint', 'all'], true) ? 'true' : 'false') . "\"\n"
        . '    findUnusedCode="' . (in_array($mode, ['unused', 'all'], true) ? 'true' : 'false') . "\"\n", $xml);
    // {"phpVersion": "7.4"}: the attributes of the config to add or to replace
    foreach ($setup['attributes'] ?? [] as $attribute => $value) {
        $xml = preg_replace('/\s' . $attribute . '="[^"]*"/', '', $xml, 1);
        $xml = str_replace("<psalm\n", "<psalm\n    $attribute=\"$value\"\n", $xml);
    }
    if ($php_version !== null) {
        $xml = preg_replace('/\sphpVersion="[^"]*"/', '', $xml, 1);
        $xml = str_replace("<psalm\n", "<psalm\n    phpVersion=\"$php_version\"\n", $xml);
    }
    if ($extra !== '') {
        $xml = str_replace('</psalm>', $extra . '</psalm>', $xml);
    }
    file_put_contents("$dir/psalm-perf.xml", $xml);
};

$installed_for = null;
$checkout = static function (string $sha) use ($dir, $project, $setup, &$installed_for, $write_config): void {
    sh("git -c advice.detachedHead=false checkout -q -f $sha && git clean -q -fd -e vendor -e psalm-perf.xml -e composer.lock", $dir);
    $composer = (string) @file_get_contents("$dir/composer.json");
    if ($composer !== '') {
        $data = json_decode($composer, true);
        $no_dev = ($setup['dev'] ?? false) ? '' : '--no-dev';
        if ($no_dev !== '') {
            unset($data['require-dev']);
        }
        file_put_contents(
            "$dir/composer.json",
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        );
        $autoload = json_encode($data['autoload'] ?? null);
        $version = 'COMPOSER_ROOT_VERSION=' . escapeshellarg(ltrim((string) $project['tag'], 'v'));
        if ($installed_for === null) {
            sh(isset($project['before_install']) && ($setup['locked'] ?? false)
                ? $project['before_install']
                : "$version composer update $no_dev --no-scripts --no-plugins --ignore-platform-reqs --no-interaction"
                . ' --no-progress', $dir);
        } elseif ($installed_for !== $autoload) {
            sh("$version composer dump-autoload $no_dev --no-scripts --no-plugins --ignore-platform-reqs", $dir);
        }
        $installed_for = $autoload;
        // the lock of what is installed: a checkout brings back the one the project tracks
        if (is_file("$dir-composer.lock")) {
            copy("$dir-composer.lock", "$dir/composer.lock");
        } elseif (is_file("$dir/composer.lock")) {
            copy("$dir/composer.lock", "$dir-composer.lock");
        }
    }
    $write_config();
};

$php_flags = '-d memory_limit=-1';
foreach ($corpus['php_ini'] as $k => $v) {
    $php_flags .= ' -d ' . escapeshellarg("$k=$v");
}

/** @return array{wall: float, issues: list<string>|null, stats: mixed, log: string} */
// {"trace": ["class in lowercase", "end of the path of a file"]}: needs the branch diff-trace
$trace = isset($setup['trace']) ? 'PSALM_TRACE_CLASS=' . escapeshellarg($setup['trace'][0]) . ' PSALM_TRACE_PATH=' . escapeshellarg($setup['trace'][1])
    . ' PSALM_TRACE_FILE=' . escapeshellarg("$dir-trace.txt") . ' ' : '';
$run = static function (string $label, string $options) use ($dir, $psalm, $php_flags, $threads, $trace): array {
    if ($trace !== '') {
        file_put_contents("$dir-trace.txt", "");
    }
    $report = "$dir-$label.json";
    $stats = "$dir-$label-stats.json";
    @unlink($report);
    @unlink($stats);
    $start = microtime(true);
    $log = sh("cd " . escapeshellarg($dir) . " && $trace" . "PSALM_ALLOW_XDEBUG=1 PSALM_DIFF_STATS=" . escapeshellarg($stats)
        . " timeout -k 20 1500 php $php_flags " . escapeshellarg("$psalm/psalm") . ' --root=' . escapeshellarg($dir)
        . " -c psalm-perf.xml --ignore-baseline --threads=" . $threads . " --output-format=console --show-info=true"
        . ' --report=' . escapeshellarg($report) . " $options", null, false);
    $wall = microtime(true) - $start;
    if ($trace !== '') {
        $lines = explode("\n", trim((string) file_get_contents("$dir-trace.txt")));
        echo "TRACE $label $options\n", implode("\n", array_slice(array_map(static fn(string $l): string => "TRACE   $l", $lines), 0, 25)), "\n";
    }
    $issues = null;
    if (is_file($report) && str_contains($log, 'Checks took')) {
        $issues = [];
        foreach (json_decode((string) file_get_contents($report), true, 512, JSON_THROW_ON_ERROR) as $issue) {
            ksort($issue);
            $issues[] = json_encode($issue, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        }
        sort($issues);
    }

    preg_match_all('~^.*(?:--diff has no effect|files to analyze).*$~m', $log, $notes);
    $counts = is_file($stats) ? json_decode((string) file_get_contents($stats), true) : null;
    if (isset($counts['components'])) {
        static $last_components = null;
        $counts['changed_components'] = $last_components === null ? [] : array_keys(array_diff_assoc($counts['components'], $last_components) + array_diff_key($last_components, $counts['components']));
        $last_components = $counts['components'];
        unset($counts['components']);
    }
    if (isset($counts['reasons'])) {
        // the first change found for each file, by what changed
        $changes = array_count_values($counts['reasons']);
        arsort($changes);
        $kinds = [];
        foreach ($changes as $key => $count) {
            $kinds[$key === 'itself' ? 'itself' : $key[0]] = ($kinds[$key === 'itself' ? 'itself' : $key[0]] ?? 0) + $count;
        }
        $counts['reasons'] = $kinds;
        $counts['top'] = array_slice($changes, 0, 6);
    }

    return [
        'wall' => round($wall, 2),
        'issues' => $issues,
        'stats' => $counts,
        'notes' => $notes[0],
        'log' => $issues === null ? substr($log, -4000) : '',
    ];
};

/** @return list<string> */
$minus = static function (array $a, array $b): array {
    $count = array_count_values($b);
    $left = [];
    foreach ($a as $x) {
        if (($count[$x] ?? 0) > 0) {
            $count[$x]--;
        } else {
            $left[] = $x;
        }
    }

    return $left;
};

/** @return list<string> without the traces and the texts */
$brief = static function (array $issues) use ($dir): array {
    return array_map(static function (string $json) use ($dir): string {
        $i = json_decode($json, true);

        return "{$i['type']} {$i['file_name']}:{$i['line_from']}:{$i['column_from']} {$i['message']}"
            . ' [' . $i['severity'] . ']';
    }, $issues);
};

$rows = [];
$details = fopen("$out/$name-$mode.txt", 'w');
/** @return list<string> the type and the place of each, without the message */
$place = static function (array $briefs): array {
    $places = array_map(static fn(string $b): string => implode(' ', array_slice(explode(' ', $b), 0, 2)), $briefs);
    sort($places);

    return $places;
};

$step = static function (string $label) use ($dir, $place, $run, $minus, $brief, &$rows, $details, $out, $name, $mode): void {
    $full = $run('full', '--no-cache');
    $diff = $run('diff', '--diff');
    $row = ['step' => $label, 'full' => $full['wall'], 'diff' => $diff['wall'], 'stats' => $diff['stats'], 'notes' => $diff['notes'],
        'issues' => $full['issues'] === null ? null : count($full['issues'])];
    if ($full['issues'] === null || $diff['issues'] === null) {
        $row['status'] = $full['issues'] === null && $diff['issues'] === null ? 'both-crash'
            : ($diff['issues'] === null ? 'diff-crash' : 'full-crash');
        fwrite($details, "\n#### $label {$row['status']}\n" . ($diff['log'] ?: $full['log']) . "\n");
    } else {
        $lost = $minus($full['issues'], $diff['issues']);
        $extra = $minus($diff['issues'], $full['issues']);
        $lost_brief = $minus($brief($full['issues']), $brief($diff['issues']));
        $extra_brief = $minus($brief($diff['issues']), $brief($full['issues']));
        $row['lost'] = count($lost_brief);
        $row['extra'] = count($extra_brief);
        $row['other'] = max(count($lost), count($extra)) - max(count($lost_brief), count($extra_brief));
        $row['status'] = $lost === [] && $extra === [] ? 'same'
            : ($lost_brief === [] && $extra_brief === [] ? 'trace'
                : ($place($lost_brief) === $place($extra_brief) ? 'label' : 'WRONG'));
        $row['missing'] = count($minus($place($lost_brief), $place($extra_brief)));
        $row['added'] = count($minus($place($extra_brief), $place($lost_brief)));
        if ($row['status'] !== 'same') {
            // a run that does not give the same issues twice is no reference
            $row['full_is_stable'] = true;
            $known = $full['issues'];
            $always = $full['issues'];
            for ($n = 0; $n < 5; $n++) {
                $again = $run('full', '--no-cache')['issues'] ?? [];
                $row['full_is_stable'] = $row['full_is_stable'] && $again === $full['issues'];
                $known = array_merge($known, $minus($again, $known));
                $always = $minus($always, $minus($always, $again));
                // each difference is one that the runs without a cache have between them
                $row['explained'] = $minus($extra, $known) === [] && $minus($lost, $minus($lost, $always)) === [];
                if ($row['explained']) {
                    break;
                }
            }
            fwrite($details, "\n#### $label {$row['status']} stable=" . var_export($row['full_is_stable'], true) . "\n");
            foreach (array_slice($lost_brief, 0, 60) as $l) {
                fwrite($details, "- $l\n");
            }
            foreach (array_slice($extra_brief, 0, 60) as $l) {
                fwrite($details, "+ $l\n");
            }
            if ($lost_brief === [] && $extra_brief === []) {
                foreach (array_slice($lost, 0, 5) as $k => $l) {
                    fwrite($details, "-- $l\n++ " . ($extra[$k] ?? '') . "\n");
                }
            }
        }
    }
    $row['cache_kb'] = (int) sh('du -sk ' . escapeshellarg("$dir-cache") . ' | cut -f1', null, false);
    $row['results_kb'] = (int) sh('find ' . escapeshellarg("$dir-cache") . " -path '*file_results*' -type f -printf '%s\\n'"
        . " | awk '{s+=\$1} END {print int(s/1024)}'", null, false);
    $rows[] = $row;
    fflush($details);
    echo json_encode($row, JSON_UNESCAPED_SLASHES), "\n";
    file_put_contents("$out/$name-$mode.json", json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
};

// ---- pull requests: --diff on the base, as the author had it, then on the result of the pull request
if ($prs !== null) {
    $deadline = time() + 60 * (int) ($setup["minutes"] ?? $request["minutes"] ?? 60);
    $todo = [];
    $skip = (int) ($setup['skip'] ?? 0);
    foreach ($prs as $pr) {
        $sha = $pr['sha'];
        $files = trim(sh("git diff --name-only $sha~1 $sha -- $paths $ignored", $dir, false));
        if (str_starts_with($files, 'fatal') || $files === '') {
            continue;
        }
        if ($skip-- > 0) {
            continue;
        }
        $todo[] = [...$pr, 'files' => explode("\n", $files)];
        if (count($todo) >= (int) ($setup['count'] ?? $request['prs'] ?? 10)) {
            break;
        }
    }

    $todo = array_reverse($todo);
    // without the run on the base, in any order: what a change of branch does to the cache
    $jump = $setup['jump'] ?? false;
    if ($jump) {
        mt_srand((int) $seed);
        shuffle($todo);
    }

    foreach ($todo as $i => $pr) {
        $checkout($pr['sha'] . '~1');
        if ($i === 0) {
            $a = $run('full', '--no-cache');
            $b = $run('full', '--no-cache');
            echo json_encode(['control' => $a['issues'] !== null && $a['issues'] === $b['issues'],
                'issues' => count($a['issues'] ?? []), 'full' => $a['wall'], 'log' => $a['log']], JSON_UNESCAPED_SLASHES), "\n";
            if ($a['issues'] === null) {
                exit(1);
            }
        }
        if (!$jump || $i === 0) {
            $run('diff', '--diff');
        }
        $checkout($pr['sha']);
        // how many answers a run without a cache gives for the same code, and whether those of --diff are among them
        if (isset($request['repeat'])) {
            $variants = [];
            for ($n = 0; $n < (int) $request['repeat']; $n++) {
                $variants['full ' . $n] = $brief($run('full', '--no-cache')['issues'] ?? []);
                $checkout($pr['sha'] . '~1');
                sh('rm -rf ' . escapeshellarg("$dir-cache"), null, false);
                $run('diff', '--diff');
                $checkout($pr['sha']);
                $variants['diff ' . $n] = $brief($run('diff', '--diff')['issues'] ?? []);
            }
            $all = array_unique(array_merge(...array_values($variants)));
            $groups = [];
            foreach ($variants as $k => $v) {
                $absent = array_values(array_diff($all, $v));
                sort($absent);
                $groups[json_encode([count($v), $absent], JSON_UNESCAPED_SLASHES)][] = $k;
            }
            foreach ($groups as $absent => $runs) {
                echo 'VARIANT ', implode(', ', $runs), ' ', $absent, "\n";
            }
            continue;
        }
        $dependencies = trim(sh("git diff --name-only {$pr['sha']}~1 {$pr['sha']} -- composer.json composer.lock", $dir, false));
        $step("#{$pr['number']} " . count($pr['files']) . ' files'
            . ($dependencies === '' ? '' : ' (also ' . str_replace("\n", ', ', $dependencies) . ')'));
        if (time() > $deadline) {
            echo 'stopped after ', $i + 1, ' of ', count($todo), " pull requests\n";
            break;
        }
    }

    $bad = array_filter($rows, static fn(array $r): bool => $r['status'] !== 'same');
    echo 'SUMMARY ' . json_encode(['project' => $name, 'mode' => $mode, 'steps' => count($rows), 'not_same' => count($bad),
        'full_s' => round(array_sum(array_column($rows, 'full')), 1),
        'diff_s' => round(array_sum(array_column($rows, 'diff')), 1)]) . "\n";
    echo "\n", substr((string) file_get_contents("$out/$name-$mode.txt"), 0, 20000);
    exit(0);
}

// ---- commits
$first = array_shift($commits);
$checkout($first);
$a = $run('full', '--no-cache');
$b = $run('full', '--no-cache');
echo json_encode(['control' => $a['issues'] !== null && $a['issues'] === $b['issues'], 'issues' => count($a['issues'] ?? []),
    'full' => $a['wall'], 'log' => $a['log']], JSON_UNESCAPED_SLASHES), "\n";
$step('cold ' . substr($first, 0, 10));
$step('unchanged');
foreach ($commits as $sha) {
    $checkout($sha);
    $changed = trim(sh("git diff --shortstat HEAD~1 HEAD -- $paths $ignored", $dir, false));
    $step(substr($sha, 0, 10) . ' ' . $changed);
}

// ---- mutations, on the last commit
mt_srand((int) $seed);
$files = [];
foreach (explode("\n", trim(sh("git ls-files -- $paths $ignored", $dir))) as $file) {
    if ($file !== '') {
        $files[] = $file;
    }
}
$names = array_values(array_intersect(array_keys(MUTATIONS), $setup['kinds'] ?? array_keys(MUTATIONS)));
shuffle($names);
$deadline = time() + 60 * (int) ($setup["minutes"] ?? $request["minutes"] ?? 60);
$batch = (int) ($setup['batch'] ?? 1);
$pending = [];
$done = 0;
$tries = 0;
while ($done < $mutation_count && $tries < $mutation_count * 30) {
    $tries++;
    $mutation = $names[$done % count($names)];
    if ($mutation === 'killed') {
        // what an interrupted run leaves in the cache
        $seconds = mt_rand(10, 10 * max(2, (int) end($rows)['diff'])) / 10;
        sh('cd ' . escapeshellarg($dir) . " && PSALM_ALLOW_XDEBUG=1 timeout -s KILL $seconds php $php_flags " . escapeshellarg("$psalm/psalm")
            . " --root=" . escapeshellarg($dir) . " -c psalm-perf.xml --threads=$threads --diff; sleep 1", null, false);
        $text = "after $seconds s";
    } elseif ($mutation === 'concurrent') {
        // two runs writing the same cache
        $one = 'PSALM_ALLOW_XDEBUG=1 php ' . $php_flags . ' ' . escapeshellarg("$psalm/psalm") . ' --root=' . escapeshellarg($dir) . ' -c psalm-perf.xml --threads=2 --diff';
        sh('cd ' . escapeshellarg($dir) . " && ($one & sleep 0." . mt_rand(0, 9) . "; $one & wait)", null, false);
        $text = 'twice';
    } else {
        // few files have an enum, an attribute or an include
        for ($try = 0, $text = null; $text === null && $try < 400; $try++) {
            $text = mutate($mutation, $dir, $files, $write_config);
        }
    }
    if ($text === null) {
        // nothing in the project for this one
        $names = array_values(array_diff($names, [$mutation]));
        if ($names === []) {
            break;
        }
        continue;
    }
    $done++;
    $pending[] = "$mutation: $text";
    if ($done < $mutation_count && count($pending) < $batch && mt_rand(0, $batch) > 0) {
        continue;
    }
    $step('mutation ' . implode(' + ', $pending));
    $pending = [];
    if (time() > $deadline) {
        echo "stopped after $done of $mutation_count mutations\n";
        break;
    }
    // half of the time the next mutation comes on top of this one, else the tree goes back first
    if (mt_rand(0, 1) === 0) {
        $checkout('HEAD');
        restore_vendor($dir);
    }
}

$bad = array_filter($rows, static fn(array $r): bool => $r['status'] !== 'same');
$sum = static fn(string $k): float => array_sum(array_column(array_slice($rows, 1), $k));
echo 'SUMMARY ' . json_encode(['project' => $name, 'mode' => $mode, 'steps' => count($rows), 'not_same' => count($bad),
    'full_s' => round($sum('full'), 1), 'diff_s' => round($sum('diff'), 1)]) . "\n";
echo "\n", substr((string) file_get_contents("$out/$name-$mode.txt"), 0, 20000);
