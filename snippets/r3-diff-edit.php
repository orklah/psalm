<?php

// Usage: php r3-diff-edit.php <file> <method>
// Inserts a statement on a new line at the start of the body of <method>, which shifts the lines below it.

[, $file, $method] = $argv;
$code = file_get_contents($file);
$tokens = token_get_all($code);
$offset = 0;
$found = false;
foreach ($tokens as $i => $token) {
    $text = is_array($token) ? $token[1] : $token;
    if (!$found && is_array($token) && $token[0] === T_FUNCTION) {
        for ($j = $i + 1; isset($tokens[$j]); $j++) {
            if (is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                continue;
            }
            $found = is_array($tokens[$j]) && $tokens[$j][0] === T_STRING && $tokens[$j][1] === $method;
            break;
        }
        if ($found) {
            $pos = $offset + strlen($text);
            for ($j = $i + 1; isset($tokens[$j]); $j++) {
                $t = is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];
                if ($t === ';') {
                    fwrite(STDERR, "$method has no body\n");
                    exit(1);
                }
                $pos += strlen($t);
                if ($t === '{') {
                    file_put_contents($file, substr($code, 0, $pos) . "\n\\strlen('r3');" . substr($code, $pos));
                    exit(0);
                }
            }
        }
    }
    $offset += strlen($text);
}
fwrite(STDERR, "$method not found in $file\n");
exit(1);
