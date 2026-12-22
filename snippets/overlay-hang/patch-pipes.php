<?php // makes Symfony log why the STDIN pipe of a child stays "not writable" for 10 s, then write to it anyway
$f = $argv[1] . '/vendor/symfony/process/Pipes/AbstractPipes.php';
$s = file_get_contents($f);
$a = "        foreach (\$w as \$stdin) {\n";
if (substr_count($s, $a) !== 1) { fwrite(STDERR, "no match\n"); exit(1); }
$s = str_replace($a, <<<'P'
        static $ovSince = null;
        $ovSince ??= new \WeakMap();
        if ($w || !isset($this->inputBuffer[0])) {
            unset($ovSince[$this]);
        } else {
            $ovSince[$this] ??= microtime(true);
            if (microtime(true) - $ovSince[$this] > 10) {
                file_put_contents(getenv('OVP'), $this->ovDescribe(), FILE_APPEND);
                unset($ovSince[$this]);
                $w = [$this->pipes[0]]; // does the child go on if the parent writes?
            }
        }

P . $a, $s);
$p = strrpos($s, '}');
$s = substr($s, 0, $p) . <<<'P'

    private function ovDescribe(): string
    {
        $c = \FFI::cdef('intptr_t _get_osfhandle(int fd);', 'ucrtbase.dll');
        $k = \FFI::cdef('unsigned long WaitForSingleObject(intptr_t h, unsigned long ms); unsigned long GetFileType(intptr_t h); int PeekNamedPipe(intptr_t h, void *b, unsigned long n, void *r, unsigned long *a, void *l); unsigned long GetLastError(void);', 'kernel32.dll');
        $x = \FFI::cdef('int getsockopt(size_t s, int level, int name, char *val, int *len); int WSAGetLastError(void);', 'ws2_32.dll');
        $out = '=== pid ' . getmypid() . ' ' . date('H:i:s') . ': not writable for 10 s, ' . \strlen($this->inputBuffer) . ' bytes wait: ' . substr($this->inputBuffer, 0, 80) . "\n";
        $file = @fstat($this->pipes[0]);
        $out .= 'fstat dev (the number of the fd for a pipe): ' . json_encode($file ? [$file['dev'], $file['rdev'], $file['mode']] : null) . "\n";
        for ($i = 0; $i < 3; $i++) {
            $r = $e = []; $w = [$this->pipes[0]]; $t = microtime(true); error_clear_last();
            $n = @stream_select($r, $w, $e, 0, 0);
            $out .= \sprintf("select: %s, %d writable, %.0f ms %s\n", var_export($n, true), \count($w), 1000 * (microtime(true) - $t), error_get_last()['message'] ?? '');
        }
        $v = $x->new('int'); $l = $x->new('int');
        for ($i = 0; $i < 2048; $i++) {
            $h = $c->_get_osfhandle($i);
            if ($h === -1 || $h === -2) { continue; }
            $l->cdata = 4;
            $o = $x->getsockopt($i, 0xffff, 0x1008, $x->cast('char*', \FFI::addr($v)), \FFI::addr($l));
            $err = $o === 0 ? 0 : $x->WSAGetLastError();
            $out .= \sprintf("fd %d: handle %d, type %d, wait %d; as a socket: %s\n", $i, $h, $k->GetFileType($h), $k->WaitForSingleObject($h, 0), $o === 0 ? 'YES type ' . $v->cdata : ($err === 10038 ? 'no' : "OTHER ERROR $err"));
        }

        return $out . "\n";
    }
}

P;
file_put_contents($f, $s);
echo "patched\n";
