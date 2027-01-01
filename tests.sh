#!/usr/bin/env bash
# tests.sh <repo> <sha>: runs the tests of the project, psalter on the code and the tests, then the tests again. Fills out/$ID/t-*.
set -uo pipefail
repo=$1 sha=$2 out=$PWD/out/$ID; mkdir -p "$out" project
git -C project init -q; git -C project remote add origin "https://github.com/$repo"
for i in 1 2 3; do git -C project fetch -q --depth 1 origin "$sha" && break; sleep 5; done
git -C project -c advice.detachedHead=false checkout -q FETCH_HEAD || exit 0
cd project; vd=$(jq -r '.config."vendor-dir" // "vendor"' composer.json)
f=(--no-scripts --ignore-platform-req=ext-* --ignore-platform-req=php+ --no-interaction --no-progress)
export COMPOSER_ROOT_VERSION; COMPOSER_ROOT_VERSION=$(jq -r '.extra."branch-alias"|if type=="object" then (to_entries[0].value) else "dev-main" end' composer.json)
timeout 600 composer install "${f[@]}" > "$out/t-install.log" 2>&1 || { rm -f composer.lock; timeout 600 composer update "${f[@]}" --no-plugins > "$out/t-install.log" 2>&1; } || { echo "$ID: no install"; tail -n 4 "$out/t-install.log"; exit 0; }
t=; for b in pest phpunit simple-phpunit; do [ ! -f "$vd/bin/$b" ] || { t=$vd/bin/$b; break; }; done
[ -n "$t" ] || { echo "$ID: no test runner"; exit 0; }
[ ! -f .env.example ] || [ -f .env ] || cp .env.example .env
rm -rf .git; git init -q; echo '* -text' > .git/info/attributes; g() { git -c core.autocrlf=false -c core.quotepath=off -c user.name=ci -c user.email=ci@localhost -c gc.auto=0 "$@"; }
g add -A -f -- . ":(exclude)$vd" ":(exclude)node_modules"; g commit -qm before
tests() { timeout -k 10 400 php -d memory_limit=3G -d zend.assertions=1 "$t" --log-junit "$out/t-$1.xml" < /dev/null > "$out/t-$1.log" 2>&1; echo "$ID tests $1: exit $?"; tail -c 6000 "$out/t-$1.log" > "$out/t-$1.txt"; rm -f "$out/t-$1.log"; }
tests before; [ -s "$out/t-before.xml" ] || { echo "$ID: no junit"; exit 0; }
tests before2
g add -A -f -- . ":(exclude)$vd" ":(exclude)node_modules"; g commit -qm ran
TESTS=1 php ../config.php "$PWD"
s=$SECONDS e=0
PSALM_ALLOW_XDEBUG=1 timeout -k 30 1200 php -d memory_limit=-1 -d opcache.enable_cli=1 -d opcache.jit=0 ../psalm/psalter --root="$PWD" -c psalm-l6.xml --no-cache --no-progress --memory-limit=14G --no-diff --issues="$T_ISSUES" < /dev/null > ../psalter.log 2> ../psalter.stderr || e=$?
echo "$ID psalter: exit $e, $((SECONDS - s)) s"; tail -c 5000 ../psalter.stderr > "$out/t-psalter.txt"; rm -f psalm-l6.xml
g diff > "$out/t.diff"
tests after
php ../junit.php "$out" "$ID" "$e" "$PWD"; xz -T0 -f "$out/t.diff" "$out"/t-*.xml
