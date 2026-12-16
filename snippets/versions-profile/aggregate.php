<?php

// php aggregate.php <stacks>... > out.json: seconds of self and inclusive time per function, and per stage
$result = [];
foreach (array_slice($argv, 1) as $file) {
    $version = explode('-', basename($file))[0];
    $handle = fopen($file, 'rb');
    while (($line = fgets($handle)) !== false) {
        $at = strrpos($line, ' ');
        $count = (int) substr($line, $at + 1);
        $frames = explode(';', substr($line, 0, $at));
        $frames = preg_replace(['/\{closure:.*?([^\/\\\\]+?)(?::\d+|\(\d+\))\}/', '/^.*\/(psalm)\//'], ['{closure $1}', ''], $frames);
        $set = array_flip($frames);
        $stage = 'other';
        foreach ([
            'connectSinksAndSources' => 'taint',
            'Analyzer::doAnalysis' => 'files',
            'Codebase::scanFiles' => 'scan',
        ] as $needle => $name) {
            foreach ($set as $frame => $_) {
                if (str_ends_with((string) $frame, $needle)) {
                    $stage = $name;
                    break 2;
                }
            }
        }
        $entry = &$result[$version][$stage];
        $entry['total'] = ($entry['total'] ?? 0) + $count;
        $self = end($frames);
        $entry['self'][$self] = ($entry['self'][$self] ?? 0) + $count;
        foreach ($set as $frame => $_) {
            $entry['incl'][$frame] = ($entry['incl'][$frame] ?? 0) + $count;
        }
        unset($entry);
    }
}
echo json_encode($result, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
