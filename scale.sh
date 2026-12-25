#!/usr/bin/env bash
# The cost of one switch with N labels falling through, by what is known of its subject
set -u; mkdir -p s; cd s; echo '<?xml version="1.0"?><psalm errorLevel="6" xmlns="https://getpsalm.org/schema/config"><projectFiles><file name="a.php"/></projectFiles></psalm>' > psalm.xml
t() { /usr/bin/time -f %U -o t.txt timeout 300 php -d memory_limit=-1 ../psalm/psalm --no-cache --no-progress --threads=1 --output-format=compact > o.txt 2>&1; echo "RES $1 | $2 | n=$3: $(tail -1 t.txt) s, $(grep -oE '[A-Z][A-Za-z]+: ' o.txt | sort | uniq -c | tr -s ' \n' ' ')"; }
while IFS='~' read -r before subject; do for n in 1 10 20 40 60; do
  B="$before" SU="$subject" N=$n php -r '$n=(int)getenv("N"); echo "<?php\n", getenv("B"), "\n\$r = 0;\nswitch (", getenv("SU"), ") {\n"; for($i=0;$i<$n;$i++) echo "  case \"page-$i\":\n"; echo "   \$r = 1;\n   break;\n}\necho \$r;\n";' > a.php; t "$before" "$subject" $n; done; done <<'L'
$slug = "page-3";~$slug ?? ""
$slug = "page-3";~$slug
$slug = "other";~$slug ?? ""
$slug = getenv("X") ?: "";~$slug ?? ""
$slug = rand(0, 1) ? "page-3" : null;~$slug ?? ""
$slug = getenv("X") ?: null;~$slug ?? ""
~$slug ?? ""
$x = getenv("X") ?: "";~$x . "a"
$x = ["k" => getenv("X") ?: ""];~$x["k"] ?? ""
L
