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
        in_array($code, ['aa', 'ab', 'ac', 'ad', 'ae', 'af', 'ag', 'ah', 'ai', 'aj', 'ak', 'al', 'am', 'an', 'ao', 'ap', 'aq', 'ar', 'as', 'at', 'au', 'av', 'aw', 'ax', 'ay', 'az', 'ba', 'bb', 'bc', 'bd', 'be', 'bf', 'bg', 'bh', 'bi', 'bj', 'bk', 'bl', 'bm', 'bn', 'bo', 'bp', 'bq', 'br', 'bs', 'bt', 'bu', 'bv', 'bw', 'bx', 'by', 'bz', 'ca', 'cb', 'cc', 'cd', 'ce', 'cf', 'cg', 'ch', 'ci', 'cj', 'ck', 'cl', 'cm', 'cn', 'co', 'cp', 'cq', 'cr', 'cs', 'ct', 'cu', 'cv', 'cw', 'cx', 'cy', 'cz'], true)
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
