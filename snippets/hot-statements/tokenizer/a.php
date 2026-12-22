<?php
/** @psalm-pure */
function normalize(string $sql): string {
    $digits = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '0'];
    $signs = ['-', '+'];
    $blanks = [' ', "\t", "\r", "\n"];
    $out = '';
    $char = '';
    $in_string = false;
    $quote = '';
    $in_number = false;
    $length = strlen($sql);
    for ($i = 0; $i < $length; $i++) {
        $previous = $char;
        $char = substr($sql, $i, 1);
        $next = substr($sql, $i + 1, 1);
        if ($in_string) {
            if ($char === $quote) {
                $in_string = false;
            }
        } elseif ($in_number) {
            if (!in_array($char, $digits, true)) {
                $in_number = false;
                $out .= $char;
            }
        } elseif ($char === "'") {
            $in_string = true;
            $quote = $char;
            $out .= ':string';
        } else {
            if (in_array($char, $digits, true)) {
                $in_number = true;
                $out .= ':number';
            } else {
                if (in_array($char, $signs, true) && in_array($next, $digits, true) && in_array($previous, $digits, true)) {
                    $in_number = true;
                    $out .= ':number';
                } else {
                    if (in_array($char, $signs, true) && in_array($next, $digits, true) && in_array($previous, $blanks, true)) {
                        $in_number = true;
                        $out .= ':number';
                    } else {
                        $out .= $char;
                    }
                }
            }
        }
    }
    return $out;
}
