#!/usr/bin/env bash
# bin.sh "<id> <id> ...": the projects of a job, one after the other. A project that fails doesn't stop the next ones.
set -uo pipefail
mkdir -p out
for id in $1; do
  echo "::group::$id"
  read -r repo sha < <(jq -r --arg i "$id" '.[] | select(.id[0:3] == $i) | "\(.repo) \(.sha)"' projects.json)
  ID=$id bash run.sh "$repo" "$sha"
  echo "::endgroup::"
  cat "out/$id/status.json" 2>/dev/null || echo "$id: no status"
  rm -rf project full report.json psalm.log psalm.stderr psalter.log psalter.stderr select.json link.log changed.txt
done
