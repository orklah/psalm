#!/usr/bin/env bash
# setup.sh <3-digit id> <once|->: checks the project out and installs it like the taint-scan campaign
set -uo pipefail
export ID=$1; read -r repo sha < <(jq -r --arg i "$ID" '.[]|select(.id[0:3]==$i)|"\(.repo) \(.sha)"' projects.json)
o() { jq -r --arg i "$ID" ".[\$i].$1 // empty" overrides.json; }
mkdir -p out project; git -C project init -q; git -C project remote add origin "https://github.com/$repo"
for i in 1 2 3; do git -C project fetch -q --depth 1 origin "$sha" && break; sleep 5; done
git -C project -c advice.detachedHead=false checkout -q FETCH_HEAD || exit 1
root=$(o root) ignore=$(o 'ignore[]?')
if [ -z "$root" ] && [ ! -f project/composer.json ]; then
  mapfile -t c < <(cd project && find . -mindepth 2 -maxdepth 4 -name composer.json -not -path '*/vendor/*' -not -path '*/node_modules/*' -not -path '*/tests/*' | sed 's|^\./||; s|/composer.json$||')
  if [ "${#c[@]}" = 1 ]; then
    n() { find "$1" -name '*.php' -not -path '*/vendor/*' | wc -l; }
    [ $(($(n "project/${c[0]}") * 10)) -lt $(($(n project) * 7)) ] || root=${c[0]}
  fi
fi
if [ -n "$root" ]; then mv project full && mv "full/$root" project; fi
cd project
if [ -f composer.json ]; then
  f=(--no-dev --no-scripts --no-plugins --ignore-platform-reqs --no-interaction --no-progress); deps=failed vd=$(jq -r '.config."vendor-dir" // "vendor"' composer.json)
  if [ -f composer.lock ] && timeout 600 composer install "${f[@]}" > ../out/install.log 2>&1; then deps=lock
  else jq 'del(."require-dev")' composer.json > c.tmp && mv c.tmp composer.json; rm -f composer.lock
    COMPOSER_ROOT_VERSION=dev-main timeout 600 composer update "${f[@]}" >> ../out/install.log 2>&1 && deps=update; fi
  if [ ! -f "$vd/autoload.php" ]; then php ../h/nofiles.php json; rm -f composer.lock
    composer dump-autoload --no-scripts --no-plugins --no-interaction --ignore-platform-reqs >> ../out/install.log 2>&1 && deps=autoloader-only; fi
  echo "deps $deps"
fi
pre=$(cd .. && o pre); [ -z "$pre" ] || bash -c "$pre"
php ../h/config.php "$PWD" $ignore; [ "$2" != once ] || sed -i 's/<psalm /<psalm respectIncludeOnce="true" /' psalm-l6.xml
sed 's/runTaintAnalysis="true"/runTaintAnalysis="false"/' psalm-l6.xml > psalm-off.xml; cp psalm-l6.xml psalm-on.xml
