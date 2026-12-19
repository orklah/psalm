<?php

interface Task
{
    public function run(): string;
}

final class FileTask implements Task
{
    public function __construct(private string $file)
    {
    }

    #[Override]
    public function run(): string
    {
        return $this->file;
    }
}

/** @param class-string<Task> $class */
function start(string $class): Task
{
    /** @psalm-suppress UnsafeInstantiation, MixedMethodCall, TooManyArguments */
    return new $class('a.php');
}

echo start(FileTask::class)->run();
