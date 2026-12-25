<?php // The end of a child: its time, its memory and the taints it reports
(function (float $start, \ExcimerProfiler $profiler): void {
    [$i, $variant, $out] = $GLOBALS['w4_child'];
    $seconds = microtime(true) - $start; $profiler->stop();
    file_put_contents("$out/ab-$i-$variant.collapsed", $profiler->getLog()->formatCollapsed());
    if (is_file("$out/graph-1.json")) rename("$out/graph-1.json", "$out/ab-$i-$variant.graph.json");
    $rows = []; $places = [];
    foreach (\Psalm\IssueBuffer::getIssuesData() as $issues) foreach ($issues as $d) if (str_starts_with($d->type, 'Tainted') || $d->type === 'TimingComparison' || $d->type === 'HardcodedSecret') {
        $place = "$d->type $d->file_name:$d->from-$d->to"; $first = $d->taint_trace[0] ?? null;
        $places[$place] = true; $rows[] = $place . ' < ' . (is_array($first) ? json_encode($first['label'] ?? '') : ($first->label ?? '') . '@' . ($first->file_name ?? '') . ':' . ($first->line_from ?? ''));
    }
    sort($rows); $places = array_keys($places); sort($places);
    preg_match('/VmHWM:\s+(\d+)/', (string) @file_get_contents('/proc/self/status'), $m);
    file_put_contents("$out/ab.tsv", implode("\t", [$i, $variant, round($seconds, 2), 'cpu=' . round((($u = getrusage())['ru_utime.tv_sec'] + $u['ru_stime.tv_sec']) + ($u['ru_utime.tv_usec'] + $u['ru_stime.tv_usec']) / 1e6, 2), 'zend_peak_mb=' . (memory_get_peak_usage(true) >> 20), 'hwm_mb=' . intdiv((int) ($m[1] ?? 0), 1024), 'reports=' . count($rows), 'places=' . count($places), md5(implode("\n", $rows)), md5(implode("\n", $places))]) . "\n", FILE_APPEND);
    file_put_contents("$out/ab-$i-$variant.places", implode("\n", $places)); file_put_contents("$out/ab-$i-$variant.rows", implode("\n", $rows)); file_put_contents("$out/ab-$i.done", '');
    posix_kill(getmypid(), SIGKILL);
})($w4, $w4x);
