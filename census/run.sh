#!/usr/bin/env bash
# run.sh <repo> <sha>: installs the project as run.sh does, then runs Psalm with the census in both modes
set -uo pipefail
sed '/^start=\$SECONDS/,$d' run.sh > install.sh
( source install.sh "$1" "$2" ) || true
sudo fallocate -l 40G /mnt/swap2 && sudo chmod 600 /mnt/swap2 && sudo mkswap /mnt/swap2 >/dev/null && sudo swapon /mnt/swap2; free -g
git -C psalm checkout -q -- . ; [ "${ID:0:3}" != 001 ] || php alias.patch.php psalm; php census/apply.php psalm || exit 1
root=project; mkdir -p out/census; export PSALM_CENSUS_DIR="$PWD/out/census" PSALM_ALLOW_XDEBUG=1
for mode in $MODES; do
  (cd $root && PSALM_CENSUS=$mode /usr/bin/time -v -o ../out/time-$mode.txt timeout -k 30 6000 php -d memory_limit=-1 -d opcache.enable_cli=1 -d opcache.jit=0 ../psalm/psalm --root="$PWD" -c psalm-l6.xml --no-cache --memory-limit=-1 --threads=$THREADS --output-format=compact > ../out/$mode.log 2> ../out/$mode.err < /dev/null); echo "$mode exit $?"
  grep Maximum out/time-$mode.txt; tail -c 1500 out/$mode.err | cut -c1-600; tail -c 20000 out/$mode.log > t && mv t out/$mode.log; tail -c 50000 out/$mode.err > t && mv t out/$mode.err
done
ls -la out/census; head -c 9000 out/census/*.json
