# head's blowup test without the fix it guards: helperDeclaredImpure must fail
R=src/Psalm/Internal/Codebase/TaintFlowResolution.php
sed -i 's/if (\$this->state_keys\[\$caller\] >> 32 !== 0) {/if (true) {/' head/$R
(cd head && git diff --stat; php -d memory_limit=-1 vendor/bin/phpunit --order-by=default --testdox --filter 'BlowUp' tests/TaintTest.php 2>&1)
