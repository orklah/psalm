#!/usr/bin/env bash
# order.sh <id> <repo> <sha>: taints of master and of the fix with one process, files in both orders
set -uo pipefail
id=$1 r=$2 s=$3 out=$PWD/out/$1; mkdir -p "$out"; rm -rf project
git init -q project && git -C project fetch -q --depth 1 "https://github.com/$r" "$s" && git -C project -c advice.detachedHead=false checkout -q FETCH_HEAD || { echo "SUMMARY $id $r no-checkout"; exit 0; }
( cd project; [ -f composer.json ] || exit 0
  f=(--no-dev --no-scripts --no-plugins --ignore-platform-reqs --no-interaction --no-progress)
  { [ -f composer.lock ] && timeout 300 composer install -q "${f[@]}"; } || { jq 'del(."require-dev")' composer.json > c.tmp; mv c.tmp composer.json; rm -f composer.lock; COMPOSER_ROOT_VERSION=dev-main timeout 300 composer update -q "${f[@]}"; } ) > /dev/null 2>&1
php h/config.php "$PWD/project"
for v in ${VARIANTS:-base base-rev fix fix-rev fix-log}; do
  rm -f report.json; t0=$(date +%s)
  (cd project; ORDER_LOG="$out/replaced.tsv" timeout "${LIMIT:-900}" php -d memory_limit=-1 -d opcache.enable_cli=1 -d opcache.jit=0 "../psalm-$v/psalm" --root="$PWD" -c psalm-l6.xml --no-cache --memory-limit=14G --threads="${THREADS:-1}" --output-format=compact --no-progress --report=../report.json --report-show-info=false > "$out/$v.log" 2>&1 < /dev/null)
  rc=$?; php h/places.php report.json 2> cnt | grep Tainted > "$out/$v.txt"; echo "$id $v exit $rc $(( $(date +%s) - t0 ))s $(wc -l < "$out/$v.txt") taint places"; tail -c 300 "$out/$v.log" > "$out/$v.tail"; rm "$out/$v.log"
done
d() { diff "$out/$1.txt" "$out/$2.txt" | grep -c "^$3"; }
echo "SUMMARY $id $r base $(wc -l < "$out/base.txt") base-rev -$(d base base-rev '<') +$(d base base-rev '>') | fix/base -$(d base fix '<') +$(d base fix '>') | fix-rev/fix -$(d fix fix-rev '<') +$(d fix fix-rev '>') | replaced $(cut -f1 "$out/replaced.tsv" 2>/dev/null | sort | uniq -c | tr -s ' \n' ' ')"
[ ! -f "$out/replaced.tsv" ] || { sort "$out/replaced.tsv" | uniq -c | sort -rn | head -n 3000 > "$out/r"; mv "$out/r" "$out/replaced.tsv"; }
