<?php // makes Symfony's Process say, when it times out, whether the child got its STDIN
$f = $argv[1] . '/vendor/symfony/process/Process.php';
$s = file_get_contents($f);
$a = "        if (null !== \$this->timeout && \$this->timeout < microtime(true) - \$this->starttime) {\n";
if (substr_count($s, $a) !== 1) { fwrite(STDERR, "no match\n"); exit(1); }
$s = str_replace($a, $a . <<<'P'
            $ovp = $this->processPipes;
            $ovo = isset($ovp->pipes[0]);
            $ovb = (new \ReflectionProperty(\Symfony\Component\Process\Pipes\AbstractPipes::class, 'inputBuffer'))->getValue($ovp);
            $ovl = 'STDIN ' . ($ovo ? 'open in the parent' : 'closed by the parent') . ', unsent ' . \strlen((string) $ovb) . ' bytes';
            if ($ovo) {
                for ($ovi = 0; $ovi < 3; $ovi++) {
                    $ovr = $ove = [];
                    $ovw = [$ovp->pipes[0]];
                    error_clear_last();
                    $ovs = @stream_select($ovr, $ovw, $ove, 0, 0);
                    $ovl .= '; select ' . var_export($ovs, true) . ' writable ' . \count($ovw) . ' ' . (error_get_last()['message'] ?? '');
                }
                // the number of the next fd, and what the resources of this process are
                $ovl .= '; resources ' . json_encode(array_count_values(array_map(static fn($r) => get_resource_type($r) . ' ' . (get_resource_type($r) === 'stream' ? stream_get_meta_data($r)['stream_type'] . ' ' . (stream_get_meta_data($r)['uri'] ?? '') : ''), get_resources())));
            }
            file_put_contents(getenv('OVS'), $ovl . "\n" . $this->getCommandLine() . "\n" . substr((string) @file_get_contents((string) getenv("OVT")), -4000) . "\n", FILE_APPEND);

P, $s);
file_put_contents($f, $s);
echo "patched\n";
