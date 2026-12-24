#!/usr/bin/env bash
# run.sh <repo> <sha>: installs the project without running its scripts or plugins, runs Psalm, fills out/.
set -uo pipefail
repo=$1 sha=$2; mkdir -p out project
st() { jq -n --arg r "$repo" --arg s "$sha" --arg p "$(git -C psalm rev-parse HEAD)" --arg status "$1" --arg deps "${deps:-none}" --argjson exit "${rc:-null}" --argjson seconds "${secs:-0}" '$ARGS.named' > out/status.json; cat out/status.json; }
git -C project init -q; git -C project remote add origin "https://github.com/$repo"
for i in 1 2 3; do git -C project fetch -q --depth 1 origin "$sha" && break; sleep 5; done
git -C project -c advice.detachedHead=false checkout -q FETCH_HEAD || { st checkout-failed; exit 0; }
o() { jq -r --arg i "${ID:0:3}" ".[\$i].$1 // empty" overrides.json; }
[ -z "$(o patch)" ] || php alias.patch.php psalm || exit 1
root=$(o root) debug=$(o debug) ignore=$(o 'ignore[]?')
# The application is in a subdirectory: analyse it as the project.
if [ -n "$root" ]; then mv project full && mv "full/$root" project; fi
cd project
if [ -f composer.json ]; then
  f=(--no-dev --no-scripts --no-plugins --ignore-platform-reqs --no-interaction --no-progress)
  deps=failed
  if [ -f composer.lock ] && timeout 600 composer install "${f[@]}" > ../out/install.log 2>&1; then deps=lock
  else
    jq 'del(."require-dev")' composer.json > c.tmp && mv c.tmp composer.json; rm -f composer.lock
    COMPOSER_ROOT_VERSION=dev-main timeout 600 composer update "${f[@]}" >> ../out/install.log 2>&1 && deps=update
  fi
  # Dependencies that cannot be installed: the project's own classes only.
  if [ ! -f vendor/autoload.php ]; then
    jq 'del(.require, ."require-dev")' composer.json > c.tmp && mv c.tmp composer.json; rm -f composer.lock
    composer dump-autoload --no-scripts --no-plugins --no-interaction --ignore-platform-reqs >> ../out/install.log 2>&1 && deps=autoloader-only
  fi
fi
php ../config.php "$PWD" $ignore; [ -z "$(cd .. && o once)" ] || sed -i 's/<psalm /<psalm respectIncludeOnce="true" /' psalm-l6.xml; cp psalm-l6.xml ../out/
start=$SECONDS; rc=0; limit=5400; extra=()
threads=$(cd .. && o threads); if [ -n "$threads" ]; then extra=(--threads="$threads"); sudo fallocate -l 12G /mnt/swap2 && sudo chmod 600 /mnt/swap2 && sudo mkswap /mnt/swap2 && sudo swapon /mnt/swap2; free -g; fi
# Which file never ends: one process, names printed.
if [ -n "$debug" ]; then limit=2400; extra=(--threads=1 --debug-by-line); fi
PSALM_ALLOW_XDEBUG=1 timeout -k 30 "$limit" php -d memory_limit=-1 -d opcache.enable_cli=1 -d opcache.jit=0 ../psalm/psalm --root="$PWD" -c psalm-l6.xml --no-cache --no-progress --memory-limit=14G \
  "${extra[@]}" --output-format=compact --report=../report.json --report-show-info=false > ../psalm.log 2> ../psalm.stderr < /dev/null || rc=$?
secs=$((SECONDS - start)); cd ..
tail -c 20000 psalm.stderr > out/stderr.txt; [ -z "$debug" ] || { tail -c 200000 psalm.log > out/debug-tail.txt; grep -aE "^(Analyzing|Getting|Scanning|Deep)" psalm.log | tail -n 5; }
tail -c 5000 psalm.log > out/stdout-tail.txt
if [ -s report.json ] && { [ $rc = 0 ] || [ $rc = 2 ]; }; then php -d memory_limit=-1 compact.php report.json out/issues.tsv && st ok; else st psalm-failed; tail -n 25 psalm.stderr; fi
[ ! -f out/issues.tsv ] || xz -T0 out/issues.tsv
(cd project && find . -name .git -prune -o -type f \( -name '*.php' -o -name '*.inc' -o -name '*.phtml' -o -name '*.phpstub' -o -name composer.json \) -size -2000k -print0 | tar --null -T - -cf - | xz -T0 -3 > ../out/src.tar.xz)
ls -la out
