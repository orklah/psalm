#!/usr/bin/env bash
# One timed Psalm run: series-run.sh <psalm dir> <project dir> <threads> <tag> [taint|notaint]; works on every 7.x release
set -u
psalm_dir="$1"; project="$2"; threads="$3"; tag="$4"; taint="${5:-taint}"
out="$PWD/out"; mkdir -p "$out"
flags=(--no-cache --long-progress --ignore-baseline --output-format=console --monochrome --memory-limit=14G "--threads=$threads" "--scan-threads=$threads")
if [ "$taint" = notaint ]; then flags+=(--no-taint-analysis); fi
rm -f "$out/$tag.stop"
php "$GITHUB_WORKSPACE/profile/snippets/r3-pss.php" "$psalm_dir/psalm" "$out/$tag.pss" "$out/$tag.stop" &
sampler=$!
rc=0
(cd "$project" && /usr/bin/time -v -o "$out/$tag.time" \
  php -d memory_limit=-1 "$psalm_dir/psalm" --root="$PWD" -c psalm-perf.xml "${flags[@]}") > "$out/$tag.log" 2>&1 < /dev/null || rc=$?
touch "$out/$tag.stop"; wait "$sampler"
f() { awk -F': ' "/$1/ {print \$2}" "$out/$tag.time"; }
elapsed=$(f 'Elapsed \(wall clock\)' | awk -F: '{ if (NF == 3) print $1 * 3600 + $2 * 60 + $3; else print $1 * 60 + $2 }')
read -r pss procs < "$out/$tag.pss" || { pss=0; procs=0; }
took=$(grep -aoiE '[A-Za-z ]+ took [0-9.]+ ?s?' "$out/$tag.log" | sed -E 's/^ +//; s/ took /=/; s/ /_/g' | tr '\n' ' ')
echo "RESULT $tag exit=$rc wall=$elapsed user=$(f 'User time \(seconds\)') sys=$(f 'System time \(seconds\)') minflt=$(f 'Minor \(reclaiming a frame\) page faults') pss=$pss rss=$(f 'Maximum resident set size \(kbytes\)') issues=$(grep -a -c '^ERROR' "$out/$tag.log") md5=$(grep -a '^ERROR' "$out/$tag.log" | sort | md5sum | cut -c1-8) | $took"
