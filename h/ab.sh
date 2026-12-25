#!/usr/bin/env bash
# one run of each side, side by side: the reports are compared field by field
set -uo pipefail
mkdir -p out; cd project
run() { PSALM_ALLOW_XDEBUG=1 timeout 1500 php -d memory_limit=-1 -d opcache.enable_cli=1 -d opcache.jit=0 "../$1/psalm" --root="$PWD" -c psalm-on.xml --no-cache --threads=1 --memory-limit=14G --output-format=compact --report="../out/$2.json" --report-show-info=false > /dev/null 2>&1 < /dev/null; }
run base base & run fix fix & wait
php ../h/cmp.php ../out/base.json ../out/fix.json | tee ../out/cmp.txt; rm -f ../out/*.json
