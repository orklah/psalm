<?php

declare(strict_types=1);

// Included in Codebase\Analyzer just before the taint resolution: resolves the same graph once per variant, each in a
// fork, with one kind of taint (or one step) taken out. Writes "variant round cpu_seconds" to FC_OUT.

use Psalm\Internal\Codebase\TaintFlowGraph;
use Psalm\Internal\Codebase\TaintShadows;
use Psalm\Type\TaintKind as K;

return static function (TaintFlowGraph $graph, object $progress): void {
    $kinds = [
        'none' => 0,
        'callable' => K::INPUT_CALLABLE, 'unserialize' => K::INPUT_UNSERIALIZE, 'include' => K::INPUT_INCLUDE,
        'eval' => K::INPUT_EVAL, 'ldap' => K::INPUT_LDAP, 'sql' => K::INPUT_SQL | K::INPUT_SQL_UNQUOTED,
        'nosql' => K::INPUT_NOSQL, 'html' => K::INPUT_HTML | K::INPUT_HAS_QUOTES | K::INPUT_HTML_ATTRIBUTE,
        'shell' => K::INPUT_SHELL, 'ssrf' => K::INPUT_SSRF, 'file' => K::INPUT_FILE, 'cookie' => K::INPUT_COOKIE,
        'header' => K::INPUT_HEADER, 'xpath' => K::INPUT_XPATH | K::INPUT_XPATH_LITERAL, 'sleep' => K::INPUT_SLEEP,
        'extract' => K::INPUT_EXTRACT, 'llm_prompt' => K::INPUT_LLM_PROMPT,
        'url_component' => K::INPUT_URL_COMPONENT, 'url_path' => K::INPUT_URL_PATH,
        'url_scheme' => K::INPUT_URL_SCHEME, 'redirect' => K::INPUT_REDIRECT,
        'user_secret' => K::USER_SECRET, 'system_secret' => K::SYSTEM_SECRET, 'pii' => K::PII,
        'secret_key' => K::SECRET_KEY, 'hardcoded_secret' => K::HARDCODED_SECRET,
        'ALL_SECRETS_PII' => K::USER_SECRET | K::SYSTEM_SECRET | K::PII | K::SECRET_KEY | K::HARDCODED_SECRET,
        'ALL_INPUT' => K::ALL_INPUT,
        'EVERYTHING' => -1,
    ];
    $steps = ['no_timing' => 'comparison_paths', 'no_closure_calls' => 'closure_calls',
        'no_stack_trace' => 'stack_trace_sinks'];
    $rounds = (int) getenv('FC_ROUNDS');
    $slots = (int) getenv('FC_SLOTS');
    $jobs = [];
    for ($r = 0; $r < $rounds; $r++) {
        $names = [...array_keys($kinds), 'none', ...array_keys($steps)];
        mt_srand(17 + $r);
        shuffle($names);
        foreach ($names as $name) {
            $jobs[] = [$name, $r];
        }
    }
    $running = 0;
    foreach ($jobs as [$name, $r]) {
        while ($running >= $slots) {
            pcntl_wait($status);
            $running--;
        }
        $pid = pcntl_fork();
        if ($pid !== 0) {
            $running++;
            continue;
        }
        $mask = $kinds[$name] ?? 0;
        (function () use ($mask, $steps, $name): void {
            if (isset($steps[$name])) {
                $this->{$steps[$name]} = [];
            }
            if ($mask !== 0) {
                foreach (['sinks', 'sources', 'stack_trace_sinks'] as $prop) {
                    foreach ($this->{$prop} as $id => $row) {
                        $taints = $this->table->getTaints($row);
                        if (($taints & $mask) === 0) {
                            continue;
                        }
                        if (($taints & ~$mask) === 0) {
                            unset($this->{$prop}[$id]);
                        } else {
                            $this->{$prop}[$id] = $this->table->encode(
                                $this->table->decode((string) $id, $row)->setTaints($taints & ~$mask),
                            );
                        }
                    }
                }
            }
        })->bindTo($graph, TaintFlowGraph::class)();
        $u = static function (): float {
            $x = getrusage();
            return $x['ru_utime.tv_sec'] + $x['ru_utime.tv_usec'] / 1e6;
        };
        $t = $u();
        try {
            $graph->connectSinksAndSources($progress);
            $line = sprintf("%s %d %.3f\n", $name, $r, $u() - $t);
        } catch (Throwable $e) {
            $line = sprintf("%s %d ERROR %s\n", $name, $r, $e->getMessage());
        }
        file_put_contents((string) getenv('FC_OUT'), $line, FILE_APPEND | LOCK_EX);
        posix_kill(posix_getpid(), SIGKILL);
    }
    while (pcntl_wait($status) > 0);
};
