<?php // genswitch.php <subject form> <labels>: a function with one switch whose labels fall through to one body
[, $form, $n] = $argv;
$subject = match ($form) { 'var' => '$v', 'offset' => "\$_GET['a']", 'item' => "\$r['a']", 'prop' => '$this->p', 'coalesce' => "\$v ?? ''", 'offset-coalesce' => "\$_GET['a'] ?? ''", 'concat' => "'a' . \$v", 'call' => 'strtolower($v)', 'cast' => '(string) $v', 'ternary' => '$n ? $v : $w' };
$param = $form === 'coalesce' ? '?string $v' : 'string $v';
echo "<?php\nclass A {\n    public string \$p = '';\n    /** @param array{a: string} \$r */\n    public function f($param, string \$w, int \$n, array \$r): int {\n        \$x = 0;\n        switch ($subject) {\n";
for ($i = 0; $i < (int) $n; $i++) echo "            case 'label-$i':\n";
echo "                \$x = 1;\n                break;\n        }\n        return \$x;\n    }\n}\n";
