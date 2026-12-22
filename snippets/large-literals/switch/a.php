<?php
final class Tag { public function code(): string { return ''; } public function value(): string { return ''; } }
final class Shape { public function no(): int { return 0; } public function tag(): Tag { return new Tag(); } public function place(): Tag { return new Tag(); } }
final class Check {
    public static function c1(Shape $s): bool { return $s->no() === 1; }
    public static function c2(Shape $s): bool { return $s->no() === 2; }
    public static function c3(Shape $s): bool { return $s->no() === 3; }
    public static function c4(Shape $s): bool { return $s->no() === 4; }
    public static function c5(Shape $s): bool { return $s->no() === 5; }
    public static function c6(Shape $s): bool { return $s->no() === 6; }
    public static function c7(Shape $s): bool { return $s->no() === 7; }
    public static function c8(Shape $s): bool { return $s->no() === 8; }
    public static function c9(Shape $s): bool { return $s->no() === 9; }
    public static function c10(Shape $s): bool { return $s->no() === 10; }
    public static function c11(Shape $s): bool { return $s->no() === 11; }
    public static function c12(Shape $s): bool { return $s->no() === 12; }
    public static function c13(Shape $s): bool { return $s->no() === 13; }
    public static function c14(Shape $s): bool { return $s->no() === 14; }
    public static function c15(Shape $s): bool { return $s->no() === 15; }
    public static function c16(Shape $s): bool { return $s->no() === 16; }
    public static function c17(Shape $s): bool { return $s->no() === 17; }
    public static function c18(Shape $s): bool { return $s->no() === 18; }
    public static function c19(Shape $s): bool { return $s->no() === 19; }
    public static function c20(Shape $s): bool { return $s->no() === 20; }
    public static function c21(Shape $s): bool { return $s->no() === 21; }
    public static function c22(Shape $s): bool { return $s->no() === 22; }
    public static function c23(Shape $s): bool { return $s->no() === 23; }
    public static function c24(Shape $s): bool { return $s->no() === 24; }
    public static function c25(Shape $s): bool { return $s->no() === 25; }
    public static function c26(Shape $s): bool { return $s->no() === 26; }
    public static function c27(Shape $s): bool { return $s->no() === 27; }
}
final class Router {
    private Shape $shape;
    public function __construct(Shape $shape) { $this->shape = $shape; }
    private function log(string $s): void { echo $s; }
    public function route(bool $end): void {
        switch (true) {
            case $this->shape->tag()->code() === 'L':
            case $this->shape->tag()->code() === 'M':
            case $this->shape->tag()->code() === 'N':
            case Check::c1($this->shape):
            case Check::c2($this->shape):
            case Check::c3($this->shape):
            case Check::c4($this->shape):
            case Check::c5($this->shape):
            case Check::c6($this->shape):
            case Check::c7($this->shape):
            case Check::c8($this->shape):
            case Check::c9($this->shape):
            case Check::c10($this->shape):
            case Check::c11($this->shape):
            case Check::c12($this->shape):
            case Check::c13($this->shape):
            case Check::c14($this->shape):
            case Check::c15($this->shape) && $this->shape->place()->value() === 'P':
            case Check::c16($this->shape) && $this->shape->place()->value() === 'P':
            case Check::c17($this->shape) && $this->shape->place()->value() === 'P':
            case Check::c18($this->shape) && $this->shape->place()->value() === 'P':
            case in_array($this->shape->tag()->code(), ['Q', 'R', 'S', 'T'], true) && $this->shape->place()->value() === 'P':
            case Check::c19($this->shape) && Check::c20($this->shape) && $this->shape->place()->value() === 'U':
                $this->log('first');
                if (Check::c13($this->shape) || Check::c12($this->shape)) { $this->log('a'); } else { $this->log('b'); }
                if ($end) { $this->log('end'); }
                break;
            case Check::c21($this->shape):
                $this->log('r21');
                if ($end) { $this->log('end'); }
                break;
            case Check::c22($this->shape):
                $this->log('r22');
                if ($end) { $this->log('end'); }
                break;
            case Check::c23($this->shape):
                $this->log('r23');
                if ($end) { $this->log('end'); }
                break;
            case Check::c24($this->shape):
                $this->log('r24');
                if ($end) { $this->log('end'); }
                break;
            case Check::c25($this->shape):
                $this->log('r25');
                if ($end) { $this->log('end'); }
                break;
            case Check::c26($this->shape):
                $this->log('r26');
                if ($end) { $this->log('end'); }
                break;
            case Check::c27($this->shape):
                $this->log('r27');
                if ($end) { $this->log('end'); }
                break;
            default:
                $this->log('none');
        }
    }
}
