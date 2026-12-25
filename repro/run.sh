#!/usr/bin/env bash
# Time and memory of one generated file, with and without the taints, one Psalm process at a time.
printf 'shape\titems\ttaints\texit\tseconds\trss_mb\n'
for shape in append-concat append-plain append-literal; do for n in 1000 2000 4000 8000; do for taint in false true; do
  rm -rf w; mkdir -p w/src; php repro/baseline.php "$shape" "$n" > w/src/a.php
  echo "<?xml version=\"1.0\"?><psalm errorLevel=\"8\" runTaintAnalysis=\"$taint\" findUnusedCode=\"false\" xmlns=\"https://getpsalm.org/schema/config\"><projectFiles><directory name=\"src\"/></projectFiles></psalm>" > w/psalm.xml
  PSALM_ALLOW_XDEBUG=1 /usr/bin/time -f '%e %M' -o w/time timeout 200 php -d memory_limit=-1 -d opcache.enable_cli=1 -d opcache.jit=0 psalm/psalm --root="$PWD/w" -c "$PWD/w/psalm.xml" --no-cache --threads=1 --memory-limit=12G > w/log 2>&1; rc=$?
  read -r s m < <(tail -n 1 w/time); printf '%s\t%s\t%s\t%s\t%s\t%s\n' "$shape" "$n" "$taint" "$rc" "$s" "$((m / 1024))"
  [ $rc = 0 ] || tail -n 3 w/log | cut -c1-300
done; done; done
