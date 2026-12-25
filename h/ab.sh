#!/usr/bin/env bash
# ab.sh: base and fix alternated, 4 rounds; the reports are compared
set -uo pipefail
mkdir -p out; cd project
for i in 1 2 3 4; do o="base fix"; [ $((i % 2)) = 1 ] || o="fix base"
  for v in $o; do rm -f r.json
    PSALM_ALLOW_XDEBUG=1 /usr/bin/time -f '%e s wall, %U s user, %M kB' -o ../out/t timeout 1500 php -d memory_limit=-1 -d opcache.enable_cli=1 -d opcache.jit=0 ../$v/psalm --root="$PWD" -c psalm-on.xml \
      --no-cache --memory-limit=14G --output-format=compact --report=../out/r.json --report-show-info=false > /dev/null 2> ../out/err < /dev/null
    php -d memory_limit=-1 -r '$a=array_map("json_encode",json_decode(file_get_contents($argv[1]),true));sort($a);echo count($a)," issues ",md5(implode("\n",$a)),"\n";' ../out/r.json > ../out/h
    echo "$i $v | $(grep -aoE 'graph resolution took [0-9.]+ s|Analysis took [0-9.]+ s' ../out/err | tr '\n' ' ')| $(tail -1 ../out/t) | $(cat ../out/h)" | tee -a ../out/ab.txt
    cp ../out/r.json ../out/r-$v.json
  done
done
cd ../out; for v in base fix; do php -d memory_limit=-1 -r '$a=array_map("json_encode",json_decode(file_get_contents($argv[1]),true));sort($a);echo implode("\n",$a),"\n";' r-$v.json > $v.txt; done
diff base.txt fix.txt | cut -c1-600 | head -40; diff base.txt fix.txt | grep -c '^[<>]'; rm -f r*.json base.txt fix.txt err
