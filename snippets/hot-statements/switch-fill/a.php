<?php
class Db {}
abstract class Row {}
class Row0 extends Row { public function __construct(Db $db) {} public function load(?int $id, bool $force = false): bool { return true; } public function label(): string { return ''; } }
class Row1 extends Row { public function __construct(Db $db) {} public function load(?int $id, bool $force = false): bool { return true; } public function label(): string { return ''; } }
class Row2 extends Row { public function __construct(Db $db) {} public function load(?int $id, bool $force = false): bool { return true; } public function label(): string { return ''; } }
class Row3 extends Row { public function __construct(Db $db) {} public function load(?int $id, bool $force = false): bool { return true; } public function label(): string { return ''; } }
class Row4 extends Row { public function __construct(Db $db) {} public function load(?int $id, bool $force = false): bool { return true; } public function label(): string { return ''; } }
class Row5 extends Row { public function __construct(Db $db) {} public function load(?int $id, bool $force = false): bool { return true; } public function label(): string { return ''; } }
class Row6 extends Row { public function __construct(Db $db) {} public function load(?int $id, bool $force = false): bool { return true; } public function label(): string { return ''; } }
class Row7 extends Row { public function __construct(Db $db) {} public function load(?int $id, bool $force = false): bool { return true; } public function label(): string { return ''; } }
class Row8 extends Row { public function __construct(Db $db) {} public function load(?int $id, bool $force = false): bool { return true; } public function label(): string { return ''; } }
class Row9 extends Row { public function __construct(Db $db) {} public function load(?int $id, bool $force = false): bool { return true; } public function label(): string { return ''; } }
class Row10 extends Row { public function __construct(Db $db) {} public function load(?int $id, bool $force = false): bool { return true; } public function label(): string { return ''; } }
class Row11 extends Row { public function __construct(Db $db) {} public function load(?int $id, bool $force = false): bool { return true; } public function label(): string { return ''; } }
class Row12 extends Row { public function __construct(Db $db) {} public function load(?int $id, bool $force = false): bool { return true; } public function label(): string { return ''; } }
class Row13 extends Row { public function __construct(Db $db) {} public function load(?int $id, bool $force = false): bool { return true; } public function label(): string { return ''; } }
class Row14 extends Row { public function __construct(Db $db) {} public function load(?int $id, bool $force = false): bool { return true; } public function label(): string { return ''; } }
class Row15 extends Row { public function __construct(Db $db) {} public function load(?int $id, bool $force = false): bool { return true; } public function label(): string { return ''; } }
class Row16 extends Row { public function __construct(Db $db) {} public function load(?int $id, bool $force = false): bool { return true; } public function label(): string { return ''; } }
/**
 * @param array<mixed> $input
 * @return array<array-key, list<array{0: mixed, 1: string}>>
 */
function labels(array $input, Db $db): array {
    $result = [
        'filter-0' => [],
        'filter-1' => [],
        'filter-2' => [],
        'filter-3' => [],
        'filter-4' => [],
        'filter-5' => [],
        'filter-6' => [],
        'filter-7' => [],
        'filter-8' => [],
        'filter-9' => [],
        'filter-10' => [],
        'filter-11' => [],
        'filter-12' => [],
        'filter-13' => [],
        'filter-14' => [],
        'filter-15' => [],
        'filter-16' => [],
        'filter-17' => 'none',
        'filter-18' => 'none',
        'filter-19' => 'none',
        'filter-20' => 'none',
        'filter-21' => 'none',
        'filter-22' => 'none',
        'filter-23' => 'none',
        'filter-24' => 'none',
        'filter-25' => 'none',
        'filter-26' => 'none',
        'filter-27' => 'none',
        'filter-28' => 'none',
        'filter-29' => 'none',
        'filter-30' => 'none',
        'filter-31' => 'none',
        'filter-32' => 'none',
        'filter-33' => 'none',
    ];
    $filters = $input['filters'];
    $extra = array_key_exists('extra', $input) ? $input['extra'] : [];
    foreach ($filters as $key => $values) {
        if (array_key_exists($key, $extra)) {
            $result['extra-' . $key] = $extra[$key];
        }
        if (!empty($values)) {
            switch ($key) {
                case 'filter-0':
                    $row = new Row0($db);
                    foreach ($values as $value) {
                        $row->load((int) $value);
                        $result[$key][] = [$value, $row->label()];
                    }
                    break;
                case 'filter-1':
                    $row = new Row1($db);
                    foreach ($values as $value) {
                        $row->load((int) $value);
                        $result[$key][] = [$value, $row->label()];
                    }
                    break;
                case 'filter-2':
                    $row = new Row2($db);
                    foreach ($values as $value) {
                        $row->load((int) $value);
                        $result[$key][] = [$value, $row->label()];
                    }
                    break;
                case 'filter-3':
                    $row = new Row3($db);
                    foreach ($values as $value) {
                        $row->load((int) $value);
                        $result[$key][] = [$value, $row->label()];
                    }
                    break;
                case 'filter-4':
                    $row = new Row4($db);
                    foreach ($values as $value) {
                        $row->load((int) $value);
                        $result[$key][] = [$value, $row->label()];
                    }
                    break;
                case 'filter-5':
                    $row = new Row5($db);
                    foreach ($values as $value) {
                        $row->load((int) $value);
                        $result[$key][] = [$value, $row->label()];
                    }
                    break;
                case 'filter-6':
                    $row = new Row6($db);
                    foreach ($values as $value) {
                        $row->load((int) $value);
                        $result[$key][] = [$value, $row->label()];
                    }
                    break;
                case 'filter-7':
                    $row = new Row7($db);
                    foreach ($values as $value) {
                        $row->load((int) $value);
                        $result[$key][] = [$value, $row->label()];
                    }
                    break;
                case 'filter-8':
                    $row = new Row8($db);
                    foreach ($values as $value) {
                        $row->load((int) $value);
                        $result[$key][] = [$value, $row->label()];
                    }
                    break;
                case 'filter-9':
                    $row = new Row9($db);
                    foreach ($values as $value) {
                        $row->load((int) $value);
                        $result[$key][] = [$value, $row->label()];
                    }
                    break;
                case 'filter-10':
                    $row = new Row10($db);
                    foreach ($values as $value) {
                        $row->load((int) $value);
                        $result[$key][] = [$value, $row->label()];
                    }
                    break;
                case 'filter-11':
                    $row = new Row11($db);
                    foreach ($values as $value) {
                        $row->load((int) $value);
                        $result[$key][] = [$value, $row->label()];
                    }
                    break;
                case 'filter-12':
                    $row = new Row12($db);
                    foreach ($values as $value) {
                        $row->load((int) $value);
                        $result[$key][] = [$value, $row->label()];
                    }
                    break;
                case 'filter-13':
                    $row = new Row13($db);
                    foreach ($values as $value) {
                        $row->load((int) $value);
                        $result[$key][] = [$value, $row->label()];
                    }
                    break;
                case 'filter-14':
                    $row = new Row14($db);
                    foreach ($values as $value) {
                        $row->load((int) $value);
                        $result[$key][] = [$value, $row->label()];
                    }
                    break;
                case 'filter-15':
                    $row = new Row15($db);
                    foreach ($values as $value) {
                        $row->load((int) $value);
                        $result[$key][] = [$value, $row->label()];
                    }
                    break;
                case 'filter-16':
                    $row = new Row16($db);
                    foreach ($values as $value) {
                        $row->load((int) $value);
                        $result[$key][] = [$value, $row->label()];
                    }
                    break;
            }
        }
    }
    return $result;
}
