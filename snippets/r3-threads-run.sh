#!/usr/bin/env bash
# One measured Psalm run: r3-threads-run.sh <psalm dir> <project dir> <taint|notaint> <nocache|warm> <threads> <tag>
# Writes out/<tag>.{profile.json,time,log,issues,pss} (out/ next to the project dir) and prints a RESULT line.
set -u
psalm_dir="$1"; project="$2"; taint="$3"; mode="$4"; threads="$5"; tag="$6"
out="$PWD/out"
mkdir -p "$out"
flags=(--no-progress --ignore-baseline --output-format=console --monochrome --memory-limit=14G "--threads=$threads")
if [ "$taint" = notaint ]; then flags+=(--no-taint-analysis); fi
if [ "$mode" = nocache ]; then flags+=(--no-cache); fi
rm -f "$out/$tag.stop"
php "$GITHUB_WORKSPACE/profile/snippets/r3-pss.php" "$psalm_dir/psalm" "$out/$tag.pss" "$out/$tag.stop" &
sampler=$!
rc=0
(cd "$project" && /usr/bin/time -v -o "$out/$tag.time" \
  php -d memory_limit=-1 "$psalm_dir/psalm" --root="$PWD" -c psalm-perf.xml \
  "${flags[@]}" --debug-performance="$out/$tag.profile.json") > "$out/$tag.log" 2>&1 < /dev/null || rc=$?
touch "$out/$tag.stop"
wait "$sampler"
user=$(awk -F': ' '/User time/ {print $2}' "$out/$tag.time")
sys=$(awk -F': ' '/System time/ {print $2}' "$out/$tag.time")
elapsed=$(awk -F': ' '/Elapsed \(wall clock\)/ {print $2}' "$out/$tag.time" | awk -F: '{ if (NF == 3) print $1 * 3600 + $2 * 60 + $3; else print $1 * 60 + $2 }')
rss=$(awk -F': ' '/Maximum resident set size/ {printf "%d", $2 / 1024}' "$out/$tag.time")
read -r pss procs < "$out/$tag.pss" || { pss=0; procs=0; }
grep -a -A3 '^ERROR\|^INFO' "$out/$tag.log" | sort > "$out/$tag.issues"
issues=$(grep -a -c '^ERROR' "$out/$tag.log")
md5=$(md5sum < "$out/$tag.issues" | cut -c1-8)
cpu=$(awk -v u="$user" -v s="$sys" "BEGIN {print u + s}")
stages=$(jq -r '
  [.stages[] | "\(.name)=\(.wall_us / 1e4 | round / 100)"] | join(" ")' "$out/$tag.profile.json" 2>/dev/null)
pools=$(jq -r '
  [.pools[] | . as $p
    | ([$p.workers[].end_us] | (max - min) / 1e4 | round / 100) as $tail
    | ([$p.workers[].busy_us]) as $b
    | "\($p.role):init=\($p.init_us / 1e4 | round / 100),run=\($p.run_us / 1e4 | round / 100),merge=\($p.merge_us / 1e4 | round / 100),tail=\($tail),imb=\(if ($b | add) > 0 then ($b | max) * ($b | length) / ($b | add) * 100 | round / 100 else 0 end)"]
  | join(" ")' "$out/$tag.profile.json" 2>/dev/null)
echo "RESULT $tag exit=$rc wall=${elapsed}s cpu=${cpu}s user=${user} sys=${sys} pss=${pss}MB procs=${procs} rss=${rss}MB issues=$issues md5=$md5 | $stages | $pools"
