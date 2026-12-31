<?php

declare(strict_types=1);

// Makes src/Psalm/Internal/Parser/Php{7,8}.php from the parsers of nikic/php-parser: the same grammars and the same
// nodes, with the semantic actions written in the loop of the parser instead of a closure for each of them.
//
//     php bin/parser/generate.php && vendor/bin/phpunit tests/Internal/Parser

$root = dirname(__DIR__, 2);

foreach ([7, 8] as $version) {
    $source = (string) file_get_contents("$root/vendor/nikic/php-parser/lib/PhpParser/Parser/Php$version.php");
    require_once "$root/vendor/autoload.php";

    $start = strpos($source, '    protected function initReduceCallbacks(): void {');
    $class_start = strpos($source, "class Php$version extends");
    if ($start === false || $class_start === false) {
        throw new RuntimeException('Unknown parser');
    }

    $tables = substr($source, $class_start, $start - $class_start);
    $tables = substr($tables, (int) strpos($tables, '{') + 2);

    $read = static function (string $table) use ($tables): array {
        if (!preg_match('/protected array \$' . $table . ' = array\((.*?)\n    \);/s', $tables, $match)) {
            throw new RuntimeException("No $table");
        }

        return array_map(intval(...), array_filter(
            array_map(trim(...), explode(',', $match[1])),
            static fn(string $item): bool => $item !== '',
        ));
    };
    $lengths = $read('ruleToLength');

    preg_match_all(
        '/^            (\d+) => (null|static function \(\$self, \$stackPos\) \{\n(.*?)\n            \}),\n/ms',
        substr($source, $start),
        $matches,
        PREG_SET_ORDER,
    );
    if (count($matches) !== count($lengths)) {
        throw new RuntimeException(count($matches) . ' actions for ' . count($lengths) . ' rules');
    }

    $indent = '                        ';
    $unit_rules = [];
    $cases = [];
    foreach ($matches as $match) {
        $rule = (int) $match[1];
        $length = $lengths[$rule];
        if ($rule === 0) {
            continue;
        }

        $lines = [];
        if ($match[2] === 'null') {
            if ($length === 1) {
                $unit_rules[] = $rule;

                continue;
            }

            if ($length > 1) {
                $lines[] = '$semValue = $semStack[$stackPos - ' . ($length - 1) . '];';
            }
        } else {
            $lines[] = transformAction($match[3], $rule);
        }

        if ($length === 0) {
            $lines[] = '$semStack[++$stackPos] = $semValue;';
            $lines[] = '$startStack[$stackPos] = $tokenPos;';
            $lines[] = '$endStack[$stackPos] = $endStack[$stackPos - 1];';
        } elseif ($length === 1) {
            $lines[] = '$semStack[$stackPos] = $semValue;';
        } else {
            $lines[] = '$end = $endStack[$stackPos];';
            $lines[] = '$stackPos -= ' . ($length - 1) . ';';
            if ($match[2] !== 'null') {
                $lines[] = '$semStack[$stackPos] = $semValue;';
            }

            $lines[] = '$endStack[$stackPos] = $end;';
        }

        $cases[implode("\n", $lines)][] = $rule;
    }

    $code = '';
    foreach ($cases as $body => $rules) {
        foreach ($rules as $rule) {
            $code .= "{$indent}case $rule:\n";
        }

        $code .= implode("\n", array_map(
            static fn(string $line): string => $line === '' ? '' : "$indent    " . $line,
            explode("\n", $body . "\nbreak;"),
        )) . "\n\n";
    }

    $code .= $indent . 'case ' . implode(":\n{$indent}case ", $unit_rules) . ":\n$indent    break;\n\n";
    $units = implode(', ', array_map(static fn(int $rule): string => "$rule => true", $unit_rules));

    $template = (string) file_get_contents(__DIR__ . '/Parser.template');
    file_put_contents("$root/src/Psalm/Internal/Parser/Php$version.php", strtr($template, [
        '__VERSION__' => (string) $version,
        '__TABLES__' => rtrim($tables),
        '__UNIT_RULES__' => $units,
        '__CASES__' => rtrim($code),
    ]));
}

function transformAction(string $action, int $rule): string
{
    $action = (string) preg_replace_callback(
        '/\$stackPos-\((\d+)-(\d+)\)/',
        static function (array $match): string {
            $offset = (int) $match[1] - (int) $match[2];

            return $offset === 0 ? '$stackPos' : "\$stackPos - $offset";
        },
        $action,
    );
    $action = strtr($action, [
        '$self->semValue' => '$semValue',
        '$self->semStack' => '$semStack',
        '$self->tokenStartStack' => '$startStack',
        '$self->tokenEndStack' => '$endStack',
        '$self->errorState' => '$errorState',
        '$self->tokenPos' => '$tokenPos',
    ]);
    $action = (string) preg_replace_callback(
        '/\$self->getAttributes\((\$startStack\[[^\]]+\]),\s*(\$endStack\[[^\]]+\])\)/',
        static fn(array $match): string => "[
    'startLine' => (\$startToken = \$tokens[\$startPos = $match[1]])->line,
    'startTokenPos' => \$startPos,
    'startFilePos' => \$startToken->pos,
    'endLine' => (\$endToken = \$tokens[(\$endPos = $match[2]) + 1])->line,
    'endTokenPos' => \$endPos,
    'endFilePos' => \$endToken->pos - 1,
]",
        $action,
        -1,
        $count,
    );
    if (str_contains($action, '$self->getAttributes(')) {
        throw new RuntimeException("Unknown attributes in the rule $rule");
    }

    $action = str_replace('$self->', '$this->', $action);
    // `;;` and the indentation of the grammar
    $lines = [];
    foreach (explode("\n", $action) as $line) {
        $lines[] = rtrim((string) preg_replace('/^(?: {12}| {9,17}(?=\S))/', '', $line));
    }

    $action = trim(implode("\n", $lines));
    $action = (string) preg_replace('/;;+$/m', ';', $action);
    $action = (string) preg_replace('/\};$/m', '}', $action);

    // the helpers taking a position in the stacks read it in the properties
    if (preg_match('/\$this->(?:check\w+|createExitExpr|inlineHtmlHasLeadingNewline)\([^;]*\$stackPos(?! - \d+\]|\])/', $action)) {
        $action = "\$this->tokenStartStack = \$startStack;\n\$this->tokenEndStack = \$endStack;\n$action";
    }

    if (str_contains($action, 'handleHaltCompiler')) {
        $action = "\$this->tokenPos = \$tokenPos;\n$action\n\$tokenPos = \$this->tokenPos;";
    }

    return $action;
}
