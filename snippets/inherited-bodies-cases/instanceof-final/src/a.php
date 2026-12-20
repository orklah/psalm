<?php
class Base {
    /** @psalm-impure */
    public function show(string $v): void { if ($this instanceof Shown) { echo $v; } }
}
interface Shown {}
final class Alpha extends Base {}
final class Beta extends Base implements Shown {}
(new Alpha)->show("ok");
(new Beta)->show((string) $_GET["q"]);
