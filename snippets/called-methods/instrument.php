<?php
// With $MUTATIONS_DUMP set, Psalm writes there what every method writes once Populator has propagated it
$file = $argv[1];
$code = file_get_contents($file);
$line = "        \$this->addStaticPropertyMutationsOfCalledMethods();\n";
$code = str_replace($line, $line . <<<'P'
        if (getenv('MUTATIONS_DUMP')) {
            $lines = [];
            foreach (\Psalm\Internal\Provider\ClassLikeStorageProvider::getAll() as $class => $storage) {
                foreach ($storage->methods as $name => $method) {
                    $all = [$method->static_property_mutations, $method->this_property_mutations,
                        $method->this_property_item_mutations, $method->param_property_mutations];
                    foreach ($all as &$part) {
                        if ($part !== null) { ksort($part); foreach ($part as &$sub) { if (is_array($sub)) { ksort($sub); } } unset($sub); }
                    }
                    unset($part);
                    $calls = array_map('json_encode', $method->param_calls);
                    sort($calls);
                    $lines[] = "$class::$name " . json_encode([$all, $calls]);
                }
            }
            sort($lines);
            file_put_contents(getenv('MUTATIONS_DUMP'), implode("\n", $lines) . "\n");
        }

P, $code, $n);
if ($n !== 1) { exit(1); }
file_put_contents($file, $code);
