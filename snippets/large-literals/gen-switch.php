<?php
// switch (true) with a long fall-through group mixing calls, comparisons and conjunctions
$o = "<?php\nfinal class Tag { public function code(): string { return ''; } public function value(): string { return ''; } }\n"
    . "final class Shape { public function no(): int { return 0; } public function tag(): Tag { return new Tag(); } public function place(): Tag { return new Tag(); } }\n"
    . "final class Check {\n";
for ($i = 1; $i <= 27; $i++) {
    $o .= "    public static function c$i(Shape \$s): bool { return \$s->no() === $i; }\n";
}
$o .= "}\nfinal class Router {\n    private Shape \$shape;\n    public function __construct(Shape \$shape) { \$this->shape = \$shape; }\n"
    . "    private function log(string \$s): void { echo \$s; }\n    public function route(bool \$end): void {\n        switch (true) {\n";
foreach (['L', 'M', 'N'] as $x) {
    $o .= "            case \$this->shape->tag()->code() === '$x':\n";
}
for ($i = 1; $i <= 14; $i++) {
    $o .= "            case Check::c$i(\$this->shape):\n";
}
for ($i = 15; $i <= 18; $i++) {
    $o .= "            case Check::c$i(\$this->shape) && \$this->shape->place()->value() === 'P':\n";
}
$o .= "            case in_array(\$this->shape->tag()->code(), ['Q', 'R', 'S', 'T'], true) && \$this->shape->place()->value() === 'P':\n"
    . "            case Check::c19(\$this->shape) && Check::c20(\$this->shape) && \$this->shape->place()->value() === 'U':\n"
    . "                \$this->log('first');\n                if (Check::c13(\$this->shape) || Check::c12(\$this->shape)) { \$this->log('a'); } else { \$this->log('b'); }\n"
    . "                if (\$end) { \$this->log('end'); }\n                break;\n";
for ($i = 21; $i <= 27; $i++) {
    $o .= "            case Check::c$i(\$this->shape):\n                \$this->log('r$i');\n                if (\$end) { \$this->log('end'); }\n                break;\n";
}
$o .= "            default:\n                \$this->log('none');\n        }\n    }\n}\n";
file_put_contents($argv[1], $o);
