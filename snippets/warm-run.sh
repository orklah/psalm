#!/usr/bin/env bash
# warm-run.sh <corpus.json> <project> <base psalm dir> <head psalm dir> <out dir>
# Psalm with its cache on, base and head alternately: one cold run that fills each side's cache, three warm runs
# with nothing changed, then two warm runs after a comment is appended to one analysed file. Writes runs.jsonl.
set -euo pipefail
CORPUS=$1 NAME=$2 BASE=$3 HEAD=$4 OUT=$5
PERF="$BASE/bin/perf/perf.php"
PROJ="$RUNNER_TEMP/proj/$NAME"
mkdir -p "$OUT" "$PROJ"
export PSALM_ALLOW_XDEBUG=1 COMPOSER_NO_INTERACTION=1

field() { jq -r --arg p "$NAME" ".projects[\$p].$1 // empty" "$CORPUS"; }
repo=$(field repo) ref=$(field ref) tag=$(field tag)
git -C "$PROJ" init -q
git -C "$PROJ" remote add origin "$repo"
git -C "$PROJ" fetch -q --depth 1 origin "$ref"
git -C "$PROJ" -c advice.detachedHead=false checkout -q FETCH_HEAD
(cd "$PROJ" && COMPOSER_ROOT_VERSION="${tag#v}" composer update --no-dev --no-scripts --no-plugins \
    --ignore-platform-reqs --no-interaction --no-progress) > "$OUT/install.log" 2>&1

flag=''
if grep -q loadLibraryPlugins "$BASE/config.xsd" && grep -q loadLibraryPlugins "$HEAD/config.xsd"; then
    flag=--no-library-plugins
fi
php "$PERF" config --corpus "$CORPUS" --project "$NAME" $flag > "$PROJ/psalm-perf.xml"
for side in base head; do
    rm -rf "$RUNNER_TEMP/cache-$side"
    mkdir -p "$RUNNER_TEMP/cache-$side"
    sed "0,/<psalm\b/s#<psalm\b#<psalm cacheDirectory=\"$RUNNER_TEMP/cache-$side\"#" "$PROJ/psalm-perf.xml" > "$PROJ/psalm-$side.xml"
    grep -c "cacheDirectory=\"$RUNNER_TEMP/cache-$side\"" "$PROJ/psalm-$side.xml"
done

PHP_FLAGS=(-d memory_limit=-1)
while IFS= read -r s; do PHP_FLAGS+=(-d "$s"); done < <(jq -r '.php_ini | to_entries[] | "\(.key)=\(.value)"' "$CORPUS")

# run <side> <label>: one Psalm run with the cache, recorded as a line of runs.jsonl.
run() {
    local side=$1 label=$2 dir=$BASE rc=0 start end log="$OUT/$1-$2.log" t="$OUT/$1-$2.time"
    [ "$side" = head ] && dir=$HEAD
    start=$(php -r 'echo microtime(true);')
    (cd "$PROJ" && /usr/bin/time -v -o "$t" php "${PHP_FLAGS[@]}" "$dir/psalm" --root="$PROJ" -c "$PROJ/psalm-$side.xml" \
        --no-progress --ignore-baseline --threads=1 --output-format=compact --memory-limit=12G) > "$log" 2>&1 || rc=$?
    end=$(php -r 'echo microtime(true);')
    local cpu rss mb kb
    cpu=$(awk -F': ' '/User time|System time/ {s += $2} END {printf "%.2f", s}' "$t")
    rss=$(awk -F': ' '/Maximum resident set size/ {print $2; exit}' "$t")
    mb=$({ grep -aE 'Checks took .* seconds and used .*MB of memory' "$log" || true; } | tail -n 1 \
        | sed -E 's/.*used ([0-9.,]+)MB.*/\1/' | tr -d ',')
    kb=$(du -sk "$RUNNER_TEMP/cache-$side" | cut -f1)
    jq -nc --arg side "$side" --arg label "$label" --argjson rc "$rc" \
        --argjson wall "$(awk -v a="$start" -v b="$end" 'BEGIN {printf "%.2f", b - a}')" \
        --argjson cpu "${cpu:-null}" --argjson rss "${rss:-null}" --argjson mb "${mb:-null}" --argjson cache_kb "$kb" \
        '{side: $side, label: $label, rc: $rc, wall: $wall, cpu: $cpu, max_rss_kb: $rss, psalm_mb: $mb, cache_kb: $cache_kb}' \
        | tee -a "$OUT/runs.jsonl"
}

run base cold
run head cold
for i in 1 2 3; do run base "warm$i"; run head "warm$i"; done

# One analysed file changes: Psalm re-scans and re-analyses it and what depends on it.
file=$(cd "$PROJ" && git ls-files '*.php' | grep -v /Tests/ | grep -m1 -E "$(jq -r --arg p "$NAME" '.projects[$p].psalm.dirs[0] | gsub("\\*"; ".*")' "$CORPUS")/") || true
echo "changed file: $file" | tee "$OUT/changed-file.txt"
for i in 1 2; do
    printf '\n// warm-run %s\n' "$i" >> "$PROJ/$file"
    run base "changed$i"
    run head "changed$i"
done
