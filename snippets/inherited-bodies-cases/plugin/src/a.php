<?php
class Base {
    protected string $text = "";
    public function get(): string { return $this->text; }
}
class Alpha extends Base {}
class Beta extends Base {}
echo (new Alpha)->get();
echo (new Beta)->get();
