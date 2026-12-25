#!/usr/bin/env bash
for shape in rows inherited globals; do for n in $([ $shape = globals ] && echo 500 1000 2000 4000 || echo 1000 2000 4000 8000); do for t in false true; do for v in base abc; do
  rm -rf w; mkdir -p w/src; php h/gen.php $shape $n > w/src/a.php
  echo "<?xml version=\"1.0\"?><psalm errorLevel=\"8\" runTaintAnalysis=\"$t\" findUnusedCode=\"false\" xmlns=\"https://getpsalm.org/schema/config\"><projectFiles><directory name=\"src\"/></projectFiles></psalm>" > w/psalm.xml
  /usr/bin/time -f '%e %M' -o w/time timeout 900 php -d memory_limit=-1 -d opcache.enable_cli=1 -d opcache.jit=0 psalm-$v/psalm --root="$PWD/w" -c "$PWD/w/psalm.xml" --no-cache --threads=1 --memory-limit=12G > w/log 2>&1; rc=$?
  echo "REPRO $shape n=$n taints=$t $v exit $rc s/kb $(tail -n 1 w/time)"; [ $rc = 0 ] || [ $rc = 2 ] || tail -n 3 w/log | cut -c1-300
done; done; done; done
