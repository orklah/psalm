#!/bin/bash
# psalmdev.sh fichier.php [version de PHP] : crée un extrait psalm.dev et montre ses résultats
r=$(curl -sS -m 40 https://psalm.dev/add_code --data-urlencode "code@$(cygpath -m "$1")" --data-urlencode 'settings={"unused_variables":false,"memoize_properties":true}' --data-urlencode "php=${2:-8.4}" --data-urlencode level=1)
h=${r##*/}; echo "https://psalm.dev/r/$h"
for i in 1 2 3; do o=$(curl -sS -m 40 "https://psalm.dev/r/$h/results") && [ -n "$o" ] && break; done
printf '%s' "$o" | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach($d["results"]??[] as $i) echo "  l.",$i["line_from"]," ",$i["type"],": ",$i["message"],"\n"; if(!isset($d["results"])) echo substr(json_encode($d),0,300),"\n"; elseif(!$d["results"]) echo "  aucune issue\n";'
