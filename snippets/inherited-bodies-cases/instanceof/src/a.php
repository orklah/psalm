<?php
class Base {
    /** @psalm-impure */
    public function show(string $v): void { if ($this instanceof Shown) { echo $v; } }
}
interface Shown {}
class Alpha extends Base {}
class Beta extends Base implements Shown {}
(new Alpha)->show("ok");
(new Beta)->show((string) $_GET["q"]);
