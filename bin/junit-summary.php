<?php
// php junit-summary.php <dir with junit-<php>-<chunk>/junit.xml>: totals and failing tests per PHP version.
$totals = [];
$failed = [];
foreach (glob($argv[1] . '/junit-*/junit.xml') as $file) {
    preg_match('~junit-([\d.]+)-(\d+)~', $file, $m);
    $php = $m[1];
    $totals[$php] ??= ['chunks' => 0, 'tests' => 0, 'failed' => 0, 'skipped' => 0];
    $totals[$php]['chunks']++;
    $doc = new DOMDocument();
    $doc->load($file, LIBXML_PARSEHUGE);
    foreach ($doc->getElementsByTagName('testcase') as $case) {
        $totals[$php]['tests']++;
        foreach ($case->childNodes as $child) {
            if (in_array($child->nodeName, ['failure', 'error'], true)) {
                $totals[$php]['failed']++;
                $failed[$php][] = $case->getAttribute('class') . '::' . $case->getAttribute('name') . "\n      "
                    . str_replace("\n", "\n      ", mb_substr(trim($child->textContent), 0, 700));
                break;
            }
            if ($child->nodeName === 'skipped') {
                $totals[$php]['skipped']++;
            }
        }
    }
}
foreach ($totals as $php => $t) {
    printf("PHP %s: %d chunks, %d tests, %d failed, %d skipped, %.3f %% pass\n", $php, $t['chunks'], $t['tests'], $t['failed'], $t['skipped'], 100 * (1 - $t['failed'] / max(1, $t['tests'])));
    foreach ($failed[$php] ?? [] as $f) {
        echo "  - $f\n";
    }
}
