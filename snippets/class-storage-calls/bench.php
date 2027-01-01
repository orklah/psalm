<?php

// php bench.php <psalm checkout> <calls>: nanoseconds per call (loop included), best of 7 rounds
use Psalm\Internal\Codebase\ClassLikes;
use Psalm\Internal\Codebase\Methods;
use Psalm\Internal\MethodIdentifier;
use Psalm\Internal\Provider\ClassLikeStorageProvider;
use Psalm\Storage\MethodStorage;

require $argv[1] . '/vendor/autoload.php';
$calls = (int) $argv[2];

$provider = new ClassLikeStorageProvider();
$ids = [];
foreach (range(1, 64) as $i) {
    $name = "App\\Service\\SomeRepository$i";
    $storage = $provider->create($name);
    $id = new MethodIdentifier($name, 'find');
    $storage->declaring_method_ids['find'] = $storage->appearing_method_ids['find'] = $id;
    $storage->methods['find'] = new MethodStorage();
    $ids[] = $id;
}
$create = static function (string $class, array $properties): object {
    $object = (new ReflectionClass($class))->newInstanceWithoutConstructor();
    (function () use ($properties): void {
        foreach ($properties as $property => $value) {
            $this->$property = $value;
        }
    })->bindTo($object, $class)();
    return $object;
};
$result = [];
foreach (['no alias' => [], 'an alias' => ['oldname' => 'NewName']] as $case => $aliases) {
    $classlikes = $create(ClassLikes::class, [
        'classlike_storage_provider' => $provider,
        'classlike_aliases_map' => $aliases,
    ]);
    $methods = $create(Methods::class, ['classlike_storage_provider' => $provider, 'classlikes' => $classlikes]);
    foreach ([
        'getDeclaringMethodId' => static function () use ($methods, $ids, $calls): void {
            for ($i = 0; $i < $calls; $i++) {
                $methods->getDeclaringMethodId($ids[$i & 63]);
            }
        },
        'getStorage' => static function () use ($methods, $ids, $calls): void {
            for ($i = 0; $i < $calls; $i++) {
                $methods->getStorage($ids[$i & 63]);
            }
        },
        'getStorageFor' => static function () use ($classlikes, $ids, $calls): void {
            for ($i = 0; $i < $calls; $i++) {
                $classlikes->getStorageFor($ids[$i & 63]->fq_class_name);
            }
        },
    ] as $method => $loop) {
        $best = INF;
        for ($round = 0; $round < 7; $round++) {
            $start = hrtime(true);
            $loop();
            $best = min($best, hrtime(true) - $start);
        }
        $result["$method, $case"] = round($best / $calls, 1);
    }
}
echo json_encode($result), "\n";
