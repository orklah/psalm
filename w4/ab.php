<?php // Runs the resolution of the same graph in children, one variant after the other: same runner, same input.
(function (string $out, string $variants): void {
    $order = array_filter(explode(' ', (string) getenv('W4_ORDER')));
    foreach (['WrittenCode', 'HardcodedSecretSearch', 'TaintFlowResolution'] as $c) if (class_exists("Psalm\\Internal\\Codebase\\$c", false)) { file_put_contents("$out/ab.tsv", "$c already loaded\n", FILE_APPEND); return; }
    foreach ($order as $i => $variant) {
        gc_collect_cycles();
        $pid = pcntl_fork();
        if ($pid > 0) { pcntl_waitpid($pid, $status); if (!is_file("$out/ab-$i.done")) file_put_contents("$out/ab.tsv", "$i\t$variant\tdied " . json_encode($status) . "\n", FILE_APPEND); continue; }
        foreach (['WrittenCode', 'HardcodedSecretSearch', 'TaintFlowResolution'] as $c) require "$variants/$variant/$c.php";
        $GLOBALS['w4_child'] = [$i, $variant, $out];
        return;
    }
})(getenv('W4_OUT'), __DIR__ . '/variants');
