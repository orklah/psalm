<?php

declare(strict_types=1);

namespace Psalm\Internal;

use PhpParser\Node;
use Psalm\Internal\Analyzer\FunctionLikeAnalyzer;

/** Probe, not to be merged: time spent visiting a node again, by cause */
final class OnceProbe
{
    /** @var array<string, array<int, true>> file => node => seen in any analysis */
    private static array $seen = [];
    /** @var list<array<string, array<int, true>>> nodes seen in each function analysis being run */
    private static array $frames = [[]];
    /** @var list<string> */
    private static array $kinds = ['file'];
    /** @var list<array{string, string, bool, int}> cause, class, seen in this function analysis, depth of frames */
    private static array $stack = [['first', '', false, 1]];
    /** @var array<string, int> */
    private static array $classes = [];
    /** @var array<string, int> */
    public static array $time = [];
    /** @var array<string, int> */
    public static array $visits = [];
    private static int $last = 0;

    private static function spend(): void
    {
        $now = hrtime(true);
        $cause = self::$stack[count(self::$stack) - 1][0];
        self::$time[$cause] = (self::$time[$cause] ?? 0) + $now - self::$last;
        self::$last = hrtime(true);
    }

    public static function enter(Node $node, string $file): void
    {
        self::spend();
        $top = count(self::$stack) - 1;
        [$above, , , $depth] = self::$stack[$top];
        $class = $node::class;
        $short = substr($class, strrpos($class, '\\') + 1);
        $start = $node->getStartFilePos();
        $frame = count(self::$frames) - 1;
        $in_frame = false;

        if ($start < 0) {
            $cause = $above;
        } else {
            $key = $start << 32 | ($node->getEndFilePos() - $start) << 9 | (self::$classes[$class] ??= count(self::$classes));
            $in_frame = isset(self::$frames[$frame][$file][$key]);

            if ($in_frame) {
                $i = $top;
                $first = $short;
                while ($i > 0 && self::$stack[$i][2] && self::$stack[$i][3] === $frame + 1) {
                    $first = self::$stack[$i][1];
                    $i--;
                }
                $culprit = self::$stack[$i][3] === $frame + 1 && $i > 0 ? self::$stack[$i][1] : 'body';
                $cause = 'again ' . $culprit . ' > ' . $first;
            } else {
                self::$frames[$frame][$file][$key] = true;
                if (isset(self::$seen[$file][$key])) {
                    $cause = 'frame ' . self::$kinds[$frame];
                } else {
                    self::$seen[$file][$key] = true;
                    $cause = 'first ' . self::$kinds[$frame];
                }
            }
        }

        self::$visits[$cause] = (self::$visits[$cause] ?? 0) + 1;
        self::$stack[] = [$cause, $short, $in_frame, $frame + 1];
    }

    public static function leave(): void
    {
        self::spend();
        array_pop(self::$stack);
    }

    public static function enterFunction(FunctionLikeAnalyzer $analyzer, Node $node, string $kind): void
    {
        self::spend();
        self::$frames[] = [];
        self::$kinds[] = $kind;
        $file = $analyzer->getFilePath();
        $key = -1 - $node->getStartFilePos();
        $cause = isset(self::$seen[$file][$key]) ? "frame $kind" : "first $kind";
        self::$seen[$file][$key] = true;
        self::$visits["F$cause"] = (self::$visits["F$cause"] ?? 0) + 1;
        self::$stack[] = [$cause, 'function', false, count(self::$frames)];
    }

    public static function leaveFunction(): void
    {
        self::spend();
        array_pop(self::$stack);
        array_pop(self::$frames);
        array_pop(self::$kinds);
    }

    public static function start(): void
    {
        self::$last = hrtime(true);
        register_shutdown_function(static function (): void {
            self::spend();
            $time = self::$time;
            $visits = self::$visits;
            $s = hrtime(true);
            $node = new Node\Expr\Variable('a', ['startFilePos' => 1, 'endFilePos' => 2]);
            for ($i = 0; $i < 200_000; $i++) {
                self::enter($node, 'probe');
                self::leave();
            }
            $cost = (hrtime(true) - $s) / 200_000;
            arsort($time);
            fprintf(STDERR, "STAT cost %.0f ns\n", $cost);
            foreach ($time as $cause => $t) {
                fprintf(STDERR, "STAT\t%.3f\t%d\t%s\n", $t / 1e9, $visits[$cause] ?? 0, $cause);
            }
            foreach ($visits as $cause => $n) {
                if ($cause[0] === 'F') {
                    fprintf(STDERR, "STATF\t%d\t%s\n", $n, substr($cause, 1));
                }
            }
        });
    }
}
