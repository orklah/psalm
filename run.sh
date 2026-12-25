#!/usr/bin/env bash
# run.sh <repo> <sha>: installs the project without running its scripts or plugins, runs Psalm, fills out/.
set -uo pipefail
repo=$1 sha=$2; mkdir -p out project
st() { jq -n --arg r "$repo" --arg s "$sha" --arg p "$(git -C psalm rev-parse HEAD)" --arg status "$1" --arg deps "${deps:-none}" --argjson exit "${rc:-null}" --argjson seconds "${secs:-0}" --arg root "${root:-}" --arg retry "${retry:-}" '$ARGS.named' > out/status.json; cat out/status.json; }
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
php ../config.php "$PWD" $ignore; [ -z "$(cd .. && o once)" ] || sed -i 's/<psalm /<psalm respectIncludeOnce="true" /' psalm-l6.xml; cp psalm-l6.xml ../out/
start=$SECONDS; rc=0; limit=5400; extra=()
threads=$(cd .. && o threads); if [ -n "$threads" ]; then extra=(--threads="$threads"); sudo fallocate -l 12G /mnt/swap2 && sudo chmod 600 /mnt/swap2 && sudo mkswap /mnt/swap2 && sudo swapon /mnt/swap2; free -g; fi
# Which file never ends: one process, names printed.
if [ -n "$debug" ]; then limit=2400; extra=(--threads=1 --debug-by-line); fi
# The kernel kills Psalm before the runner when the memory is full.
run() { rc=0; rm -f ../report.json; (echo 1000 > /proc/self/oom_score_adj; export PSALM_ALLOW_XDEBUG=1; exec /usr/bin/time -v -o ../psalm.time timeout -k 30 "$limit" php -d memory_limit=-1 -d opcache.enable_cli=1 -d opcache.jit=0 ../psalm/psalm --root="$PWD" -c psalm-l6.xml --no-cache --memory-limit=14G \
  "${extra[@]}" --output-format=compact --report=../report.json --report-show-info=false > ../psalm.log 2> ../psalm.stderr < /dev/null) || rc=$?; { echo "run$retry exit $rc"; grep -aE 'files|graph|took|thread results' ../psalm.stderr; grep -E 'Maximum resident|Elapsed' ../psalm.time; } >> ../out/phases.txt; }
# Base and fix alternated on the same runner
cp -R ../psalm ../psalm-fix && git -C ../psalm-fix apply "$PWD/../fix.patch" || exit 1
rounds=2; [ "${ID:0:3}" != 005 ] || rounds=1
for round in $(seq $rounds); do for v in psalm psalm-fix; do
  rm -f ../report.json
  (echo 1000 > /proc/self/oom_score_adj; export PSALM_ALLOW_XDEBUG=1; exec /usr/bin/time -v -o ../psalm.time timeout -k 30 3000 php -d memory_limit=-1 -d opcache.enable_cli=1 -d opcache.jit=0 ../$v/psalm --root="$PWD" -c psalm-l6.xml --no-cache --memory-limit=14G \
    "${extra[@]}" --output-format=compact --report=../report.json --report-show-info=false > ../psalm.log 2> ../psalm.stderr < /dev/null); rc=$?
  { echo "W2 $ID $v round $round exit $rc"; grep -aE 'took|graph' ../psalm.stderr; grep -E 'Maximum resident|Elapsed' ../psalm.time; } | tee -a ../out/phases.txt
  php -d memory_limit=-1 ../taints.php ../report.json ../out/$v-$round.json "$PWD" | tee -a ../out/phases.txt
done; done
cd ..; for r in $(seq $rounds); do for v in psalm psalm-fix; do php -r '$a=array_column(json_decode(file_get_contents($argv[1]),true),null); $o=[]; foreach($a as $p)$o[]=$p["type"]." ".$p["at"]; sort($o); echo implode("\n",$o),"\n";' out/$v-$r.json > out/$v-$r.txt; done; echo "W2 places that differ, round $r: $(diff out/psalm-$r.txt out/psalm-fix-$r.txt | grep -c '^[<>]')"; diff out/psalm-$r.txt out/psalm-fix-$r.txt | head -40; done | tee -a out/phases.txt
[ $rounds = 1 ] || echo "W2 places that differ between the two base runs: $(diff out/psalm-1.txt out/psalm-2.txt | grep -c '^[<>]')" | tee -a out/phases.txt
exit 0
# The memory over time, in the log of the job: it stays there when the runner is lost.
(while sleep 30; do echo "$(date +%T) free $(awk "/MemAvailable|SwapFree/{printf \"%d \", \$2/1024}" /proc/meminfo)MB, $(ps -C php -o rss= | sort -rn | head -5 | awk "{printf \"%d \", \$1/1024}"), $(grep -aoE "^(Scanning|Analyzing|Merging|Resolving)[a-z ]*|[0-9]+ / [0-9]+" ../psalm.stderr | tail -n 1)"; done) & mon=$!
retry=; [ -n "$debug$(cd .. && o once)$(cd .. && o patch)" ] || limit=1500
run
# Known problems of Psalm that would hide the whole project: class-alias-string-property-read, then include-once-cycles-exponential.
if ! [ -s ../report.json ] && grep -q 'Could not get class storage' ../psalm.stderr ../psalm.log; then cp ../psalm.stderr ../out/stderr-1.txt; php ../alias.patch.php ../psalm && retry=alias && run; fi
# The files that the project's autoloader runs at once fail.
if ! [ -s ../report.json ] && [ -n "${vd:-}" ] && [ $rc != 124 ] && [ $rc != 137 ] && grep -qE 'project/.*(autoload_real|autoload_static|vendor/)' ../psalm.stderr ../psalm.log && ! grep -q 'Psalm/Internal/Analyzer' ../psalm.stderr; then
  cp ../psalm.stderr ../out/stderr-1.txt; php ../nofiles.php static "$vd" && retry="$retry autoload-files" && run
fi
if [ $rc = 124 ] || [ $rc = 137 ]; then
  if ! grep -q respectIncludeOnce psalm-l6.xml; then tail -c 20000 ../psalm.stderr > ../out/stderr-1.txt; retry="$retry once"; limit=4200; sed -i 's/<psalm /<psalm respectIncludeOnce="true" /' psalm-l6.xml; cp psalm-l6.xml ../out/; run; fi
fi
kill $mon; secs=$((SECONDS - start)); cd ..
tail -c 20000 psalm.stderr > out/stderr.txt; [ -z "$debug" ] || { tail -c 200000 psalm.log > out/debug-tail.txt; grep -aE "^(Analyzing|Getting|Scanning|Deep)" psalm.log | tail -n 5; }
tail -c 5000 psalm.log > out/stdout-tail.txt
if [ -s report.json ] && { [ $rc = 0 ] || [ $rc = 2 ]; }; then php -d memory_limit=-1 taints.php report.json out/taints.json "$PWD/project" && st ok; else st psalm-failed; tail -n 25 psalm.stderr; fi
[ ! -f out/taints.json ] || xz -T0 out/taints.json
case "${ID:0:3}" in 549|971|989) ;; *) (cd project && find . -name .git -prune -o -type f \( -name '*.php' -o -name '*.inc' -o -name '*.phtml' -o -name '*.phpstub' -o -name composer.json \) -size -2000k -print0 | tar --null -T - -cf - | xz -T0 -3 > ../out/src.tar.xz) ;; esac
ls -la out
