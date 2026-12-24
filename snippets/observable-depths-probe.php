<?php
// php observable-depths-probe.php <psalm dir>: makes computeObservableDepths() run several ways of writing its loop on
// the same graph, count their work, time them, and check they give the same depths. Appends JSON lines to $DEPTHS_OUT.
$file = $argv[1] . '/src/Psalm/Internal/Codebase/TaintFlowResolution.php';
$code = file_get_contents($file);

$variants = [ // the order of vimeo/psalm#18330 in all but Current
    'Current' => ['keep'],
    'Fixed' => [],
    'Reversed' => ['reversed'],
    'Unrolled' => ['unrolled'],
    'Inline' => ['inline'],
    'InlineLinks' => ['inline', 'links'],
    'InlineLocals' => ['inline', 'locals'],
    'All' => ['inline', 'locals', 'links', 'unrolled'],
];
$methods = '';
foreach ($variants as $name => $flags) {
    $on = fn(string $f): bool => in_array($f, $flags, true);
    $obs = $on('locals') ? '$observable' : '$this->observable_depths';
    $fwd = $on('locals') ? '$forward' : '$this->forward_edges';
    $lnk = $on('locals') ? '$links' : '$this->specialization_links';
    $max = $on('unrolled') ? 'self::max' . $name : 'self::maxDepths';
    $push = ($on('keep') ? '' : 'unset($queue[%1$s]); ') . '$queue[%1$s] = true;';
    $raise = $on('inline')
        ? fn(string $id, string $d): string => "\$raised = $d; \$previous = {$obs}[$id] ?? 0;
                    if (\$raised !== \$previous) {
                        \$raised = $max(\$previous, \$raised);
                        if (\$raised !== \$previous) { {$obs}[$id] = \$raised; " . sprintf($push, $id) . ' }
                    }'
        : fn(string $id, string $d): string => "\$this->raise$name(\$queue, $id, $d);";
    $edge = $raise('$from_id', '$memo[$depths][$path->type] ??= $this->getObservedDepths($depths, $this->getPathTypeId($path->type))');
    $link = 'foreach ((array) (' . $lnk . '[$id] ?? []) as $linked_id) { if ($count) { ++$edges; } ' . $raise('$linked_id', '$depths') . ' }';
    $link = $on('links') ? 'if (isset(' . $lnk . '[$id])) { ' . str_replace(' ?? []', '', $link) . ' }' : $link;
    $locals = $on('locals') ? '$observable = []; $forward = $this->forward_edges; $links = $this->specialization_links;' : '';
    $back = $on('locals') ? '$this->observable_depths = $observable;' : '';
    $reversed = $on('reversed') ? '$queue = \array_reverse($queue, true);' : '';
    $methods .= <<<PHP
    private function depths$name(array \$reverse, bool \$count): array
    {
        \$queue = []; \$memo = []; \$pops = \$edges = 0; $locals
        \$start = \\hrtime(true);
        foreach ($fwd as \$from_id => \$destinations) {
            \$depths = 0;
            foreach (\$destinations as \$path) {
                \$depths |= \$memo[0][\$path->type] ??= \$this->getObservedDepths(0, \$this->getPathTypeId(\$path->type));
            }
            if (\$depths !== 0) { {$obs}[\$from_id] = \$depths; \$queue[\$from_id] = true; }
        }
        $reversed
        \$init = (\\hrtime(true) - \$start) / 1e6;
        while (\$queue) {
            \$id = \\array_key_last(\$queue);
            unset(\$queue[\$id]);
            if (\$count) { ++\$pops; }
            \$depths = {$obs}[\$id];
            foreach ((array) (\$reverse[\$id] ?? []) as \$from_id) {
                if (\$count) { ++\$edges; }
                \$path = {$fwd}[\$from_id][\$id] ?? null;
                if (\$path !== null) {
                    $edge
                }
            }
            $link
        }
        $back
        return [\$pops, \$edges, \$init];
    }

    private function raise$name(array &\$queue, string \$id, int \$depths): void
    {
        \$previous = \$this->observable_depths[\$id] ?? 0;
        if (\$depths === \$previous) { return; }
        \$depths = $max(\$previous, \$depths);
        if (\$depths !== \$previous) { \$this->observable_depths[\$id] = \$depths; 
PHP . sprintf($push, '$id') . <<<PHP
 }
    }

    private static function max$name(int \$a, int \$b): int
    {
        return \\max(\$a & self::DEPTH_MASK, \$b & self::DEPTH_MASK)
            | \\max(\$a & (self::DEPTH_MASK << self::DEPTH_BITS), \$b & (self::DEPTH_MASK << self::DEPTH_BITS));
    }

PHP;
}
$names = var_export(array_keys($variants), true);
$probe = <<<PHP
        \$names = $names;
        \$expected = null; \$row = [];
        // a first pass counts and warms up, then one timed pass starting with each variant
        for (\$pass = 0; \$pass <= \\count(\$names); ++\$pass) {
            foreach (\\array_merge(\\array_slice(\$names, \$pass), \\array_slice(\$names, 0, \$pass)) as \$name) {
                \$this->observable_depths = [];
                \$start = \\hrtime(true);
                \$counts = \$this->{'depths' . \$name}(\$reverse, \$pass === 0);
                \$ms = (\\hrtime(true) - \$start) / 1e6;
                if (\$pass === 0) {
                    \$got = \$this->observable_depths; \\ksort(\$got, SORT_STRING);
                    \$expected ??= \$got;
                    \$row[\$name] = ['pops' => \$counts[0], 'edges' => \$counts[1], 'same' => \$got === \$expected, 'ms' => [], 'init' => []];
                    unset(\$got);
                } else {
                    \$row[\$name]['ms'][] = \$ms; \$row[\$name]['init'][] = \$counts[2];
                }
            }
        }
        \\file_put_contents(\\getenv('DEPTHS_OUT'), \\json_encode(['nodes' => \\count(\$this->nodes), 'variants' => \$row]) . "\\n", FILE_APPEND);
        \$this->observable_depths = [];

PHP;
$start = strpos($code, 'private function computeObservableDepths(array $reverse): void');
$start !== false || exit("method not found\n");
$body = strpos($code, "    {\n", $start) + 6;
$code = substr($code, 0, $body) . $probe . substr($code, $body);
$code = substr($code, 0, strrpos($code, '}')) . $methods . "}\n";
file_put_contents($file, $code);
echo "patched\n";
