<?php
// php observable-depths-probe.php <psalm dir>: makes computeObservableDepths() run several orders of its queue on the
// same graph, count their work, time them, and check they give the same depths. Appends JSON lines to $DEPTHS_OUT.
$file = $argv[1] . '/src/Psalm/Internal/Codebase/TaintFlowResolution.php';
$code = file_get_contents($file);

$loop = <<<'PHP'
    private function depths%NAME%(array $reverse, bool $count): array
    {
        $queue = []; $memo = []; $out = []; $pops = $edges = $raises = 0;
        foreach ($this->forward_edges as $from_id => $destinations) {
            $depths = 0;
            foreach ($destinations as $path) {
                $depths |= $memo[0][$path->type] ??= $this->getObservedDepths(0, $this->getPathTypeId($path->type));
            }
            if ($depths !== 0) {
                $this->observable_depths[$from_id] = $depths;
                %INIT%
            }
        }
        $initial = count($queue);
        %OPEN%
            if ($count) { ++$pops; }
            $depths = $this->observable_depths[$id];
            foreach ((array) ($reverse[$id] ?? []) as $from_id) {
                if ($count) { ++$edges; }
                $path = $this->forward_edges[$from_id][$id] ?? null;
                if ($path !== null) {
                    $this->raise%NAME%($queue, $from_id, %OBSERVED%);
                }
            }
            foreach ((array) ($this->specialization_links[$id] ?? []) as $linked_id) {
                if ($count) { ++$edges; }
                $this->raise%NAME%($queue, $linked_id, $depths);
            }
        %CLOSE%
        return [$initial, $pops, $edges];
    }

    private function raise%NAME%(array &$queue, string $id, int $depths): void
    {
        $previous = $this->observable_depths[$id] ?? 0;
        %EARLY%
        $depths = self::maxDepths($previous, $depths);
        if ($depths !== $previous) {
            $this->observable_depths[$id] = $depths;
            %PUSH%
        }
    }

PHP;
$memo = '$memo[$depths][$path->type] ??= $this->getObservedDepths($depths, $this->getPathTypeId($path->type))';
$plain = '$this->getObservedDepths($depths, $this->getPathTypeId($path->type))';
$early = 'if ($depths === $previous) { return; }';
$pop = 'while ($queue) { $id = array_pop($queue);';
$last = 'while ($queue) { $id = array_key_last($queue); unset($queue[$id]);';
$rounds = 'while ($queue) { $batch = $queue; $queue = []; foreach ($batch as $id => $_) { unset($queue[$id]);';
$variants = [ // INIT, OPEN, CLOSE, OBSERVED, EARLY, PUSH
    'Before17902' => ['$queue[] = $from_id;', $pop, '}', $plain, '', '$queue[] = $id;'],
    'StackMemo' => ['$queue[] = $from_id;', $pop, '}', $memo, $early, '$queue[] = $id;'],
    'Current' => ['$queue[$from_id] = true;', $last, '}', $memo, $early, '$queue[$id] = true;'],
    'MoveToEnd' => ['$queue[$from_id] = true;', $last, '}', $memo, $early, 'unset($queue[$id]); $queue[$id] = true;'],
    'Rounds' => ['$queue[$from_id] = true;', $rounds, '} }', $memo, $early, '$queue[$id] = true;'],
];
$methods = '';
foreach ($variants as $name => $v) {
    $methods .= strtr($loop, ['%NAME%' => $name, '%INIT%' => $v[0], '%OPEN%' => $v[1], '%CLOSE%' => $v[2],
        '%OBSERVED%' => $v[3], '%EARLY%' => $v[4], '%PUSH%' => $v[5]]);
}
$names = var_export(array_keys($variants), true);
$probe = <<<PHP
        \$names = $names;
        \$expected = null; \$row = [];
        // a first pass counts and warms up, then three timed ones, each starting with another variant
        for (\$pass = 0; \$pass < 4; ++\$pass) {
            foreach (array_merge(array_slice(\$names, \$pass), array_slice(\$names, 0, \$pass)) as \$name) {
                \$this->observable_depths = [];
                \$start = hrtime(true);
                \$counts = \$this->{'depths' . \$name}(\$reverse, \$pass === 0);
                \$ms = (hrtime(true) - \$start) / 1e6;
                if (\$pass === 0) {
                    \$row[\$name] = ['initial' => \$counts[0], 'pops' => \$counts[1], 'edges' => \$counts[2], 'first_ms' => \$ms, 'ms' => []];
                    \$got = \$this->observable_depths; ksort(\$got, SORT_STRING);
                    \$expected ??= \$got;
                    \$row[\$name]['same'] = \$got === \$expected;
                    unset(\$got);
                } else {
                    \$row[\$name]['ms'][] = \$ms;
                }
            }
        }
        file_put_contents(getenv('DEPTHS_OUT'), json_encode(['nodes' => count(\$this->nodes), 'from' => count(\$this->forward_edges),
            'links' => count(\$this->specialization_links), 'variants' => \$row]) . "\\n", FILE_APPEND);
        \$this->observable_depths = [];

PHP;
$start = strpos($code, 'private function computeObservableDepths(array $reverse): void');
$start !== false || exit("method not found\n");
$body = strpos($code, "    {\n", $start) + 6;
$code = substr($code, 0, $body) . $probe . substr($code, $body);
$end = strrpos($code, '}');
$code = substr($code, 0, $end) . $methods . "}\n";
foreach (['array_merge', 'array_slice', 'hrtime', 'file_put_contents', 'json_encode', 'getenv', 'array_pop', 'array_key_last', 'ksort', 'count'] as $f) {
    $code = preg_replace('/(?<![\w\\\\>:$])' . $f . '\(/', '\\' . $f . '(', $code);
}
file_put_contents($file, $code);
echo "patched\n";
