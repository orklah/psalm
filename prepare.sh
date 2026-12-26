# sourced by bisect.sh: installs the project as run.sh does
out=$PWD/out; mkdir -p project; retry=
o() { jq -r --arg i "$ID" ".[\$i].$1 // empty" overrides.json; }
git -C project init -q; git -C project remote add origin "https://github.com/$repo"
for i in 1 2 3; do git -C project fetch -q --depth 1 origin "$sha" && break; sleep 5; done
git -C project -c advice.detachedHead=false checkout -q FETCH_HEAD || exit 1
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
cd project || exit 1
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
[ -z "$(cd .. && o nofiles)" ] || php ../nofiles.php static "$vd"
cd ..
