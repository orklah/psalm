#!/usr/bin/env bash
# base and fix alternated on the same runner, one Psalm process at a time; then a run that counts the nodes combined
shape=$1; shift; versions=$1; shift
one() { # <checkout> <items> <taint>
  rm -rf w; mkdir -p w/src; php repro/gen.php "$shape" "$2" > w/src/a.php
  echo "<?xml version=\"1.0\"?><psalm errorLevel=\"8\" runTaintAnalysis=\"$3\" findUnusedCode=\"false\" xmlns=\"https://getpsalm.org/schema/config\"><projectFiles><directory name=\"src\"/></projectFiles></psalm>" > w/psalm.xml
  PSALM_ALLOW_XDEBUG=1 /usr/bin/time -f '%e %M' -o w/time timeout 240 php -d memory_limit=-1 -d opcache.enable_cli=1 -d opcache.jit=0 "$1/psalm" --root="$PWD/w" -c "$PWD/w/psalm.xml" --no-cache --threads=1 --memory-limit=12G > w/log 2>&1; rc=$?
  read -r s m < <(tail -n 1 w/time)
}
printf 'shape\titems\tversion\ttaints\texit\tseconds\trss_mb\tcombines\tnodes_combined\n'
for n in "$@"; do for round in 1 2; do for v in $versions; do for t in false true; do
  one "$v" "$n" "$t"; printf '%s\t%s\t%s\t%s\t%s\t%s\t%s\n' "$shape" "$n" "$v" "$t" "$rc" "$s" "$((m / 1024))"
  grep -a 'Uncaught\|Fatal' w/log | head -n 2 | cut -c1-300
done; done; done
for v in $versions; do one "count-$v" "$n" true; printf '%s\t%s\tcount-%s\ttrue\t%s\t\t\t%s\n' "$shape" "$n" "$v" "$rc" "$(grep -a W2COUNT w/log | tail -n 1 | cut -d' ' -f2,3 | tr ' ' '\t')"; done
done
exit 0
