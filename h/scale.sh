#!/usr/bin/env bash
# scale.sh "<variants>" "<sizes>": seconds and memory of one generated switch, by subject
printf 'form\tlabels\tversion\texit\tseconds\trss_mb\n'
for form in var offset item prop coalesce offset-coalesce concat call cast ternary; do skip=" "; for n in $2; do for v in $1; do
  case $skip in *" $v "*) continue;; esac
  rm -rf w; mkdir -p w/src; php h/genswitch.php $form $n > w/src/a.php
  echo '<?xml version="1.0"?><psalm errorLevel="8" runTaintAnalysis="false" findUnusedCode="false" xmlns="https://getpsalm.org/schema/config"><projectFiles><directory name="src"/></projectFiles></psalm>' > w/psalm.xml
  /usr/bin/time -f '%e %M' -o w/time timeout 120 php -d memory_limit=-1 -d opcache.enable_cli=1 -d opcache.jit=0 "psalm-$v/psalm" --root="$PWD/w" -c "$PWD/w/psalm.xml" --no-cache --threads=1 --memory-limit=12G > w/log 2>&1; rc=$?
  read -r s m < <(tail -n 1 w/time); printf '%s\t%s\t%s\t%s\t%s\t%s\n' "$form" "$n" "$v" "$rc" "$s" "$((m / 1024))"; [ $rc != 124 ] || skip="$skip$v "
done; done; done
