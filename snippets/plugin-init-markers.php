<?php
final class InitStart implements Psalm\Plugin\PluginEntryPointInterface
{
    public static int $t0 = 0;
    public static array $usage = [];
    public static ?ExcimerProfiler $profiler = null;

    public function __invoke(Psalm\Plugin\RegistrationInterface $registration, ?SimpleXMLElement $config = null): void
    {
        if (getenv('EXCIMER_OUT') !== false) {
            self::$profiler = new ExcimerProfiler();
            self::$profiler->setPeriod(0.001);
            self::$profiler->setEventType(EXCIMER_REAL);
            self::$profiler->start();
        }
        self::$usage = getrusage();
        self::$t0 = hrtime(true);
    }
}

final class InitStop implements Psalm\Plugin\PluginEntryPointInterface
{
    public function __invoke(Psalm\Plugin\RegistrationInterface $registration, ?SimpleXMLElement $config = null): void
    {
        $wall = (hrtime(true) - InitStart::$t0) / 1e9;
        $cpu = static fn(array $u): float => $u['ru_utime.tv_sec'] + $u['ru_stime.tv_sec'] + ($u['ru_utime.tv_usec'] + $u['ru_stime.tv_usec']) / 1e6;
        if (InitStart::$profiler !== null) {
            InitStart::$profiler->stop();
            file_put_contents(getenv('EXCIMER_OUT') . '.collapsed', InitStart::$profiler->getLog()->formatCollapsed());
        }
        fprintf(STDOUT, "\nINIT wall=%.3f cpu=%.3f files=%d mem=%dMB\n", $wall, $cpu(getrusage()) - $cpu(InitStart::$usage), count(get_included_files()), memory_get_peak_usage() >> 20);
        fflush(STDOUT);
        if (getenv('INIT_FULL') === false) {
            posix_kill(getmypid(), SIGKILL);
        }
    }
}
