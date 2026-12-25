#!/usr/bin/env bash
# setup.sh <id>: checks the project out and installs it like the taint-scan branch
set -euo pipefail
case $1 in
 234) r=SimpleMachines/SMF s=18b7bd054068fe8c94fa2ccc31705244888f3a5d;;
 029) r=LiveHelperChat/livehelperchat s=bf053fa371e52c00335c4291b775abe2f07e8e01;;
 048) r=joomla/joomla-cms s=394c836acc89ccc70b47d1beaa9eeb7e8e0b96da;;
 202) r=googleapis/google-cloud-php s=c5b62ed8cd0e596c3b41c702f77fceb03713e252;;
 236) r=GibbonEdu/core s=0170e3b4eb46e24b4e0952ef18d9052292be6d63;;
 019) r=nilsteampassnet/TeamPass s=00f223b6190cd94124df0123efb1c12e660f79d9;;
 243) r=kishan0725/Hospital-Management-System s=777fda46b77a820977a5ba616283dbfbc40bf7e1;;
 004) r=Dolibarr/dolibarr s=b2bca67377c58ec4ee76eb761c7470d88337a5ea;;
 620) r=phpvirtualbox/phpvirtualbox s=033737c4201748c4df3099e1587fe78a83e7abc4;;
 761) r=trippo/ResponsiveFilemanager s=51eddae5190cfc4408ade40575ee63404fead0b9;;
esac
git init -q project; git -C project fetch -q --depth 1 "https://github.com/$r" "$s"; git -C project -c advice.detachedHead=false checkout -q FETCH_HEAD
cd project
if [ -f composer.json ]; then
  f=(--no-dev --no-scripts --no-plugins --ignore-platform-reqs --no-interaction --no-progress)
  { [ -f composer.lock ] && composer install -q "${f[@]}"; } || { jq 'del(."require-dev")' composer.json > c.tmp; mv c.tmp composer.json; rm -f composer.lock; COMPOSER_ROOT_VERSION=dev-main composer update -q "${f[@]}"; }
fi
php ../h/config.php "$PWD"; [ "$1" != 004 ] || sed -i 's/<psalm /<psalm respectIncludeOnce="true" /' psalm-l6.xml
sed 's/runTaintAnalysis="true"/runTaintAnalysis="false"/' psalm-l6.xml > psalm-off.xml; cp psalm-l6.xml psalm-on.xml
