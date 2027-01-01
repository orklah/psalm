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
extra=(); [ -z "$threads" ] || extra=(--threads="$threads")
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
analyse before
if [ "${state[before]}" = failed ] && [ "${rc[before]}" != 124 ] && [ "${rc[before]}" != 137 ] && grep -qE 'project/.*(autoload_real|autoload_static|vendor/)' "$out"/before.std*.txt && ! grep -q 'Psalm/Internal/Analyzer' "$out/before.stderr.txt"; then
  cp "$out/before.stderr.txt" "$out/before.stderr-1.txt"; php ../nofiles.php static "$vd" && retry=autoload-files && analyse before
fi
link before
t=$SECONDS e=0; base ../psalm/psalter --no-diff --issues="${ISSUES:-all}" > ../psalter.log 2> ../psalter.stderr || e=$?
rc[psalter]=$e secs[psalter]=$((SECONDS - t)) state[psalter]=$([ $e = 0 ] || [ $e = 2 ] && echo ok || echo failed)
tail -c 20000 ../psalter.stderr > "$out/psalter.stderr.txt"; tail -c 6000 ../psalter.log > "$out/psalter.stdout.txt"
g diff --name-only > ../changed.txt; files=$(wc -l < ../changed.txt); g diff > "$out/psalter.diff"
if [ "$files" -gt 0 ]; then
  # a file that did not compile before doesn't count
  tr '\n' '\0' < ../changed.txt | xargs -0 -P 4 -I{} bash -c 'm=$(php -d display_errors=1 -d error_reporting=1 -l "$1" 2>&1) || { git show "HEAD:./$1" > "/tmp/l$$.php"; php -l "/tmp/l$$.php" > /dev/null 2>&1 && printf "%s\t%s\n" "$1" "$(tr "\n" " " <<< "$m")"; rm -f "/tmp/l$$.php"; true; }' _ {} > "$out/lint.tsv"
  lint=$(wc -l < "$out/lint.tsv")
  link after; comm -13 "$out/link-before.tsv" "$out/link-after.tsv" > "$out/link-new.tsv"
  analyse after
fi
cd ..; st done; xz -T0 -f "$out/psalter.diff"; for f in "$out"/{before,after}.tsv; do [ ! -f "$f" ] || xz -T0 -f "$f"; done
