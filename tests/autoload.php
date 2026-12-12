<?php

declare(strict_types=1);

use DG\BypassFinals;
use DG\BypassFinals\MutatingWrapper;
use DG\BypassFinals\NativeWrapper;

require __DIR__ . '/../vendor/autoload.php';

// Rewriting a file is slow (token_get_all() on each one that loads, the CallMaps included), so only the final
// classes the tests extend or mock are rewritten.
// Registering the wrapper first makes enable() skip the opcache.enable=0 it otherwise sets. That setting guards a
// cache shared between processes, which would serve a script without opening it; the cache of a CLI process is its own.
class_exists(BypassFinals::class);
class_exists(NativeWrapper::class);
MutatingWrapper::$underlyingWrapperClass = NativeWrapper::class;
stream_wrapper_unregister(NativeWrapper::Protocol);
stream_wrapper_register(NativeWrapper::Protocol, MutatingWrapper::class);
BypassFinals::enable();
BypassFinals::allowPaths(array_map(
    static fn(string $class_path): string => '*/src/Psalm/' . $class_path . '.php',
    [
        'Codebase',
        'Config',
        'Internal/Analyzer/ProjectAnalyzer',
        'Internal/Codebase/Analyzer',
        'Internal/EventDispatcher',
        'Internal/PluginManager/ComposerLock',
        'Internal/PluginManager/ConfigFile',
        'Internal/PluginManager/PluginList',
        'Internal/PluginManager/PluginListFactory',
        'Internal/Provider/FileReferenceCacheProvider',
    ],
));

// Psalm's config reads the paths to check from the command line (see CliUtils::getPathsToCheck()).
// The command line of a ParaTest worker holds ParaTest's own options, with paths to files it hasn't
// written yet: drop them, as the worker has read them already.
if (getenv('PARATEST') !== false && isset($GLOBALS['argv']) && is_array($GLOBALS['argv'])) {
    $GLOBALS['argv'] = array_slice($GLOBALS['argv'], 0, 1);
    $_SERVER['argv'] = $GLOBALS['argv'];
}
