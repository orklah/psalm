#!/usr/bin/env bash
# The cost of one switch with N labels falling through, and of one function reading a dictionary of N strings
set -u; mkdir -p s; cd s; echo '<?xml version="1.0"?><psalm errorLevel="6" xmlns="https://getpsalm.org/schema/config"><projectFiles><file name="a.php"/></projectFiles></psalm>' > psalm.xml
t() { /usr/bin/time -f %U -o t.txt php -d memory_limit=-1 ../$1/psalm --no-cache --no-progress --threads=1 --output-format=compact > o.txt 2>&1; echo "$2 $3 $1: $(cat t.txt | tail -1) s, $(grep -c . o.txt) lines"; }
for subject in '$slug ?? ""' '$slug' '$_GET["slug"]'; do for n in 1 10 20 40 60; do
  php -r '$n=(int)$argv[2]; echo "<?php\nfunction f(mixed \$slug): int {\n \$r = 0;\n switch (", $argv[1], ") {\n"; for($i=0;$i<$n;$i++) echo "  case \"page-$i\":\n"; echo "   \$r = 1;\n   break;\n }\n return \$r;\n}\n";' "$subject" $n > a.php; t psalm "switch $subject" $n; done; done
for n in 1 250 500 1000 2000; do
  php -r '$n=(int)$argv[1]; echo "<?php\n\$l = [];\n"; for($i=0;$i<$n;$i++) echo "\$l[\"s", $i%25, "\"][\"k$i\"] = \"text $i\";\n"; echo "function t(string \$a, string \$b): string {\n global \$l;\n foreach ([\$a, \$b] as \$k) {\n  if (isset(\$l[\$k]) && is_string(\$l[\$k])) { return \$l[\$k]; }\n  if (!isset(\$l[\$k]) || !is_array(\$l[\$k])) { break; }\n  \$l = \$l[\$k];\n }\n return \"\";\n}\n";' $n > a.php
  for p in psalm psalm4 psalm psalm4; do t $p dictionary $n; done; done
