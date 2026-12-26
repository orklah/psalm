#!/usr/bin/env bash
# run.sh <repo> <sha>: installs the project without running its scripts or plugins, runs the base and the head of sides.txt on it, fills out/$ID/.
set -uo pipefail
repo=$1 sha=$2 out=$PWD/out/$ID; mkdir -p "$out" project
declare -A rc secs rss state=([base]=not-run [head]=not-run) alias=([base]= [head]=); retry=
st() { jq -n --arg r "$repo" --arg s "$sha" --arg status "$1" --arg deps "${deps:-none}" --arg root "${root:-}" --arg retry "$retry" --argjson limit "${limit:-0}" \
  --argjson base "$(side base)" --argjson head "$(side head)" '$ARGS.named' > "$out/status.json"; }
side() { jq -nc --arg state "${state[$1]}" --argjson exit "${rc[$1]:-null}" --argjson seconds "${secs[$1]:-null}" --argjson rss "${rss[$1]:-null}" --arg alias "${alias[$1]}" '$ARGS.named'; }
o() { jq -r --arg i "$ID" ".[\$i].$1 // empty" overrides.json; }
for s in base head; do git -C psalm-$s checkout -q .; done
git -C project init -q; git -C project remote add origin "https://github.com/$repo"
for i in 1 2 3; do git -C project fetch -q --depth 1 origin "$sha" && break; sleep 5; done
git -C project -c advice.detachedHead=false checkout -q FETCH_HEAD || { st checkout-failed; exit 0; }
root=$(o root) ignore=$(o 'ignore[]?') pre=$(o pre) once=$(o once) threads=$(o threads) limit=$(o limit)
limit=${limit:-1500}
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
# run <side> <name of the output>: the kernel kills Psalm before the runner when the memory is full
run() {
  local s=$1 n=$2 t=$SECONDS e=0; rm -f ../report.json
  (echo 1000 > /proc/self/oom_score_adj; export PSALM_ALLOW_XDEBUG=1; exec /usr/bin/time -f '%M' -o ../psalm.time timeout -k 30 "$limit" php -d memory_limit=-1 -d opcache.enable_cli=1 -d opcache.jit=0 "../psalm-$s/psalm" --root="$PWD" -c psalm-l6.xml \
    --no-cache --no-progress --memory-limit=14G "${extra[@]}" --output-format=compact --report=../report.json --report-show-info=false > ../psalm.log 2> ../psalm.stderr < /dev/null) || e=$?
  if [ -s ../report.json ] && { [ $e = 0 ] || [ $e = 2 ]; } && (cd .. && php -d memory_limit=-1 compact.php report.json "$out/$n.tsv"); then state[$n]=ok; else state[$n]=failed; fi
  rc[$n]=$e secs[$n]=$((SECONDS - t)) rss[$n]=$(($(tail -n 1 ../psalm.time) / 1024))
  tail -c 20000 ../psalm.stderr > "$out/$n.stderr.txt"; tail -c 3000 ../psalm.log > "$out/$n.stdout.txt"
  # class-alias-string-property-read hides the whole project: the literal class names are un-aliased first
  if [ "${state[$n]}" = failed ] && [ -z "${alias[$s]}" ] && grep -q 'Could not get class storage' ../psalm.stderr ../psalm.log; then
    cp "$out/$n.stderr.txt" "$out/$n.stderr-1.txt"; if php ../alias.patch.php "../psalm-$s"; then alias[$s]=patched; run "$s" "$n"; return; fi
  fi
}
for try in 1 2; do
  run base base; run head head
  # The files that the project's autoloader runs at once fail: both sides again, without them.
  again=
  for s in base head; do
    if [ "$try" = 1 ] && [ "${state[$s]}" = failed ] && [ -n "${vd:-}" ] && [ "${rc[$s]}" != 124 ] && [ "${rc[$s]}" != 137 ] \
      && grep -qE 'project/.*(autoload_real|autoload_static|vendor/)' "$out/$s.stderr.txt" "$out/$s.stdout.txt" && ! grep -q 'Psalm/Internal/Analyzer' "$out/$s.stderr.txt"; then again=1; fi
  done
  [ -n "$again" ] || break
  for s in base head; do cp "$out/$s.stderr.txt" "$out/$s.stderr-1.txt"; done
  php ../nofiles.php static "$vd" && retry=autoload-files || break
done
# What two runs of the base say differently is noise.
if [ "${state[base]}${state[head]}" = okok ] && [ "${secs[base]}" -lt 300 ] && ! cmp -s "$out/base.tsv" "$out/head.tsv"; then
  run base base2; { diff <(sort "$out/base.tsv") <(sort "$out/base2.tsv") | grep '^[<>]' || true; } > "$out/noise.txt"; rm -f "$out"/base2.*
fi
cd ..; st done; for f in "$out"/*.tsv; do [ ! -f "$f" ] || xz -T0 -f "$f"; done
