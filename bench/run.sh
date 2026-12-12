#!/bin/bash
# Alternates base and head over the same files, then optionally profiles head and compares the coverage.
set -u
H=$GITHUB_WORKSPACE/harness/bench; O=$GITHUB_WORKSPACE/out; mkdir -p "$O"
args=(--order-by=default --colors=never); [ -n "$FILTER" ] && args+=(--filter "$FILTER")
run() { # side prefix extra-phpunit-args -- php flags
    local side=$1 prefix=$2; shift 2
    local flags=$BASE_FLAGS; [ "$side" = head ] && flags=$HEAD_FLAGS
    for f in $FILES; do
        local n=${f//\//_}
        local t0=$(date +%s.%N)
        (cd "$GITHUB_WORKSPACE/$side" && php -d memory_limit=-1 $flags $PHPX vendor/bin/phpunit "$f" "${args[@]}" "${@//@N@/$n}" --log-junit "$O/$prefix.$n.xml" > "$O/$prefix.$n.log" 2>&1) \
            || { echo "!! exit $? : $side $f ($prefix)"; tail -n 40 "$O/$prefix.$n.log"; }
        echo "$prefix $side $f $(awk -v a="$t0" -v b="$(date +%s.%N)" 'BEGIN{printf "%.1f", b-a}') $(grep -h '^Time:' "$O/$prefix.$n.log" | tail -n 1)" >> "$O/wall.txt"
    done
}
PHPX="-d pcov.enabled=0"
for ((r = 1; r <= ROUNDS; r++)); do
    if ((r % 2)); then order="base head"; else order="head base"; fi
    for s in $order; do run $s "time.$s.$r"; done
done
php "$H/summary.php" "$O"
[ -f "$O/wall.txt" ] && { echo "== Wall seconds of each phpunit process, start-up included (round side file)"; cat "$O/wall.txt"; }
for s in base head; do fl=$BASE_FLAGS; [ $s = head ] && fl=$HEAD_FLAGS; php $fl -r 'echo "php ", PHP_VERSION, " opcache.enable_cli=", ini_get("opcache.enable_cli"), " jit=", ini_get("opcache.jit"), " loaded=", (int) extension_loaded("Zend OPcache"), " gc=", ini_get("zend.enable_gc"), " assertions=", ini_get("zend.assertions"), "\n";'; done
if [ "$PROFILE" = 1 ]; then
    mkdir -p "$O/ini" "$O/prof"
    echo "auto_prepend_file=$H/prepend.php" > "$O/ini/zz.ini"
    EXCIMER_DIR="$O/prof" PHP_INI_SCAN_DIR=":$O/ini" run head profile
    php -d memory_limit=-1 "$H/top.php" "$O/prof"
fi
if [ "$COVERAGE" = 1 ]; then
    for s in base head; do PHPX="-d pcov.enabled=1 -d pcov.directory=$GITHUB_WORKSPACE/$s/src"; run $s "cov.$s" --coverage-clover "$O/clover.$s.@N@.xml"; done
    php -d memory_limit=-1 "$H/coverage.php" "$O"
fi
exit 0
