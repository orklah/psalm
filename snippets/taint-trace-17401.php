<?php

// php taint-trace-17401.php master.json head.json file:line ...
// Prints, for each site and side, the taint issues there and their traces (label @ file:line).

declare(strict_types=1);

[$_, $master_file, $head_file] = $argv;
$sites = array_slice($argv, 3);

$load = static function (string $file): array {
    $json = json_decode((string) file_get_contents($file), true);
    if (!is_array($json)) {
        echo "MISSING $file\n";
        return [];
    }
    $by_site = [];
    foreach ($json as $issue) {
        if (!str_starts_with((string) $issue['type'], 'Tainted')) {
            continue;
        }
        $file = (string) ($issue['file_name'] ?? $issue['file'] ?? '');
        $by_site[$file . ':' . $issue['line_from']][] = $issue;
    }
    return $by_site;
};

$sides = ['master' => $load($master_file), 'head' => $load($head_file)];

foreach (['master' => 'head', 'head' => 'master'] as $a => $b) {
    $lost = array_diff_key($sides[$a], $sides[$b]);
    echo "SITES only on $a: " . count($lost) . "\n";
    foreach (array_keys($lost) as $k) {
        echo "  $k\n";
    }
}

foreach ($sites as $site) {
    foreach ($sides as $side => $by_site) {
        $issues = $by_site[$site] ?? [];
        echo "\n===== $site on $side: " . count($issues) . " issue(s)\n";
        foreach ($issues as $n => $issue) {
            echo "--- #$n {$issue['type']} col {$issue['column_from']}: {$issue['message']}\n";
            foreach ($issue['taint_trace'] ?? [] as $step) {
                if (isset($step['label'])) {
                    $where = isset($step['file_name']) ? " @ {$step['file_name']}:{$step['line_from']}" : '';
                    echo "    {$step['label']}$where\n";
                } elseif (isset($step['entry_path_type'])) {
                    echo "      -> {$step['entry_path_type']}"
                        . (isset($step['entry_path_description']) ? " ({$step['entry_path_description']})" : '') . "\n";
                }
            }
        }
    }
}
