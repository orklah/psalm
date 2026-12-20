<?php // php inherited-bodies-matrix.php <dir>: a body naming one of three sibling classes T, run with a tainted value on one of them
$dir = $argv[1];
@mkdir("$dir/src", 0777, true);
copy(__DIR__ . '/inherited-bodies-cases/named-subclass/psalm.xml', "$dir/psalm.xml");
$bodies = [
    'static-prop' => 'T::$last = $v;',
    'static-call' => 'T::keep($v);',
    'this-method-type' => '$this->make()->put($v);',
    'new' => '(new T)->put($v);',
    'function-type' => 'make()->put($v);',
    'dispatch' => 'other()->put($v);',
    'string-class' => '$c = "NS\\\\T"; $c::keep($v);',
    'this-prop-type' => '$this->peer->put($v);',
    'protected' => 'make()->prot($v);',
    'own-state' => '$this->text = $v;',
    'class-const-loop' => 'foreach ([T::class] as $c) { $c::keep($v); }',
    'other-instanceof' => '$o = other(); if ($o instanceof T) { $o->put($v); }',
    'key-removed' => '$a = ["k" => $v, "l" => $this->text]; unset($a["l"]); $this->text = implode("", $a);',
    'callable' => 'array_map([T::class, "keep"], [$v]);',
    'property-of-other' => '$o = make(); $o->own = $v; echo $o->own;',
    'object-param' => 'take(make(), $v);',
];
foreach ($bodies as $name => $body) {
    foreach (['Alpha', 'Beta', 'Gamma'] as $t) {
        foreach (['Alpha', 'Beta', 'Gamma'] as $x) {
            $ns = 'N' . str_replace('-', '', ucwords($name, '-')) . "To{$t}From$x";
            $code = "<?php\nnamespace $ns;\nclass Base {\n    protected string \$text = '';\n    public string \$own = '';\n    protected T \$peer;\n"
                . "    public function __construct() { \$this->peer = make(); }\n"
                . "    protected function make(): T { return make(); }\n"
                . "    /** @psalm-impure */\n    public function run(string \$v): void { $body }\n"
                . "    public function get(): string { return \$this->text; }\n"
                . "    /** @psalm-impure */\n    public function put(string \$v): void {}\n"
                . "    /** @psalm-impure */\n    protected function prot(string \$v): void {}\n}\n";
            foreach (['Alpha', 'Beta', 'Gamma'] as $c) {
                $code .= "class $c extends Base {\n    public static string \$last = '';\n    /** @psalm-impure */\n"
                    . "    public static function keep(string \$v): void { " . ($c === $t ? 'echo $v; ' : '') . "}\n"
                    . ($c === $t ? "    /** @psalm-impure */\n    public function put(string \$v): void { echo \$v; }\n"
                        . "    /** @psalm-impure */\n    protected function prot(string \$v): void { echo \$v; }\n" : '') . "}\n";
            }
            $code .= "function make(): T { return new T; }\nfunction other(): Base { return rand() ? new Alpha : new Gamma; }\n"
                . "/** @psalm-impure */\nfunction take(T \$o, string \$v): void { \$o->put(\$v); }\n";
            foreach (['Alpha', 'Beta', 'Gamma'] as $c) {
                $l = strtolower($c);
                $code .= "\$$l = new $c;\n\${$l}->run(" . ($c === $x ? '(string) $_GET["q"]' : '"ok"') . ");\n";
            }
            foreach (['Alpha', 'Beta', 'Gamma'] as $c) {
                $l = strtolower($c);
                $code .= "echo $c::\$last;\necho \${$l}->get();\n";
            }
            $code = preg_replace('/\bT\b/', $t, str_replace('NS\\\\T', "$ns\\\\T", $code));
            file_put_contents("$dir/src/$ns.php", $code);
        }
    }
}
