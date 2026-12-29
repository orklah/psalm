<?php

final class Ref
{
    public function code(): string { return ''; }
    public function value(): string { return ''; }
    public function partner(): Ref { return $this; }
}

final class Item
{
    public function kind(): Ref { return new Ref(); }
    public function otherKind(): Ref { return new Ref(); }
    public function site(): Ref { return new Ref(); }
    public function source(): Ref { return new Ref(); }
    public function number(): string { return ''; }
}

final class Rules
{
    public static function r01(Item $i): bool { return $i->number() === '1'; }
    public static function r02(Item $i): bool { return $i->number() === '2'; }
    public static function r03(Item $i): bool { return $i->number() === '3'; }
    public static function r04(Item $i): bool { return $i->number() === '4'; }
    public static function r05(Item $i): bool { return $i->number() === '5'; }
    public static function r06(Item $i): bool { return $i->number() === '6'; }
    public static function r07(Item $i): bool { return $i->number() === '7'; }
    public static function r08(Item $i): bool { return $i->number() === '8'; }
    public static function r09(Item $i): bool { return $i->number() === '9'; }
    public static function r10(Item $i): bool { return $i->number() === '10'; }
    public static function r11(Item $i): bool { return $i->number() === '11'; }
    public static function r12(Item $i): bool { return $i->number() === '12'; }
    public static function r13(Item $i): bool { return $i->number() === '13'; }
    public static function r14(Item $i): bool { return $i->number() === '14'; }
    public static function r15(Item $i): bool { return $i->number() === '15'; }
    public static function r16(Item $i): bool { return $i->number() === '16'; }
    public static function r17(Item $i): bool { return $i->number() === '17'; }
    public static function r18(Item $i): bool { return $i->number() === '18'; }
    public static function r19(Item $i): bool { return $i->number() === '19'; }
    public static function r20(Item $i): bool { return $i->number() === '20'; }
    public static function r21(Item $i): bool { return $i->number() === '21'; }

    public static function find(Item $i): Item { return $i; }
}

final class Job
{
    public function __construct(private Item $item) {}

    public function process(): string
    {
        switch (true) {
            case $this->item->otherKind()->code() === 'A1':
            case $this->item->otherKind()->code() === 'A2':
            case $this->item->otherKind()->code() === 'A3':
            case Rules::r01($this->item):
            case Rules::r02($this->item):
            case Rules::r03($this->item):
            case Rules::r04($this->item):
            case Rules::r05($this->item):
            case Rules::r06($this->item):
            case Rules::r07($this->item):
            case Rules::r08($this->item):
            case Rules::r09($this->item):
            case Rules::r10($this->item):
            case Rules::r11($this->item):
            case Rules::r12($this->item):
            case Rules::r13($this->item):
            case Rules::r14($this->item):
            case (Rules::r15($this->item) && Rules::find($this->item)->source()->partner()->value() === 'P1'):
            case (Rules::r16($this->item) && $this->item->site()->value() === 'S1'):
            case (Rules::r17($this->item) && $this->item->site()->value() === 'S1'):
            case (Rules::r18($this->item) && $this->item->site()->value() === 'S1'):
            case (in_array($this->item->kind()->code(), ['B1', 'B2', 'B3', 'B4'], true) && $this->item->site()->value() === 'S1'):
            case Rules::r19($this->item) && Rules::r20($this->item) && $this->item->site()->value() === 'S2':
                return 'a';
            case Rules::r21($this->item):
                return 'b';
            default:
                return 'c';
        }
    }
}