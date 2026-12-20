<?php
class Base {
    protected string $text = "";
    /** @psalm-impure */
    public function share(string $v): void { Alpha::$last = $v; }
}
class Alpha extends Base { public static string $last = ""; }
class Beta extends Base { public static string $last = ""; }
(new Alpha)->share("ok");
(new Beta)->share((string) $_GET["q"]);
echo Alpha::$last;
