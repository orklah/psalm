<?php

final class StorageCalls
{
    /** @var array<string, int> */
    public static array $n = [
        'get' => 0,
        'getUnAliasedName' => 0,
        'getStorageFor' => 0,
        'getDeclaringMethodId' => 0,
        'getAppearingMethodId' => 0,
        'getStorage' => 0,
    ];
}
register_shutdown_function(static function (): void {
    if (StorageCalls::$n['get'] > 0) {
        file_put_contents(getenv('COUNTS_OUT'), json_encode(StorageCalls::$n) . "\n", FILE_APPEND);
    }
});
