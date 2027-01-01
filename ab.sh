#!/usr/bin/env bash
# run.sh <repo> <sha>: installs the project without running its scripts or plugins, runs Psalm, then psalter --issues=all, then Psalm again, fills out/$ID/.
set -uo pipefail
repo=$1 sha=$2 out=$PWD/out/$ID; mkdir -p "$out" project
declare -A rc secs state; retry= lint=0 files=0
st() { jq -n --arg r "$repo" --arg s "$sha" --arg status "$1" --arg deps "${deps:-none}" --arg root "${root:-}" --arg retry "$retry" --argjson lint "$lint" --argjson files "$files" \
  --argjson before "$(side before)" --argjson psalter "$(side psalter)" --argjson after "$(side after)" '$ARGS.named' > "$out/status.json"; }
side() { jq -nc --arg state "${state[$1]:-not-run}" --argjson exit "${rc[$1]:-null}" --argjson seconds "${secs[$1]:-null}" '$ARGS.named'; }
o() { jq -r --arg i "$ID" ".[\$i].$1 // empty" overrides.json; }
git -C project init -q; git -C project remote add origin "https://github.com/$repo"
for i in 1 2 3; do git -C project fetch -q --depth 1 origin "$sha" && break; sleep 5; done
git -C project -c advice.detachedHead=false checkout -q FETCH_HEAD || { st checkout-failed; exit 0; }
root=$(o root) ignore=$(o 'ignore[]?') pre=$(o pre) once=$(o once) threads=$(o threads) limit=$(o limit)
limit=${limit:-1500}; [ "$limit" -le 2400 ] || limit=2400
# No composer.json at the top, and a single one below that covers most of the PHP files: that directory is the application.
if [ -z "$root" ] && [ ! -f project/composer.json ]; then
  mapfile -t c < <(cd project && find . -mindepth 2 -maxdepth 4 -name composer.json -not -path '*/vendor/*' -not -path '*/node_modules/*' -not -path '*/tests/*' | sed 's|^\./||; s|/composer.json$||')
  if [ "${#c[@]}" = 1 ]; then
    n() { find "$1" -name '*.php' -not -path '*/vendor/*' | wc -l; }
    [ $(($(n "project/${c[0]}") * 10)) -lt $(($(n project) * 7)) ] || root=${c[0]}
  fi
fi
# The application is in a subdirectory: analyse it as the project.
if [ -n "$root" ]; then mv project full && mv "full/$root" project; fi
cd project
if [ -f composer.json ]; then
  f=(--no-dev --no-scripts --no-plugins --ignore-platform-reqs --no-interaction --no-progress)
  deps=failed vd=$(jq -r '.config."vendor-dir" // "vendor"' composer.json)
  if [ -f composer.lock ] && timeout 600 composer install "${f[@]}" > "$out/install.log" 2>&1; then deps=lock
  else
    jq 'del(."require-dev")' composer.json > c.tmp && mv c.tmp composer.json; rm -f composer.lock
    COMPOSER_ROOT_VERSION=dev-main timeout 600 composer update "${f[@]}" >> "$out/install.log" 2>&1 && deps=update
  fi
  # Dependencies that cannot be installed: the project's own classes only.
  if [ ! -f "$vd/autoload.php" ]; then
    php ../nofiles.php json; rm -f composer.lock
    composer dump-autoload --no-scripts --no-plugins --no-interaction --ignore-platform-reqs >> "$out/install.log" 2>&1 && deps=autoloader-only
  fi
fi
[ -z "$pre" ] || bash -c "$pre"
# shellcheck disable=SC2086
php ../config.php "$PWD" $ignore; [ -z "$once" ] || sed -i 's/<psalm /<psalm respectIncludeOnce="true" /' psalm-l6.xml
extra=(); [ -z "$threads" ] || extra=(--threads="$threads"); [ "$threads" != auto ] || extra=()
vd=${vd:-vendor}
# The state psalter starts from, line endings left alone.
rm -rf .git; git init -q; echo '* -text' > .git/info/attributes; g() { git -c core.autocrlf=false -c core.quotepath=off -c user.name=ci -c user.email=ci@localhost -c gc.auto=0 "$@"; }
g add -A -f -- . ":(exclude)$vd" ":(exclude)node_modules"; g commit -qm before
base() { (echo 1000 > /proc/self/oom_score_adj; export PSALM_ALLOW_XDEBUG=1; exec timeout -k 30 "$limit" php -d memory_limit=-1 -d opcache.enable_cli=1 -d opcache.jit=0 "$@" --root="$PWD" -c psalm-l6.xml --no-cache --no-progress --memory-limit=14G "${extra[@]}" < /dev/null); }
analyse() {
  local n=$1 t=$SECONDS e=0; rm -f ../report.json
  base ../psalm/psalm --output-format=compact --report=../report.json --report-show-info=false > ../psalm.log 2> ../psalm.stderr || e=$?
  if [ -s ../report.json ] && { [ $e = 0 ] || [ $e = 2 ]; } && (cd .. && php -d memory_limit=-1 compact.php report.json "$out/$n.tsv"); then state[$n]=ok; else state[$n]=failed; fi
  rc[$n]=$e secs[$n]=$((SECONDS - t)); tail -c 20000 ../psalm.stderr > "$out/$n.stderr.txt"; tail -c 3000 ../psalm.log > "$out/$n.stdout.txt"
}
link() { # the classes that PHP refuses to load
  php ../select.php "$PWD" "$vd" ../psalm ../select.json; local a=-; [ ! -f "$vd/autoload.php" ] || a=$PWD/$vd/autoload.php
  timeout -k 10 900 php ../link.php ../select.json "$a" "$out/link-$1.tsv" > ../link.log 2>&1 || { echo "link $1: exit $?"; tail -c 2000 ../link.log | tee "$out/link-$1.failed"; }
  sort -o "$out/link-$1.tsv" "$out/link-$1.tsv"
}
limit=3000; read -r bin threads _ <<< "$SIDE"; extra=(--threads="$threads"); [ "$threads" != auto ] || extra=()
( while sleep 5; do awk '/MemTotal/{t=$2}/MemAvailable/{a=$2}END{printf "%d\n",(t-a)/1024}' /proc/meminfo; done > "$out/mem" ) & m=$!
t=$SECONDS e=0
case $bin in
  psalm) base ../psalm/psalm --output-format=compact --report-show-info=false > "$out/log" 2> "$out/stderr" || e=$?;;
  *) d=psalm; [ "$bin" = base ] || d=psalm-fix; base "../$d/psalter" --no-diff --issues=all > "$out/log" 2> "$out/stderr" || e=$?;;
esac
kill $m
echo "| $ID | $SIDE threads | exit $e | $((SECONDS - t)) s | $(sort -n "$out/mem" | tail -1) MB used at most on the runner | $(grep -aoE 'used [0-9.,]+[MG]B of memory' "$out/log" | tail -1)" | tee -a "$GITHUB_STEP_SUMMARY"
g diff > "$out/diff"; wc -l "$out/diff"; xz -T0 "$out/diff"; tail -c 300 "$out/stderr"
