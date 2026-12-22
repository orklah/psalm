<?php
// Writes the snippets: long conditions, a match of constants, a switch filling a shape and a tokenizer loop.
$codes = [];
for ($i = 0; $i < 78; $i++) { $codes[] = "'" . chr(97 + intdiv($i, 26)) . chr(97 + $i % 26) . "'"; }
$list = implode(', ', $codes);
$s = <<<'PHP'
<?php
final class Kind { public const A = 'kind-a'; public const B = 'kind-b'; public const C = 'kind-c'; public const D = 'kind-d'; public const E = 'kind-e'; public const F = 'kind-f'; public const G = 'kind-g'; public const H = 'kind-h'; public const I = 'kind-i'; public const J = 'kind-j'; public const K = 'kind-k'; public const L = 'kind-l'; }
final class Zone { public const A = 'zone-a'; public const B = 'zone-b'; public const C = 'zone-c'; public const D = 'zone-d'; public const E = 'zone-e'; public const F = 'zone-f'; }
final class Env { public const LIVE = 'live'; public const TEST = 'test'; public const DEV = 'dev'; public const DEMO = 'demo'; public const LAB = 'lab'; }
final class Mode { public const A = 'mode-a'; public const B = 'mode-b'; public const C = 'mode-c'; public const D = 'mode-d'; }
class Item { public function code(): string { return ''; } public function id(): string { return ''; } }
class App {
    public static function get(): App { return new App(); }
    public function zone(): Item { return new Item(); }
    public function env(): string { return ''; }
    public function mode(): string { return ''; }
    public function isOpen(): bool { return true; }
    public static function accepts(Order $order): bool { return true; }
    public static function rejects(Order $order): bool { return true; }
    public static function log(string $channel, string $message): void {}
}
class Order {
    public function shop(): Item { return new Item(); }
    public function kind(): Item { return new Item(); }
    public function group(): Item { return new Item(); }
    public function owner(): Order { return $this; }
    public function isFree(): bool { return true; }
    public function number(): int { return 1; }
}
function check(Order $order, App $state): bool {
    $code = $order->shop()->code();
    $kind = $order->kind()->id();
    $kinds = [Kind::A, Kind::B];
    if (
        in_array($code, [%LIST%], true)
        || in_array(App::get()->zone()->code(), [Zone::A, Zone::B, Zone::C, Zone::D, Zone::E], true)
        || $order->group()->id() === 'group-a'
        || $order->group()->id() === 'group-b'
        || ($code === 'xa' && App::get()->env() === Env::LIVE)
        || (App::get()->env() === Env::TEST && App::accepts($order))
        || (App::get()->mode() === Mode::A)
        || (App::get()->env() === Env::DEV && $state->isOpen() === false)
        || (App::get()->env() === Env::DEV && $code === 'xb')
        || (App::get()->env() === Env::DEV && App::get()->mode() === Mode::B)
        || (App::get()->env() === Env::DEV && App::get()->mode() === Mode::C)
        || (App::get()->env() !== Env::DEMO && $code === 'xc')
        || (App::get()->env() === Env::DEV && in_array($kind, $kinds, true))
        || (in_array($order->owner()->shop()->code(), ['owner-a', 'owner-b'], true))
        || ($code === 'xd' && !App::rejects($order) && App::get()->zone()->code() !== Zone::F)
        || $order->isFree()
        || $order->shop()->id() === 'shop-a'
        || (App::get()->mode() === Mode::D && $code === 'xe')
        || ($order->owner()->group()->id() === 'group-c')
    ) {
        $ok = true;
    } else {
        if ($code === 'xf' && App::get()->env() === Env::TEST) {
            $ok = false;
            if (!App::get()->isOpen()) {
                $ok = true;
            }
        } elseif (in_array($code, ['xg', 'xh', 'xe', 'xi', 'xd'], true)) {
            if (in_array($order->kind()->id(), [Kind::C, Kind::D, Kind::E, Kind::F, Kind::G, Kind::H, Kind::I, Kind::J, Kind::K, Kind::L], true)) {
                $ok = true;
            } else {
                $ok = false;
                App::log('refused', $order->number() . "\t" . App::get()->env() . "\t" . $code . "\t" . $order->group()->id());
            }
        } elseif (in_array($code, ['xj', 'xa', 'xk', 'xl'], true) && App::get()->env() === Env::LAB) {
            $ok = false;
        } elseif ($code === 'xc' && App::get()->env() === Env::DEMO) {
            $ok = false;
        } elseif (in_array($code, ['xm', 'xg', 'xn', 'cz', 'xo', 'bn', 'xp'], true) && App::get()->zone()->code() === Zone::F) {
            $ok = false;
        } else {
            App::log('unknown', $order->number() . "\t" . App::get()->env() . "\t" . $code);
            $ok = true;
        }
    }
    return $ok;
}
PHP;
file_put_contents(__DIR__ . '/big-or/a.php', str_replace('%LIST%', $list, $s) . "\n");

mt_srand(3);
$keys = $tags = '';
for ($i = 0; $i < 230; $i++) { $keys .= "    public const K$i = 'document-type-number-$i';\n"; }
for ($i = 0; $i < 70; $i++) { $tags .= "    public const T$i = 'tag-number-$i';\n"; }
$sizes = [17,3,2,2,1,3,1,5,3,1,3,1,2,40,1,12,1,1,1,1,1,3,1,3,1,1,25,2,6,9,1,2,1,1,1,2,1,5,1,1,1,3,1,1,1,1,1];
$lens = [1,4,6,2,1,2,11,1,41,27,2,1,10,6,8,1,2,7,5,4,1,2,2,1,2,5,6,1,10,1,1,6,7,1,1,1,3,1,5,1,1,1,1,1,1,3,1];
$arms = '';
$k = 0;
foreach ($sizes as $a => $n) {
    $c = [];
    for ($i = 0; $i < $n; $i++) { $c[] = 'Doc::K' . $k++; }
    $v = [];
    for ($i = 0; $i < $lens[$a]; $i++) { $v[] = 'Tag::T' . mt_rand(0, 69); }
    $arms .= '        ' . implode(', ', $c) . ' => [' . implode(', ', $v) . "],\n";
}
file_put_contents(__DIR__ . '/match-consts/a.php', "<?php\nfinal class Doc {\n$keys}\nfinal class Tag {\n$tags}\n/** @return list<string> */\nfunction tags(string \$doc): array {\n    return match (\$doc) {\n$arms        default => [],\n    };\n}\n");

$init = $cases = $classes = '';
for ($i = 0; $i < 17; $i++) {
    $init .= "        'filter-$i' => [],\n";
    $classes .= "class Row$i extends Row { public function __construct(Db \$db) {} public function load(?int \$id, bool \$force = false): bool { return true; } public function label(): string { return ''; } }\n";
    $cases .= "                case 'filter-$i':\n                    \$row = new Row$i(\$db);\n                    foreach (\$values as \$value) {\n                        \$row->load((int) \$value);\n                        \$result[\$key][] = [\$value, \$row->label()];\n                    }\n                    break;\n";
}
for ($i = 17; $i < 34; $i++) { $init .= "        'filter-$i' => 'none',\n"; }
file_put_contents(__DIR__ . '/switch-fill/a.php', "<?php\nclass Db {}\nabstract class Row {}\n$classes/**\n * @param array<mixed> \$input\n * @return array<array-key, list<array{0: mixed, 1: string}>>\n */\nfunction labels(array \$input, Db \$db): array {\n    \$result = [\n$init    ];\n    \$filters = \$input['filters'];\n    \$extra = array_key_exists('extra', \$input) ? \$input['extra'] : [];\n    foreach (\$filters as \$key => \$values) {\n        if (array_key_exists(\$key, \$extra)) {\n            \$result['extra-' . \$key] = \$extra[\$key];\n        }\n        if (!empty(\$values)) {\n            switch (\$key) {\n$cases            }\n        }\n    }\n    return \$result;\n}\n");

file_put_contents(__DIR__ . '/tokenizer/a.php', <<<'PHP'
<?php
/** @psalm-pure */
function normalize(string $sql): string {
    $digits = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '0'];
    $signs = ['-', '+'];
    $blanks = [' ', "\t", "\r", "\n"];
    $out = '';
    $char = '';
    $in_string = false;
    $quote = '';
    $in_number = false;
    $length = strlen($sql);
    for ($i = 0; $i < $length; $i++) {
        $previous = $char;
        $char = substr($sql, $i, 1);
        $next = substr($sql, $i + 1, 1);
        if ($in_string) {
            if ($char === $quote) {
                $in_string = false;
            }
        } elseif ($in_number) {
            if (!in_array($char, $digits, true)) {
                $in_number = false;
                $out .= $char;
            }
        } elseif ($char === "'") {
            $in_string = true;
            $quote = $char;
            $out .= ':string';
        } else {
            if (in_array($char, $digits, true)) {
                $in_number = true;
                $out .= ':number';
            } else {
                if (in_array($char, $signs, true) && in_array($next, $digits, true) && in_array($previous, $digits, true)) {
                    $in_number = true;
                    $out .= ':number';
                } else {
                    if (in_array($char, $signs, true) && in_array($next, $digits, true) && in_array($previous, $blanks, true)) {
                        $in_number = true;
                        $out .= ':number';
                    } else {
                        $out .= $char;
                    }
                }
            }
        }
    }
    return $out;
}

PHP);
foreach (['big-or', 'match-consts', 'switch-fill', 'tokenizer'] as $d) {
    file_put_contents(__DIR__ . "/$d/psalm.xml", str_replace('findUnusedCode="true"', 'findUnusedCode="false"', file_get_contents(__DIR__ . '/../large-literals/switch/psalm.xml')));
}
