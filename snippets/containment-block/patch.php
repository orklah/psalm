<?php

// patch.php <Type.php>: logs each time the containment block of Type::intersectUnions() answers yes, and counts the rest

$code = file_get_contents($argv[1]);
$replacements = [
    "the narrowest type\n            if (!\$intersection_performed) {\n"
        => "the narrowest type\n            \$containment_reached = !\$intersection_performed;\n            if (!\$intersection_performed) {\n",
    "        if (\$combined_type === null) {\n            return null;\n" => <<<'PHP'
        if ($containment_reached ?? false) {
            \Psalm\ContainmentBlockLog::add(
                $combined_type?->getId() === $type_1->getId(),
                $combined_type?->getId() === $type_2->getId(),
                $type_1,
                $type_2,
                $allow_interface_equality,
                $allow_float_int_equality,
            );
        }

PHP . "        if (\$combined_type === null) {\n            return null;\n",
];

foreach ($replacements as $search => $replacement) {
    if (substr_count($code, $search) !== 1) {
        fwrite(STDERR, "anchor not found once\n");
        exit(1);
    }

    $code = str_replace($search, $replacement, $code);
}

$code .= <<<'PHP'

final class ContainmentBlockLog
{
    /** @var array<string, int> */
    private static array $counts = [];
    private static int $pid = 0;

    public static function add(bool $in_2, bool $in_1, Union $type_1, Union $type_2, bool $interface, bool $float): void
    {
        $dir = getenv('CONTAINMENT_LOG');

        if (self::$pid !== getmypid()) {
            self::$pid = getmypid();
            self::$counts = [];
            register_shutdown_function(static function () use ($dir): void {
                file_put_contents($dir . '/counts-' . getmypid() . '-' . uniqid() . '.json', json_encode(self::$counts));
            });
        }

        $outcome = $in_2 ? ($in_1 ? 'both' : '1in2') : ($in_1 ? '2in1' : 'neither');
        self::$counts[$outcome] = (self::$counts[$outcome] ?? 0) + 1;

        if ($outcome !== 'neither') {
            $frames = [];

            foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 14) as $frame) {
                if (!str_ends_with($frame['class'] ?? '', '\Type') && !str_contains($frame['class'] ?? '', 'ContainmentBlock')) {
                    $frames[] = basename($frame['file'] ?? '') . ':' . ($frame['line'] ?? 0) . ' ' . $frame['function'];
                }
            }

            $analysed = '';

            foreach (debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT) as $frame) {
                foreach ([$frame['object'] ?? null, ...($frame['args'] ?? [])] as $value) {
                    if (!str_contains($analysed, 'line') && $value instanceof \PhpParser\Node) {
                        $analysed .= ' line ' . $value->getStartLine();
                    } elseif (!str_contains($analysed, 'file') && $value instanceof \Psalm\StatementsSource) {
                        $analysed .= ' file ' . $value->getFilePath();
                    }
                }
            }

            file_put_contents($dir . '/yes.log', $outcome . "\t" . $analysed . "\t" . $type_1->getId() . "\t" . $type_2->getId() . "\t"
                . (int) $interface . (int) $float . "\t" . implode(' < ', array_slice($frames, 0, 3)) . "\n", FILE_APPEND);
        }
    }
}

PHP;

file_put_contents($argv[1], $code);
