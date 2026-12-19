<?php
// Share of each phase of a test case, from a collapsed-stack file. Usage: php phases.php FILE
// A sample belongs to the first phase with a matching frame.
$phases = [
    'sharing equal types' => '/Populator::shareEqual|Populator::shareType|Populator::shareFunctionLikeTypes|Populator::shareTable/',
    'populating' => '/Populator::/',
    'stubs: memoized scan' => '/MemoizedStubScanner::/',
    'reflection of native classes' => '/Codebase.Reflection::/',
    'stubs: rest of visiting' => '/Config::visit(Preloaded)?StubFiles/',
    'scanning the snippet and the rest' => '/Codebase::scanFiles|Codebase.Scanner::/',
    'analysing the snippet' => '/FileAnalyzer::analyze/',
    'mutation levels' => '/MutationLevelResolver::/',
    'taint graph' => '/TaintFlowGraph::/',
    'cycle collection' => '/CollectCyclesExtension|class@anonymous.*notify/',
    'setUp' => '/TestCase::setUp/',
    'tearDown' => '/TestCase::tearDown/',
    'data providers' => '/::provider|DataProvider/',
    'rest of the test method' => '/Psalm.Tests.*::test/',
];
$count = array_fill_keys(array_keys($phases), 0) + ['PHPUnit and the rest' => 0];
$self = [];
$total = 0;
foreach (file($argv[1], FILE_IGNORE_NEW_LINES) as $line) {
    $sp = strrpos($line, ' ');
    if ($sp === false) {
        continue;
    }
    $n = (int) substr($line, $sp + 1);
    $stack = substr($line, 0, $sp);
    $total += $n;
    $found = 'PHPUnit and the rest';
    foreach ($phases as $name => $regex) {
        if (preg_match($regex, $stack)) {
            $found = $name;
            break;
        }
    }
    $count[$found] += $n;
    $frames = explode(';', $stack);
    $leaf = end($frames);
    $self[$found][$leaf] = ($self[$found][$leaf] ?? 0) + $n;
}
arsort($count);
echo "total samples $total\n";
foreach ($count as $name => $n) {
    printf("PHASE %5.1f%% %s\n", 100 * $n / max(1, $total), $name);
    $self[$name] ??= [];
    arsort($self[$name]);
    foreach (array_slice($self[$name] ?? [], 0, 6, true) as $leaf => $m) {
        printf("        %5.1f%% %s\n", 100 * $m / max(1, $total), $leaf);
    }
}
