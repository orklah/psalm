#!/usr/bin/env bash
# bisect.sh: $B is {"name", "id", "issues": [{"type", "file", "message"}]}; finds for each issue the merge of sides.txt's head that changes how often it is reported, fills out/result.tsv.
set -uo pipefail
mkdir -p out results
ID=$(jq -r .id <<< "$B") base=$(awk '$1 == "base" {print $3}' sides.txt) head=$(awk '$1 == "head" {print $3}' sides.txt)
read -r repo sha < <(jq -r --arg i "$ID" '.[] | select(.id[0:3] == $i) | "\(.repo) \(.sha)"' projects.json)
mapfile -t commits < <(echo "$base"; git -C psalm rev-list --first-parent --reverse "$base..$head")
# only the files of the issues are analysed: everything is scanned all the same
mapfile -t files < <(jq -r ".issues[].file" <<< "$B" | sort -u)
last=$((${#commits[@]} - 1)); echo "$last merges"
source prepare.sh
# at <index>: the issues of the project with the merges up to this one
at() {
  [ ! -f "results/$1.tsv" ] || return 0
  git -C psalm checkout -q "${commits[$1]}" || return 1
  [ -z "$(jq -r --arg i "$ID" '.[$i].alias // empty' overrides.json)" ] || php alias.patch.php psalm
  # what overrides.json changes in Psalm for this project (see its "pre")
  [ "$ID" != 343 ] || sed -i "/written_var_ids += array_filter(/{n;s/.*/array_fill_keys(array_keys(\$context->vars_in_scope), true),/}" psalm/src/Psalm/Internal/Analyzer/Statements/Block/LoopAnalyzer.php
  (cd project; rm -f ../report.json; PSALM_ALLOW_XDEBUG=1 timeout -k 30 1500 php -d memory_limit=-1 ../psalm/psalm --root="$PWD" -c psalm-l6.xml --no-cache --no-progress --memory-limit=14G \
    "${extra[@]}" --output-format=compact --report=../report.json --report-show-info=false "${files[@]}" > /dev/null 2> ../psalm.stderr < /dev/null)
  php -d memory_limit=-1 compact.php report.json "results/$1.tsv" > /dev/null || { tail -n 5 psalm.stderr; : > "results/$1.tsv"; echo "merge $1 failed"; }
  git -C psalm checkout -q .
}
count() { at "$1" >&2; php count.php "results/$1.tsv" "$2"; }
n=$(jq '.issues | length' <<< "$B")
for ((k = 0; k < n; k++)); do
  issue=$(jq -c ".issues[$k]" <<< "$B"); lo=0 hi=$last; a=$(count 0 "$issue") z=$(count "$last" "$issue")
  if [ "$a" = "$z" ]; then printf '%s\t%s\t%s\t%s\n' "$ID" "not reproduced ($a)" "" "$issue" >> out/result.tsv; continue; fi
  while [ $((hi - lo)) -gt 1 ]; do mid=$(((lo + hi) / 2)); if [ "$(count "$mid" "$issue")" = "$a" ]; then lo=$mid; else hi=$mid; fi; done
  printf '%s\t%s\t%s\t%s\n' "$ID" "$(git -C psalm log -1 --format=%s "${commits[$hi]}" | sed 's/^Merge //')" "$a -> $(count "$hi" "$issue") (head $z)" "$issue" >> out/result.tsv
done
cat out/result.tsv
