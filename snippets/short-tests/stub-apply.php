<?php
// Patches tests/Internal/Scanner/MemoizedStubScanner.php of the Psalm checkout DIR. Usage: php stub-apply.php DIR locations|probe
//  - locations: the restored storages share the CodeLocation objects of the scan instead of unserializing them
//  - probe: times the parts of a stub scan, and tells what differs from the nearest earlier scan at each miss
[, $dir, $mode] = $argv;
$file = "$dir/tests/Internal/Scanner/MemoizedStubScanner.php";
$code = file_get_contents($file);
$replace = static function (string $from, string $to, int $count = 1) use (&$code): void {
    if (substr_count($code, $from) !== $count) {
        fwrite(STDERR, substr_count($code, $from) . " matches instead of $count: $from\n");
        exit(1);
    }
    $code = str_replace($from, $to, $code);
};
$addMethods = static function (string $methods) use (&$code): void {
    $end = strrpos($code, '}');
    $code = substr($code, 0, $end) . $methods . "}\n";
};

if ($mode === 'locations') {
    $replace(
        "        return [\n            'storages' => serialize([\$file_storage, \$touched]),\n",
        "        [\$serialized, \$locations] = self::takeLocations(serialize([\$file_storage, \$touched]));\n\n"
        . "        return [\n            'storages' => \$serialized,\n            'locations' => \$locations,\n",
    );
    $replace(
        "        [\$scanned_file_storage, \$classlike_storages] = \$storages;\n",
        "        [\$scanned_file_storage, \$classlike_storages] = \$storages;\n"
        . "        \$holders = self::getHolders(\$scanned_file_storage, \$classlike_storages);\n"
        . "        foreach (\$scan['locations'] as \$i => \$locations) {\n"
        . "            foreach (\$locations as \$name => \$location) {\n"
        . "                \$holders[\$i]->\$name = \$location;\n            }\n        }\n",
    );
    $addMethods(<<<'PHP'

    private static function takeLocations(string $serialized): array
    {
        [$file_storage, $classlikes] = unserialize($serialized);
        $taken = [];
        foreach (self::getHolders($file_storage, $classlikes) as $i => $holder) {
            foreach (get_object_vars($holder) as $name => $value) {
                if ($value instanceof \Psalm\CodeLocation
                    && !(new \ReflectionProperty($holder, $name))->isReadOnly()
                ) {
                    $taken[$i][$name] = $value;
                    $holder->$name = null;
                }
            }
        }

        return [serialize([$file_storage, $classlikes]), $taken];
    }

    /** @return list<object> */
    private static function getHolders(FileStorage $file_storage, array $classlikes): array
    {
        $holders = [];
        $functions = $file_storage->functions;
        foreach ($classlikes as $classlike) {
            $holders[] = $classlike;
            foreach ($classlike->properties as $property) {
                $holders[] = $property;
            }
            foreach ($classlike->methods as $method) {
                $functions[] = $method;
                if ($method->own_signature !== null) {
                    $functions[] = $method->own_signature;
                }
            }
        }
        foreach ($functions as $function) {
            $holders[] = $function;
            foreach ($function->params as $param) {
                $holders[] = $param;
            }
        }

        return $holders;
    }

PHP);
} elseif ($mode === 'probe') {
    $replace('parent::scan(', '$this->probeRealScan(', 3);
    $replace("    #[Override]\n    public function scan(", "    private function probedScan(");
    $replace("        \$classlikes = self::getStorages(\$declared);\n", "        \$probe_start = \\hrtime(true);\n        \$classlikes = self::getStorages(\$declared);\n");
    $replace(
        "        \$scan = self::\$scans[\$key] ?? null;\n",
        "        \$scan = self::\$scans[\$key] ?? null;\n"
        . "        self::probeTime('key', \$probe_start);\n        self::\$probe_result = \$scan === null ? 'miss' : 'hit';\n"
        . "        if (\$scan === null) {\n            \$this->probeMiss(\$codebase, \$key, \$contents_hash, \$classlikes, \$named_classlikes, \$words);\n        }\n",
    );
    $replace(
        "        if (\$scan !== null) {\n            self::\$scans[\$key] = \$scan;\n",
        "        self::\$probe_keys[\$key] = \$scan !== null;\n        if (\$scan !== null) {\n            self::\$scans[\$key] = \$scan;\n",
    );
    $replace(
        "        \$storages = unserialize(self::getSerializedStorages(\$scan));\n",
        "        \$probe_start = \\hrtime(true);\n        \$storages = unserialize(self::getSerializedStorages(\$scan));\n"
        . "        self::probeTime('unserialize', \$probe_start);\n",
    );
    $addMethods(<<<'PHP'

    private static string $probe_result = '';
    /** @var array<string, array{int, int}> */
    private static array $probe_times = [];
    /** @var array<string, bool> */
    private static array $probe_keys = [];
    /** @var array<string, list<array<string, string>>> */
    private static array $probe_states = [];
    private static array $probe_causes = [];
    private static array $probe_parts = [];
    private static string $probe_cause = '';
    private static bool $probe_registered = false;

    private static function probeTime(string $name, int $start): void
    {
        $time = \hrtime(true) - $start;
        [$calls, $total] = self::$probe_times[$name] ?? [0, 0];
        self::$probe_times[$name] = [$calls + 1, $total + $time];
    }

    private function probeRealScan(
        Codebase $codebase,
        FileStorage $file_storage,
        bool $storage_from_cache = false,
        ?Progress $progress = null,
    ): void {
        parent::scan($codebase, $file_storage, $storage_from_cache, $progress);
    }

    #[Override]
    public function scan(
        Codebase $codebase,
        FileStorage $file_storage,
        bool $storage_from_cache = false,
        ?Progress $progress = null,
    ): void {
        if (!self::$probe_registered) {
            self::$probe_registered = true;
            \register_shutdown_function(self::probeReport(...));
        }
        self::$probe_result = 'not memoizable';
        self::$probe_cause = '';
        $probe_nested = self::$probe_times['(probe)'][1] ?? 0;
        $start = \hrtime(true);
        $this->probedScan($codebase, $file_storage, $storage_from_cache, $progress);
        $start += (self::$probe_times['(probe)'][1] ?? 0) - $probe_nested;
        $name = self::$probe_result === 'miss' ? 'miss: ' . self::$probe_cause : self::$probe_result;
        self::probeTime('scan, ' . $name, $start);
    }

    private function probeMiss(
        Codebase $codebase,
        string $key,
        string $contents_hash,
        array $classlikes,
        array $named_classlikes,
        array $words,
    ): void {
        $start = \hrtime(true);
        $state = ['contents' => $contents_hash];
        $add = static function (string $prefix, array $values) use (&$state): void {
            foreach ($values as $name => $value) {
                $state[$prefix . $name] = hash('xxh128', serialize($value));
            }
        };
        $config_settings = self::getSettings($codebase->config);
        unset($config_settings['internal_stubs']);
        $add('config ', $config_settings);
        $add('codebase ', self::getSettings($codebase));
        $add('', [
            'in internal_stubs' => in_array($this->file_path, $codebase->config->internal_stubs, true),
            'config class' => $codebase->config::class,
            'taint' => $codebase->mayRunTaintAnalysis(),
        ]);
        foreach ($classlikes as $name => $storage) {
            $storage = clone $storage;
            $storage->dependent_classlikes = [];
            $add("declared class $name ", (array) $storage);
        }
        foreach ($named_classlikes as $name => $storage) {
            $add("named class $name ", self::describeNamedClassLike($storage));
        }
        $data = $codebase->scanner->getThreadData();
        foreach ($data[5] as $name => $_) {
            if (self::isNamed($name, $words) || self::isNative($name)) {
                $add("class with a file $name ", ['' => true, 'deep' => $data[6][$name] ?? null]);
            }
        }
        $is_named = static fn(string $name): bool => self::isNamed(strtolower($name), $words);
        $add('constant ', array_filter($codebase->getAllStubbedConstants(), $is_named, ARRAY_FILTER_USE_KEY));
        $add('unresolved constant ', array_filter($codebase->getAllUnresolvedGlobalConstants(), $is_named, ARRAY_FILTER_USE_KEY));

        $best = null;
        foreach (self::$probe_states[$this->file_path] ?? [] as $earlier) {
            $diff = array_keys(array_diff_assoc($state, $earlier) + array_diff_assoc($earlier, $state));
            if ($best === null || \count($diff) < \count($best)) {
                $best = $diff;
            }
        }
        if (isset(self::$probe_keys[$key])) {
            $cause = self::$probe_keys[$key] ? 'evicted' : 'never kept';
        } elseif ($best === null) {
            $cause = 'first scan of the stub';
        } else {
            $kinds = [];
            foreach ($best as $part) {
                // "declared class foo \0*\0bar" => kind and property; the name of the class apart
                $words_of_part = explode(' ', str_replace("\0", '', $part));
                $kind = \in_array($words_of_part[0], ['declared', 'named'], true)
                    ? $words_of_part[0] . ' class'
                    : ($words_of_part[0] === 'class' ? 'class with a file' : $words_of_part[0]);
                $kinds[$kind] = true;
                self::$probe_parts[str_replace("\0", '', $part)] = (self::$probe_parts[str_replace("\0", '', $part)] ?? 0) + 1;
            }
            ksort($kinds);
            $cause = 'changed state (' . \implode(' + ', array_keys($kinds)) . ')';
        }
        self::$probe_states[$this->file_path][] = $state;
        self::$probe_cause = $cause;
        self::probeTime('(probe)', $start);
    }

    private static function probeReport(): void
    {
        $out = '';
        ksort(self::$probe_times);
        foreach (self::$probe_times as $name => [$calls, $time]) {
            $out .= \sprintf("PROBE %-75s %6d calls %9.1f ms %8.3f ms each\n", $name, $calls, $time / 1e6, $time / 1e6 / $calls);
        }
        \arsort(self::$probe_parts);
        foreach (\array_slice(self::$probe_parts, 0, 45, true) as $part => $n) {
            $out .= \sprintf("PART %5d %s\n", $n, $part);
        }
        \file_put_contents((string) \getenv('PROBE_OUT'), $out);
    }

PHP);
} else {
    exit(1);
}
file_put_contents($file, $code);
