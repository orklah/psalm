#!/usr/bin/env bash
# Round-3 diff-mode A/B (see .github/workflows/r3-diff-mode-ab.yml). Run from the job root, with psalm-diag/,
# psalm-pr/ and project/ installed. Env: NAME, THREADS, REPS, LEAF="file method", BASE="file method".
#   M = master (psalm-diag, no env): warm run, every file analysed again
#   D = master + the pre-#11416 diff mode (psalm-diag, PSALM_R3_OLD_DIFF=1)
#   P = #16330 merged with master (psalm-pr, --diff)
# Each timed run starts from the side's cache as the cold fill left it, so every run is "the first warm run after
# the change". Its issues are compared with a --no-cache run of the same code on the same tree.
set -u
root=$PWD
out=$root/out
mkdir -p "$out"
export PSALM_R3_COUNT=1
flags=(--no-progress --monochrome --output-format=emacs --no-taint-analysis)

for side in M D P; do
  sed "s#^<psalm\$#<psalm cacheDirectory=\"$root/cache-$side\"#" project/psalm-perf.xml > "project/psalm-$side.xml"
done
grep -q cacheDirectory project/psalm-M.xml || { echo "cacheDirectory not set"; exit 1; }

code_of() { case "$1" in P) echo pr ;; *) echo diag ;; esac; }

# run <side> <threads> <log prefix> [extra flags...]
run() {
  local side=$1 threads=$2 pfx=$3; shift 3
  local -a cmd=(php -d memory_limit=-1 "$root/psalm-$(code_of "$side")/psalm" --root="$root/project" -c "psalm-$side.xml"
    "${flags[@]}" --threads="$threads" "$@")
  local -a envs=()
  [ "$side" = D ] && envs=(PSALM_R3_OLD_DIFF=1)
  [ "$side" = P ] && cmd+=(--diff)
  (cd project && env "${envs[@]}" /usr/bin/time -v -o "$pfx.time" "${cmd[@]}" > "$pfx.log" 2> "$pfx.err" < /dev/null)
  echo $? > "$pfx.rc"
  grep -a -E '^[^ ]+:[0-9]+:[0-9]+:(error|warning|info)' "$pfx.log" | LC_ALL=C sort > "$pfx.issues"
}

edit() {  # edit <scenario>: apply
  local spec
  case "$1" in leaf) spec=$LEAF ;; base) spec=$BASE ;; *) return 0 ;; esac
  set -- $spec
  cp "project/$1" "$root/edit.bak"
  php "$root/harness/snippets/r3-diff-edit.php" "project/$1" "$2" || exit 1
}
unedit() {
  local spec
  case "$1" in leaf) spec=$LEAF ;; base) spec=$BASE ;; *) return 0 ;; esac
  set -- $spec
  cp "$root/edit.bak" "project/$1"
}

scenarios=(unchanged leaf base)

# reference issues: --no-cache, same code, same tree (threads=4: the output doesn't depend on it)
for sc in "${scenarios[@]}"; do
  edit "$sc"
  for side in M P; do
    run "$side" 4 "$out/ref-$(code_of "$side")-$sc" --no-cache
    echo "REF $NAME $sc $(code_of "$side") rc=$(cat "$out/ref-$(code_of "$side")-$sc.rc") issues=$(wc -l < "$out/ref-$(code_of "$side")-$sc.issues")"
  done
  unedit "$sc"
done
if cmp -s "$out/ref-diag-unchanged.issues" "$out/ref-pr-unchanged.issues"; then
  echo "REF $NAME master and #16330 --no-cache issues identical"
else
  echo "REF $NAME master and #16330 --no-cache issues DIFFER:"; diff "$out/ref-diag-unchanged.issues" "$out/ref-pr-unchanged.issues" | head -20
fi

# cold fills, then a snapshot of each side's cache
for side in M D P; do
  rm -rf "cache-$side"
  run "$side" "$THREADS" "$out/fill-$side"
  echo "FILL $NAME t$THREADS $side rc=$(cat "$out/fill-$side.rc") $(grep -a -E 'Elapsed|Maximum resident' "$out/fill-$side.time" | tr -s ' ' | tr '\n' ' ')"
  rm -rf "snap-$side"; cp -a "cache-$side" "snap-$side"
done

orders=("M D P" "P D M" "D P M" "M P D" "P M D" "D M P")
for sc in "${scenarios[@]}"; do
  for ((rep = 1; rep <= REPS; rep++)); do
    for side in ${orders[$(( (rep - 1) % 6 ))]}; do
      rm -rf "cache-$side"; cp -a "snap-$side" "cache-$side"
      edit "$sc"
      pfx="$out/$sc-$side-$rep"
      run "$side" "$THREADS" "$pfx" --debug-performance="$pfx.profile.json"
      unedit "$sc"
      t=$pfx.time
      user=$(awk -F': ' '/User time/ {print $2}' "$t"); sys=$(awk -F': ' '/System time/ {print $2}' "$t")
      wall=$(awk -F': ' '/Elapsed/ {print $2}' "$t" | awk -F: '{ if (NF == 3) print $1 * 3600 + $2 * 60 + $3; else print $1 * 60 + $2 }')
      rss=$(awk -F': ' '/Maximum resident set size/ {printf "%d", $2 / 1024}' "$t")
      peak=$(jq -r '.totals.php_peak_bytes // 0 | . / 1048576 | round' "$pfx.profile.json" 2>/dev/null || echo NA)
      files=$(grep -a -o 'R3 files_to_analyze=[0-9]*' "$pfx.err" | awk -F= '{s += $2} END {print s + 0}')
      ref="$out/ref-$(code_of "$side")-$sc.issues"
      if cmp -s "$ref" "$pfx.issues"; then match=same; else
        match="DIFF(-$(comm -23 "$ref" "$pfx.issues" | wc -l)/+$(comm -13 "$ref" "$pfx.issues" | wc -l))"
        { comm -23 "$ref" "$pfx.issues" | sed 's/^/missing /'; comm -13 "$ref" "$pfx.issues" | sed 's/^/extra /'; } > "$pfx.issuediff"
      fi
      line="RESULT $NAME t$THREADS $sc $side rep$rep rc=$(cat "$pfx.rc") cpu=$(echo "$user + $sys" | bc) wall=$wall rss=${rss}MB php_peak=${peak}MB files=$files issues=$(wc -l < "$pfx.issues") vs_nocache=$match"
      echo "$line"; echo "$line" >> "$out/results.txt"
      [ -n "${GITHUB_STEP_SUMMARY:-}" ] && echo "$line" >> "$GITHUB_STEP_SUMMARY"
    done
  done
done
