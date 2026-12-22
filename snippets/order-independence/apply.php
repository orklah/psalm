<?php
// apply.php <psalm checkout>: lets the environment choose the order of the analysis and the files analysed.
//  ORDER=path (default) | reverse | hash:<seed>;  PART=<k>/<n> analyses one file in n, everything stays scanned.
//  ORDER_LOG=<file> gets the number of files analysed and the first one, to prove that the patch worked.
$file = $argv[1] . '/src/Psalm/Internal/Codebase/Analyzer.php';
$anchor = "        ksort(\$this->files_to_analyze);\n";
$code = file_get_contents($file);
if (substr_count($code, $anchor) !== 1) {
    fwrite(STDERR, "anchor not found once\n");
    exit(1);
}
file_put_contents($file, str_replace($anchor, $anchor . <<<'PHP'
        $oi_order = (string) \getenv('ORDER');
        if ($oi_order === 'reverse') {
            \krsort($this->files_to_analyze);
        } elseif (\str_starts_with($oi_order, 'hash:')) {
            \uksort($this->files_to_analyze, static fn(string $a, string $b): int =>
                [\md5($oi_order . $a), $a] <=> [\md5($oi_order . $b), $b]);
        }
        if (($oi_part = (string) \getenv('PART')) !== '') {
            [$oi_k, $oi_n] = \array_map('intval', \explode('/', $oi_part));
            $this->files_to_analyze = \array_filter(
                $this->files_to_analyze,
                static fn(string $f): bool => \crc32($f) % $oi_n === $oi_k,
                \ARRAY_FILTER_USE_KEY,
            );
        }
        if (($oi_log = (string) \getenv('ORDER_LOG')) !== '') {
            \file_put_contents($oi_log, \count($this->files_to_analyze) . ' ' . \array_key_first($this->files_to_analyze));
        }

PHP, $code));
