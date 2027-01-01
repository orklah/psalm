<?php
// php gen.php <dir> <callers> <classes> <methods>: callers of $message->$name(), and as many classes extending the vendor class
[, $dir, $callers, $classes, $methods] = $argv;
@mkdir("$dir/src", 0777, true); @mkdir("$dir/lib");
file_put_contents("$dir/lib/Message.php", "<?php\n\nabstract class Message\n{\n}\n");
$c = "<?php\n\nfinal class Callers\n{\n";
for ($i = 0; $i < $callers; $i++) $c .= "    public function c$i(Message \$message, string \$name): void\n    {\n        \$message->\$name();\n    }\n\n";
file_put_contents("$dir/src/Callers.php", $c . "}\n");
for ($i = 0; $i < $classes; $i++) {
    $c = "<?php\n\nfinal class M$i extends Message\n{\n";
    for ($j = 0; $j < $methods; $j++) $c .= "    public function m$j(): void\n    {\n    }\n\n";
    file_put_contents("$dir/src/M$i.php", $c . "}\n");
}
file_put_contents("$dir/psalm.xml", '<?xml version="1.0"?><psalm errorLevel="8" runTaintAnalysis="false" findUnusedCode="true"><projectFiles><directory name="src"/></projectFiles><extraFiles><directory name="lib"/></extraFiles></psalm>');
