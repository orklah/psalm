#!/usr/bin/env bash
# prof.sh <variant> <on|off> <limit> [files...]: one process, sampled by excimer
v=$1 t=$2 limit=$3; shift 3; mkdir -p out; cd project; rc=0
EXCIMER_PERIOD=${PERIOD:-0.01} EXCIMER_OUT="$GITHUB_WORKSPACE/out/x" PSALM_DIR="$GITHUB_WORKSPACE/psalm-$v" /usr/bin/time -v -o ../out/time timeout -s INT -k 300 "$limit" \
  php -d memory_limit=-1 -d opcache.enable_cli=1 -d opcache.jit=0 -d auto_prepend_file="$GITHUB_WORKSPACE/h/prepend.php" "../psalm-$v/psalm" --root="$PWD" -c psalm-$t.xml \
  --no-cache --memory-limit=14G --threads=1 --output-format=compact --no-progress --debug-performance=../out/profile.json "$@" > ../out/psalm.log 2> ../out/stderr < /dev/null || rc=$?
echo "exit $rc"; tail -n 6 ../out/stderr | cut -c1-500; grep -E 'Elapsed|Maximum' ../out/time; cd ..; ls -la out
php -d memory_limit=-1 h/top.php out/x.collapsed; gzip out/x.collapsed; tail -c 3000 out/psalm.log > out/log; rm out/psalm.log
