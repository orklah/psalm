#!/usr/bin/env bash
# ab.sh <threads> <limit seconds> <order of variants...>: one run after the other on project/, places compared with the first run of each taint mode
set -uo pipefail
threads=$1 limit=$2; shift 2; mkdir -p out; i=0
all_threads=$threads; for v in "$@"; do threads=$all_threads; case $v in *@*) threads=${v#*@}; v=${v%@*};; esac; i=$((i + 1)); t=on; case $v in *-off) t=off;; esac; d=psalm-${v%-off}
  rc=0; rm -f report.json
  (cd project; exec /usr/bin/time -f '%e %U %M' -o ../time timeout -k 30 "$limit" php -d memory_limit=-1 -d opcache.enable_cli=1 -d opcache.jit=0 "../$d/psalm" --root="$PWD" -c "psalm-$t.xml" --no-cache --memory-limit=14G --threads="$threads" \
    --output-format=compact --no-progress --report=../report.json --report-show-info=false > ../log 2> ../stderr < /dev/null) || rc=$?
  : > cnt; f=out/$i-$v.txt; php -d memory_limit=-1 h/places.php report.json > "$f" 2> cnt || { tail -n 5 stderr log | cut -c1-600; }
  echo "RESULT $i $v@$threads exit $rc: wall cpu rss_kb = $(tail -n 1 time) | $(cat cnt) | $(grep -ahoE '(Scan|Analysis|resolution) took [0-9.,]+' stderr log | sort -u | tr '\n' ' ')" | tee -a out/results.txt
  [ -s "$f" ] || continue
  eval "b=\${first_$t:-}"; if [ -z "$b" ]; then eval "first_$t=\$f"; else echo "against $b: lost $(comm -23 <(sort -u "$b") <(sort -u "$f") | wc -l) new $(comm -13 <(sort -u "$b") <(sort -u "$f") | wc -l)" | tee -a out/results.txt; diff <(sort -u "$b") <(sort -u "$f") | grep '^[<>]' | head -n 12; fi
done
exit 0
