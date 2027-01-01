#!/usr/bin/env bash
# bin.sh "<id> <id> ...": the projects of a job, one after the other. A project that fails doesn't stop the next ones.
set -uo pipefail
export T_ISSUES=InvalidFalsableReturnType,InvalidNullableReturnType,InvalidReturnType,LegacySyntax,LessSpecificReturnType,LooseEqualityComparison,MismatchingDocblockParamType,MismatchingDocblockReturnType,MissingClosureReturnType,MissingOverrideAttribute,MissingParamType,MissingPropertyType,MissingReturnType,ParamNameMismatch,PossiblyUndefinedGlobalVariable,PossiblyUndefinedVariable,RedundantCast,RedundantCastGivenDocblockType,UndefinedThisPropertyAssignment,UndefinedThisPropertyFetch,UnusedPsalmSuppress,UnusedVariable,UnnecessaryVarAnnotation
mkdir -p out
clean() { rm -rf project full report.json psalm.log psalm.stderr psalter.log psalter.stderr select.json link.log changed.txt; }
for id in $1; do
  [ "$SECONDS" -lt 18000 ] || { echo "$id: no time left"; continue; }
  echo "::group::$id"
  read -r repo sha tests < <(jq -r --arg i "$id" '.[] | select(.id[0:3] == $i) | "\(.repo) \(.sha) \(.tests)"' projects.json)
  [ -n "${ONLY_TESTS:-}" ] || ID=$id bash run.sh "$repo" "$sha"
  clean
  [ "$tests" != true ] || ID=$id bash tests.sh "$repo" "$sha"
  clean
  echo "::endgroup::"
  cat "out/$id/status.json" "out/$id/t-status.json" 2>/dev/null
done
true
