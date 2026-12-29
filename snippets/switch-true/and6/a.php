<?php
function f(int $a, int $b): int {
    switch (true) {
        case $a === 0 && $b === 0:
        case $a === 1 && $b === 1:
        case $a === 2 && $b === 2:
        case $a === 3 && $b === 3:
        case $a === 4 && $b === 4:
        case $a === 5 && $b === 5:
            return 1;
    }

    return 0;
}
