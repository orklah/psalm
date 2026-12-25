#!/usr/bin/env bash
# ab.sh <rounds> <threads> <variants> [files...]: alternated runs of the variants (directories psalm-<v>) on project/
set -uo pipefail
rounds=$1 threads=$2 variants=$3; shift 3; mkdir -p out
order=$variants
for r in $(seq "$rounds"); do
  for v in $order; do
    for t in $TAINTS; do
    rc=0; rm -f report.json
    (cd project; exec /usr/bin/time -f '%e %U %M' -o ../time php -d memory_limit=-1 -d opcache.enable_cli=1 -d opcache.jit=0 "../psalm-$v/psalm" --root="$PWD" -c "psalm-$t.xml" --no-cache --memory-limit=14G --threads="$threads" \
      --output-format=compact --no-progress --report=../report.json --report-show-info=false "$@" > ../log 2> ../stderr < /dev/null) || rc=$?
    php h/places.php report.json > "out/$v-$t-$r.txt" 2> cnt || { tail -n 5 stderr log; }
    echo "RESULT round $r $v taints=$t exit $rc: wall cpu rss_kb = $(tail -n 1 time) | $(cat cnt) | $(grep -ahoE 'Analysis took [0-9.]+|resolution took [0-9.]+' stderr log | sort -u | tr '\n' ' ')"
    b="out/${variants%% *}-$t-1.txt"; cmp -s "$b" "out/$v-$t-$r.txt" || { echo "PLACES DIFFER from base"; diff "$b" "out/$v-$t-$r.txt" | head -n 15; }
    done
  done
  order=$(echo "$order" | tr ' ' '\n' | tac | tr '\n' ' ')
done
