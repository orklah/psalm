# base: as is; head: without the fixes the blowup tests guard
R=src/Psalm/Internal/Codebase/TaintFlowResolution.php
sed -i 's/const FORGETTING_STATES = 256;/const FORGETTING_STATES = PHP_INT_MAX;/; s/if (\$this->state_keys\[\$caller\] >> 32 !== 0) {/if (true) {/' head/$R
(cd head && git diff --stat && git diff)
for s in base head; do
    cp harness/bench/probe/ProbeTest.php $s/tests/ProbeTest.php
    (cd $s && echo "== $s" && php -d memory_limit=-1 -d opcache.enable_cli=0 vendor/bin/phpunit --order-by=default tests/ProbeTest.php 2>&1 | grep -E 'PROBE|rror|OK|Tests')
done
