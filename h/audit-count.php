<?php
// audit-count.php <psalm dir>: counts the calls of Type::combineUnions() by caller, written to $AUDIT_LOG
$f = "$argv[1]/src/Psalm/Type.php"; $s = file_get_contents($f);
$a = "        Perf\\Collector::work('type.union_combinations');\n";
if (substr_count($s, $a) !== 1) { fwrite(STDERR, "no place\n"); exit(1); }
$b = $a . <<<'X'
        static $calls = null;
        if ($calls === null) {
            $calls = new \ArrayObject();
            register_shutdown_function(static function () use ($calls): void {
                $o = $calls->getArrayCopy(); arsort($o); $t = '';
                foreach ($o as $k => $v) $t .= "$v\t$k\n";
                file_put_contents(getenv('AUDIT_LOG') . '.' . getmypid(), $t);
            });
        }
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 5); $key = '';
        foreach (array_slice($trace, 1, 3) as $frame) $key .= basename($frame['file'] ?? '?', '.php') . '::' . ($frame['function'] ?? '') . ' < ';
        $calls[$key] = ($calls[$key] ?? 0) + 1;

X;
file_put_contents($f, str_replace($a, $b, $s));
