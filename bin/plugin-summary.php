<?php
// php plugin-summary.php <dir with plugin-<suite>-<psalm>/> : what fails on one commit of Psalm and not on "base"
$r = [];
foreach (glob($argv[1] . '/plugin-*', GLOB_ONLYDIR) as $dir) {
    preg_match('~plugin-(.+)-(\w+)$~', $dir, $m);
    [, $suite, $psalm] = $m;
    $failed = $all = $self = [];
    foreach (glob("$dir/junit*.xml") as $file) {
        $doc = new DOMDocument();
        if (!@$doc->load($file, LIBXML_PARSEHUGE)) {
            echo "$suite/$psalm: unreadable $file\n";
            continue;
        }
        foreach ($doc->getElementsByTagName('testcase') as $case) {
            $name = ($case->getAttribute('class') ?: $case->getAttribute('feature')) . '::' . $case->getAttribute('name');
            $all[$name] = true;
            foreach ($case->childNodes as $child) {
                if (in_array($child->nodeName, ['failure', 'error'], true)) {
                    $failed[$name] = mb_substr(trim($child->textContent), 0, 1200);
                }
            }
        }
    }
    $log = @file_get_contents("$dir/tests.log") ?: '';
    if ($suite === 'phpunit' && $all === []) {
        preg_match_all('~^(ok|FAIL)\s+(\S+)~m', $log, $lines, PREG_SET_ORDER);
        foreach ($lines as [, $state, $name]) {
            $name = basename($name);
            $all[$name] = true;
            if ($state === 'FAIL') {
                $at = strpos($log, '===== ../../tests/acceptance/' . $name);
                $failed[$name] = $at === false ? '' : mb_substr(substr($log, $at, 6000), -1500);
            }
        }
    }
    foreach (json_decode(@file_get_contents("$dir/self.json") ?: '', true) ?? [] as $i) {
        $key = "$i[type] $i[file_name]:$i[line_from] $i[message]";
        $self[$key] = true;
    }
    $r[$suite][$psalm] = [$all, $failed, $self];
    printf("%s/%s: %d tests, %d failed; Psalm on the plugin: %d issues; last line: %s\n", $suite, $psalm, count($all), count($failed), count($self), trim(substr($log, (int) strrpos(rtrim($log), "\n"))));
}
foreach ($r as $suite => $by) {
    foreach ($by as $psalm => [$all, $failed, $self]) {
        if ($psalm === 'base' || !isset($by['base'])) {
            continue;
        }
        [$base_all, $base_failed, $base_self] = $by['base'];
        echo "\n## $suite, $psalm against base\n";
        foreach (array_diff_key($failed, $base_failed) as $name => $text) {
            echo "NEW FAILURE $name\n      ", str_replace("\n", "\n      ", $text), "\n";
        }
        foreach (array_diff_key($base_failed, $failed) as $name => $_) {
            echo "fixed $name\n";
        }
        foreach (array_diff_key($base_all, $all) as $name => $_) {
            echo "NOT RUN $name\n";
        }
        foreach (array_diff_key($self, $base_self) as $name => $_) {
            echo "self + $name\n";
        }
        foreach (array_diff_key($base_self, $self) as $name => $_) {
            echo "self - $name\n";
        }
    }
}
