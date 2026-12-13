<?php
// Times (and, with EXCIMER_OUT, profiles) the plugins declared between <pluginClass class="InitStart"/> and
// <pluginClass class="InitStop"/>, then ends the process: nothing after the plugins' init runs.
spl_autoload_register(static function (string $class): void {
    if ($class === 'InitStart' || $class === 'InitStop') {
        require_once __DIR__ . '/plugin-init-markers.php';
    }
});
