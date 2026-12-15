<?php

// Bytes and time per record of the ways PHP can hold the states of the taint resolution. One layout per process:
// php micro.php <layout> <records>; prints one tab-separated line. `php micro.php` runs them all.

declare(strict_types=1);

final class StateObject
{
    public function __construct(
        public string $node,
        public int $key,
        public int $kept,
        public int $added,
        public int $first,
        public int $path_type,
    ) {
    }
}

final class PairObject
{
    /** @param list<int> $a @param list<int> $b */
    public function __construct(public array $a, public array $b)
    {
    }
}

const STATES = [
    'lists6', 'object', 'smallarray', 'spl6', 'spl6step', 'chunked6', 'flatlist', 'lists5packed', 'cold2sealed',
    'cold1sealed', 'allstrings',
];
const NESTED = [
    'ids-nested', 'ids-flat', 'pair-array', 'pair-object', 'pair-lists', 'set4-hash', 'set4-list', 'set4-string',
    'set4-flat', 'tuple5-array', 'tuple5-object',
];

if ($argc < 2) {
    echo "layout\trecords\tphp_B/rec\tpeak_B/rec\trss_B/rec\tappend_ns\tread_ns\n";
    foreach (STATES as $layout) {
        foreach ([2097152, 2760000] as $n) {
            passthru(PHP_BINARY . ' ' . escapeshellarg(__FILE__) . " $layout $n");
        }
    }
    foreach (NESTED as $layout) {
        $n = str_starts_with($layout, 'ids') ? 2760000 : 131072;
        passthru(PHP_BINARY . ' ' . escapeshellarg(__FILE__) . " $layout $n");
    }
    exit;
}

function rss(): int
{
    preg_match('/VmRSS:\s+(\d+)/', (string) file_get_contents('/proc/self/status'), $m);
    return (int) $m[1] * 1024;
}

$layout = $argv[1];
$n = (int) $argv[2];
$nodes = [];
for ($i = 0; $i < 132000; $i++) {
    $nodes[] = 'node-' . $i . '-' . str_repeat('x', 30);
}
mt_srand(1);
// positions read: random, but as the walk does, in an order with some locality
$order = [];
for ($i = 0; $i < 1000000; $i++) {
    $order[] = mt_rand(0, $n - 1);
}
$a = $b = $c = $d = $e = $f = [];
$sum = 0;
gc_disable();
$rss = rss();
$mem = memory_get_usage();
memory_reset_peak_usage();
$t = hrtime(true);

switch ($layout) {
    case 'lists6':
        for ($i = 0; $i < $n; $i++) {
            $a[] = $nodes[$i % 132000]; $b[] = $i << 3; $c[] = $i & 255; $d[] = $i & 511; $e[] = $i << 32 | $i; $f[] = $i & 1023;
        }
        break;
    case 'object':
        for ($i = 0; $i < $n; $i++) {
            $a[] = new StateObject($nodes[$i % 132000], $i << 3, $i & 255, $i & 511, $i << 32 | $i, $i & 1023);
        }
        break;
    case 'smallarray':
        for ($i = 0; $i < $n; $i++) {
            $a[] = [$nodes[$i % 132000], $i << 3, $i & 255, $i & 511, $i << 32 | $i, $i & 1023];
        }
        break;
    case 'spl6':
    case 'spl6step':
        $size = $layout === 'spl6' ? 8 : 65536;
        $a = new SplFixedArray($size); $b = new SplFixedArray($size); $c = new SplFixedArray($size);
        $d = new SplFixedArray($size); $e = new SplFixedArray($size); $f = new SplFixedArray($size);
        for ($i = 0; $i < $n; $i++) {
            if ($i === $size) {
                $size = $layout === 'spl6' ? $size * 2 : $size + 65536;
                $a->setSize($size); $b->setSize($size); $c->setSize($size);
                $d->setSize($size); $e->setSize($size); $f->setSize($size);
            }
            $a[$i] = $nodes[$i % 132000]; $b[$i] = $i << 3; $c[$i] = $i & 255; $d[$i] = $i & 511; $e[$i] = $i << 32 | $i; $f[$i] = $i & 1023;
        }
        break;
    case 'chunked6':
        for ($i = 0; $i < $n; $i++) {
            $k = $i >> 12;
            $a[$k][] = $nodes[$i % 132000]; $b[$k][] = $i << 3; $c[$k][] = $i & 255; $d[$k][] = $i & 511; $e[$k][] = $i << 32 | $i; $f[$k][] = $i & 1023;
        }
        break;
    case 'flatlist':
        for ($i = 0; $i < $n; $i++) {
            $a[] = $nodes[$i % 132000]; $a[] = $i << 3; $a[] = $i & 255; $a[] = $i & 511; $a[] = $i << 32 | $i; $a[] = $i & 1023;
        }
        break;
    case 'lists5packed': // node number and path type in one int
        for ($i = 0; $i < $n; $i++) {
            $a[] = ($i % 132000) << 32 | $i & 1023; $b[] = $i << 3; $c[] = $i & 255; $d[] = $i & 511; $e[] = $i << 32 | $i;
        }
        break;
    case 'cold1sealed': // the path types alone in strings
    case 'cold2sealed': // the two fields only the report reads in strings, 4096 states each
        $e2 = $f2 = [];
        $both = $layout === 'cold2sealed';
        for ($i = 0; $i < $n; $i++) {
            $a[] = $nodes[$i % 132000]; $b[] = $i << 3; $c[] = $i & 255; $d[] = $i & 511; $e[] = $i << 32 | $i; $f[] = $i & 1023;
            if (($i & 4095) === 4095) {
                if ($both) {
                    $e2[] = pack('q*', ...$e);
                    $e = [];
                }
                $f2[] = pack('l*', ...$f);
                $f = [];
            }
        }
        break;
    case 'allstrings':
        $s = [];
        for ($i = 0; $i < $n; $i++) {
            $a[] = pack('lqqqql', $i % 132000, $i << 3, $i & 255, $i & 511, $i << 32 | $i, $i & 1023);
            if (($i & 4095) === 4095) {
                $s[] = implode('', $a);
                $a = [];
            }
        }
        break;
    case 'ids-nested': // 132k nodes, the first ones with far more states
    case 'ids-flat':
        $flat = $layout === 'ids-flat';
        for ($i = 0; $i < $n; $i++) {
            $node = $i < 132000 ? $i : ($i * 2654435761 % 132000) * ($i % 7) % 132000 >> ($i % 5);
            if ($flat) {
                $a[($i & 0xFFFFF) << 40 | ($i >> 3) << 18 | $node] = $i;
            } else {
                $a[$nodes[$node]][$i << 10] = $i;
            }
        }
        break;
    case 'pair-array':
        for ($i = 0; $i < $n; $i++) { $l = $order; $a[] = [$l, $l]; }
        break;
    case 'pair-object':
        for ($i = 0; $i < $n; $i++) { $l = $order; $a[] = new PairObject($l, $l); }
        break;
    case 'pair-lists':
        for ($i = 0; $i < $n; $i++) { $l = $order; $a[] = $l; $b[] = $l; }
        break;
    case 'set4-hash':
        for ($i = 0; $i < $n; $i++) { for ($j = 0; $j < 4; $j++) { $a[$i][$i * 7 + $j * 100 + 50] = true; } }
        break;
    case 'set4-list':
        for ($i = 0; $i < $n; $i++) { for ($j = 0; $j < 4; $j++) { $a[$i][] = $i * 7 + $j * 100 + 50; } }
        break;
    case 'set4-string':
        for ($i = 0; $i < $n; $i++) { $a[$i] = ''; for ($j = 0; $j < 4; $j++) { $a[$i] .= pack('V', $i * 7 + $j * 100 + 50); } }
        break;
    case 'set4-flat':
        for ($i = 0; $i < $n; $i++) { for ($j = 0; $j < 4; $j++) { $a[($i * 7 + $j * 100 + 50) << 32 | $i] = true; } }
        break;
    case 'tuple5-array':
        for ($i = 0; $i < $n; $i++) { $a[] = [$nodes[$i], $i, $i, $i, $i]; }
        break;
    case 'tuple5-object':
        for ($i = 0; $i < $n; $i++) { $a[] = new StateObject($nodes[$i], $i, $i, $i, $i, 0); }
        break;
}

$append = (hrtime(true) - $t) / $n;
$used = memory_get_usage() - $mem;
$peak = memory_get_peak_usage() - $mem;
gc_mem_caches();
$resident = rss() - $rss;

// what walk() and walkEdges() read of a state: its node, key, kept and added taints; the empty loop is taken off
$t = hrtime(true);
foreach ($order as $i) { $sum += $i; }
$empty = hrtime(true) - $t;
$read = null;
$t = hrtime(true);
switch ($layout) {
    case 'lists6':
    case 'cold1sealed':
    case 'cold2sealed':
    case 'spl6':
    case 'spl6step':
        foreach ($order as $i) { $sum += $i; $x = $a[$i]; $sum += $b[$i] + $c[$i] + $d[$i]; }
        $read = hrtime(true) - $t;
        break;
    case 'object':
        foreach ($order as $i) { $sum += $i; $o = $a[$i]; $x = $o->node; $sum += $o->key + $o->kept + $o->added; }
        $read = hrtime(true) - $t;
        break;
    case 'smallarray':
        foreach ($order as $i) { $sum += $i; $x = $a[$i][0]; $sum += $a[$i][1] + $a[$i][2] + $a[$i][3]; }
        $read = hrtime(true) - $t;
        break;
    case 'chunked6':
        foreach ($order as $i) { $sum += $i; $k = $i >> 12; $j = $i & 4095; $x = $a[$k][$j]; $sum += $b[$k][$j] + $c[$k][$j] + $d[$k][$j]; }
        $read = hrtime(true) - $t;
        break;
    case 'flatlist':
        foreach ($order as $i) { $sum += $i; $j = $i * 6; $x = $a[$j]; $sum += $a[$j + 1] + $a[$j + 2] + $a[$j + 3]; }
        $read = hrtime(true) - $t;
        break;
    case 'lists5packed':
        foreach ($order as $i) { $sum += $i; $x = $nodes[$a[$i] >> 32]; $sum += $b[$i] + $c[$i] + $d[$i]; }
        $read = hrtime(true) - $t;
        break;
    case 'allstrings':
        foreach ($order as $i) {
            $sum += $i;
            if (!isset($s[$i >> 12])) { continue; }
            $r = unpack('l1n/q3v', $s[$i >> 12], ($i & 4095) * 40);
            $x = $nodes[$r['n']]; $sum += $r['v1'] + $r['v2'] + $r['v3'];
        }
        $read = hrtime(true) - $t;
        break;
    case 'ids-nested':
        foreach ($order as $i) {
            $node = $i < 132000 ? $i : ($i * 2654435761 % 132000) * ($i % 7) % 132000 >> ($i % 5);
            $sum += $i; $sum += $a[$nodes[$node]][$i << 10];
        }
        $read = hrtime(true) - $t;
        break;
    case 'ids-flat':
        foreach ($order as $i) {
            $node = $i < 132000 ? $i : ($i * 2654435761 % 132000) * ($i % 7) % 132000 >> ($i % 5);
            $sum += $i; $sum += $a[($i & 0xFFFFF) << 40 | ($i >> 3) << 18 | $node];
        }
        $read = hrtime(true) - $t;
        break;
    case 'pair-array':
        foreach ($order as $i) { $sum += $i; [$x, $y] = $a[$i]; }
        $read = hrtime(true) - $t;
        break;
    case 'pair-object':
        foreach ($order as $i) { $sum += $i; $o = $a[$i]; $x = $o->a; $y = $o->b; }
        $read = hrtime(true) - $t;
        break;
    case 'pair-lists':
        foreach ($order as $i) { $sum += $i; $x = $a[$i]; $y = $b[$i]; }
        $read = hrtime(true) - $t;
        break;
}

printf(
    "%s\t%d\t%.1f\t%.1f\t%.1f\t%.0f\t%s\n",
    $layout,
    $n,
    $used / $n,
    $peak / $n,
    $resident / $n,
    $append,
    $read === null ? '-' : sprintf('%.0f', ($read - $empty) / count($order)),
);
