<?php

// Plugin: writes a hash of every class, function and file storage before the first file is analysed, then stops.

use Psalm\Internal\Provider\ClassLikeStorageProvider;
use Psalm\Internal\Provider\FileStorageProvider;
use Psalm\Plugin\EventHandler\BeforeFileAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\BeforeFileAnalysisEvent;

final class DumpStorages implements BeforeFileAnalysisInterface
{
    private static ?string $root = null;

    private static bool $spells = false;

    /** @var array<int, string> */
    private static array $details = [];

    /** @var array<int, string> */
    private static array $digests = [];

    /** @var list<object> keeps the ids of the objects */
    private static array $objects = [];

    /** What a value holds, whether or not two equal objects in it are one instance */
    private static function digest(mixed $value): string
    {
        if (is_array($value)) {
            $digest = '[';
            foreach ($value as $key => $item) {
                $digest .= self::digest($key) . '=>' . self::digest($item) . ',';
            }

            return $digest . ']';
        }
        if (is_string($value)) {
            // the stubs are in the folder of Psalm
            $value = strtr($value, ['\\' => '/']);
            self::$root ??= strtr(dirname((new ReflectionClass(Psalm\Codebase::class))->getFileName(), 3), ['\\' => '/']);
            $folder = basename(self::$root);

            return "'" . str_ireplace([self::$root, "/$folder/"], ['PSALM', '/PSALM/'], $value) . "'";
        }
        if (!is_object($value)) {
            return var_export($value, true);
        }
        if ($value instanceof UnitEnum) {
            return $value::class . '::' . $value->name;
        }
        $id = spl_object_id($value);
        if (!isset(self::$digests[$id])) {
            self::$objects[] = $value;
            self::$digests[$id] = 'cycle';
            $properties = method_exists($value, '__serialize') ? $value->__serialize() : (array) $value;
            if ($value instanceof Psalm\Type\Union) {
                // the ids are computed the first time they are read: an instance that is shared may have them already
                unset($properties["\0Psalm\\Type\\Union\0id"], $properties["\0Psalm\\Type\\Union\0exact_id"]);
            }
            $held = self::digest($properties);
            self::$digests[$id] = $value::class . '#' . md5($held);
            if (self::$spells) {
                self::$details[$id] = '{' . $held . '}';
            }
        }

        return self::$digests[$id] . (self::$spells ? self::$details[$id] ?? '' : '');
    }

    private static function digestStorage(object $storage): string
    {
        return self::digest(method_exists($storage, '__serialize') ? $storage->__serialize() : (array) $storage);
    }

    public static function beforeAnalyzeFile(BeforeFileAnalysisEvent $event): void
    {
        // what the statements kept by the scan weigh
        $status = (string) @file_get_contents('/proc/self/status');
        preg_match_all('/^Vm(?:RSS|HWM):.*/m', $status, $matches);
        file_put_contents(
            getenv('DUMP_STORAGES') . '.mem',
            sprintf("used %d MB, peak %d MB, %s\n", memory_get_usage() >> 20, memory_get_peak_usage() >> 20, implode(' ', $matches[0])),
        );
        $out = fopen((string) getenv('DUMP_STORAGES'), 'w');
        $full = (string) getenv('DUMP_ONLY');
        foreach (['class' => ClassLikeStorageProvider::getAll(), 'file' => FileStorageProvider::getAll()] as $kind => $all) {
            ksort($all);
            foreach ($all as $name => $storage) {
                $data = self::digestStorage($storage);
                fwrite($out, "$kind $name " . strlen($data) . ' ' . md5($data) . "\n");
                if ($full !== '' && $full === "$kind $name") {
                    self::$spells = true;
                    self::$digests = [];
                    file_put_contents(getenv('DUMP_STORAGES') . '.full', self::digestStorage($storage));
                    self::$spells = false;
                    self::$digests = [];
                }
            }
        }
        $functions = $event->getCodebase()->functions;
        foreach ((array) $functions as $property => $value) {
            if (is_array($value)) {
                foreach ($value as $name => $item) {
                    try { fwrite($out, 'functions ' . strtr($property, "\0", '.') . " $name " . md5(self::digest($item)) . "\n"); } catch (Throwable) {}
                }
            }
        }
        fclose($out);
        exit(0);
    }
}
