<?php

// Plugin: writes a hash of every class, function and file storage before the first file is analysed, then stops.

use Psalm\Internal\Provider\ClassLikeStorageProvider;
use Psalm\Internal\Provider\FileStorageProvider;
use Psalm\Plugin\EventHandler\BeforeFileAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\BeforeFileAnalysisEvent;

final class DumpStorages implements BeforeFileAnalysisInterface
{
    public static function beforeAnalyzeFile(BeforeFileAnalysisEvent $event): void
    {
        // whether equal types are one instance is not compared
        Psalm\Internal\Codebase\Populator::shareEqualTypes(
            ClassLikeStorageProvider::getAll(),
            FileStorageProvider::getAll(),
        );
        $out = fopen((string) getenv('DUMP_STORAGES'), 'w');
        $full = (string) getenv('DUMP_ONLY');
        foreach (['class' => ClassLikeStorageProvider::getAll(), 'file' => FileStorageProvider::getAll()] as $kind => $all) {
            ksort($all);
            foreach ($all as $name => $storage) {
                $data = serialize($storage);
                fwrite($out, "$kind $name " . strlen($data) . ' ' . md5($data) . "\n");
                if ($full !== '' && $full === "$kind $name") {
                    file_put_contents(getenv('DUMP_STORAGES') . '.full', $data);
                }
            }
        }
        $functions = $event->getCodebase()->functions;
        foreach ((array) $functions as $property => $value) {
            if (is_array($value)) {
                foreach ($value as $name => $item) {
                    try { fwrite($out, 'functions ' . strtr($property, "\0", '.') . " $name " . md5(serialize($item)) . "\n"); } catch (Throwable) {}
                }
            }
        }
        fclose($out);
        exit(0);
    }
}
