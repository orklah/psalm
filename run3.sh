#!/usr/bin/env bash
# run.sh <repo> <sha>: installs the project without running its scripts or plugins, runs Psalm, fills out/.
set -uo pipefail
repo=$1 sha=$2; mkdir -p out project
st() { echo "status $1"; }
git -C project init -q; git -C project remote add origin "https://github.com/$repo"
for i in 1 2 3; do git -C project fetch -q --depth 1 origin "$sha" && break; sleep 5; done
git -C project -c advice.detachedHead=false checkout -q FETCH_HEAD || { st checkout-failed; exit 0; }
o() { jq -r --arg i "${ID:0:3}" ".[\$i].$1 // empty" overrides.json; }
[ -z "$(o patch)" ] || php alias.patch.php psalm || exit 1
root=$(o root) debug=$(o debug) ignore=$(o 'ignore[]?')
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
  if [ -f composer.lock ] && timeout 600 composer install "${f[@]}" > ../out/install.log 2>&1; then deps=lock
  else
    jq 'del(."require-dev")' composer.json > c.tmp && mv c.tmp composer.json; rm -f composer.lock
    COMPOSER_ROOT_VERSION=dev-main timeout 600 composer update "${f[@]}" >> ../out/install.log 2>&1 && deps=update
  fi
  # Dependencies that cannot be installed: the project's own classes only.
  if [ ! -f "$vd/autoload.php" ]; then
    php ../nofiles.php json; rm -f composer.lock
    composer dump-autoload --no-scripts --no-plugins --no-interaction --ignore-platform-reqs >> ../out/install.log 2>&1 && deps=autoloader-only
  fi
fi
# Known crashes of Psalm that no option avoids: what triggers them is changed first.
pre=$(cd .. && o pre); [ -z "$pre" ] || bash -c "$pre"
php ../config.php "$PWD" $ignore; sed -i 's/errorLevel="8" runTaintAnalysis="true"/errorLevel="6" runTaintAnalysis="false"/' psalm-l6.xml; cd ..
for spec in $MODES; do
  mode=${spec%%:*} limit=${spec#*:}; once=" respectIncludeOnce=\"true\""; dir=psalm taint=false
  case $mode in memo*) dir=psalm2;; why*) dir=psalm3;; val*) dir=psalm4;; esac; case $mode in *-all*) once=;; esac; case $mode in *-taint*) taint=true;; esac
  sed "s/<psalm /<psalm$once /; s/runTaintAnalysis=\"false\"/runTaintAnalysis=\"$taint\"/" project/psalm-l6.xml > project/psalm-w5.xml; rm -f report.json out/stats
  t0=$SECONDS
  (cd project; export PSALM_ALLOW_XDEBUG=1 W5_WHY="$GITHUB_WORKSPACE/out/why" W5_STATS="$GITHUB_WORKSPACE/out/stats"; exec /usr/bin/time -v -o ../time.txt timeout -k 30 "$limit" php -d memory_limit=-1 -d opcache.enable_cli=1 -d opcache.jit=0 -d auto_prepend_file="$GITHUB_WORKSPACE/stats.php" ../$dir/psalm --root="$PWD" -c psalm-w5.xml --no-cache --no-progress --threads=4 --memory-limit=14G --output-format=compact --report=../report.json --report-show-info=false > ../out/$mode.log 2> ../out/$mode.err < /dev/null); rc=$?
  tail -c 3000 out/$mode.log > x && mv x out/$mode.log
  n=-; [ ! -s report.json ] || { php -d memory_limit=-1 compact.php report.json out/$mode.issues > /dev/null; cut -f1-4 out/$mode.issues | sort -u > out/$mode.k; n=$(wc -l < out/$mode.k); }
  echo "=== $ID $mode exit $rc $((SECONDS - t0)) s, CPU $(awk "/User time/{print int(\$NF)}" time.txt) s, distinct issues $n, RSS $(awk "/Maximum/{print int(\$NF/1024)}" time.txt) MB $(awk "{s+=\$1;r+=\$2;f+=\$3}END{if(NR)print \"skipped\",s,\"recorded\",r,\"refused\",f}" out/stats 2>/dev/null)"
  tail -n 4 out/$mode.err | cut -c1-400
  b=; case $mode in memo) b=once;; memo-all) b=base-all;; memo-taint) b=once-taint;; val) b=once;; memo-taint-all) b=base-taint-all;; esac
  [ -z "$b" ] || [ ! -s out/$b.k ] || [ ! -s out/$mode.k ] || { echo "lost against $b"; comm -23 out/$b.k out/$mode.k | tee out/lost-$mode | cut -f1 | sort | uniq -c | sort -rn | head; echo "gained"; comm -13 out/$b.k out/$mode.k | tee out/gained-$mode | cut -f1 | sort | uniq -c | sort -rn | head; }
  if ls out/why.* > /dev/null 2>&1; then echo reasons; cat out/why.* | cut -f2 | sort | uniq -c | sort -rn | head -40; echo bodies; cat out/why.* | sort | uniq -c | sort -rn | head -40; cat out/why.* | xz > out/reasons.xz; rm out/why.*; fi
done | tee out/summary.txt
rm -f out/*.k; xz -T0 out/*.issues; true
