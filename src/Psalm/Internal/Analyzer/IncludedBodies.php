<?php

declare(strict_types=1);

namespace Psalm\Internal\Analyzer;

use Psalm\Context;
use Psalm\Internal\Analyzer\Statements\Expression\Call\ParamPropertyMutationResolver;
use Psalm\Internal\Analyzer\Statements\Expression\ObjectHandOffAnalyzer;
use Psalm\Internal\Analyzer\Statements\GlobalAnalyzer;
use Psalm\Internal\Provider\FileStorageProvider;
use Psalm\IssueBuffer;

use function array_keys;
use function implode;
use function strrpos;
use function strtolower;
use function substr;

/**
 * The body of a function or method of a file that others include is analysed again for each of them, as what it reads
 * may depend on the file that includes it. Here is what each analysis asked about it, and the answers: the body isn't
 * analysed again when they are the same.
 *
 * @internal
 */
final class IncludedBodies
{
    /** @var array<string, list<array<string, string>>> the answers of the analyses of each body */
    private static array $answers = [];

    /** @var ?array<string, string> null when no body is recorded */
    private static ?array $current = null;

    private static bool $is_reusable = true;

    private static string $root_file_path = '';

    private static ?Context $global_context = null;

    private static ?FileAnalyzer $file_analyzer = null;

    public static int $skipped = 0;

    public static int $recorded = 0;

    public static int $refused = 0;

    /**
     * Whether the body has to be analysed; end() must follow when it has
     */
    public static function start(string $id, SourceAnalyzer $source, Context $context, ?Context $global_context): bool
    {
        $codebase = $source->getCodebase();

        if (self::$current !== null
            || $codebase->alter_code
            || $codebase->server_mode
            || $context->collect_initializations
            || $context->collect_mutations
            || !$codebase->file_storage_provider->get($source->getFilePath())->required_by_file_paths
        ) {
            return true;
        }

        self::$file_analyzer = $source->getFileAnalyzer();
        self::$root_file_path = $source->getRootFilePath();
        self::$global_context = $global_context;

        $scope = self::describeScope($context);

        // the analysis of the file itself counts the types it knows
        if (self::$root_file_path !== $source->getFilePath() && self::isAnswered($id, $scope)) {
            ++self::$skipped;

            return false;
        }

        // recorded issues may be discarded
        if (IssueBuffer::isRecording()) {
            return true;
        }

        // what they memoize was asked for another body
        GlobalAnalyzer::clearCache();
        ParamPropertyMutationResolver::clearCache();
        ObjectHandOffAnalyzer::clearCache();

        self::$current = ['s:' => $scope];
        self::$is_reusable = true;

        return true;
    }

    /**
     * @param bool $was_recording whether the body is the one start() records, and not one inside of it
     */
    public static function end(string $id, bool $was_recording): void
    {
        if (!$was_recording || self::$current === null) {
            return;
        }

        if (self::$is_reusable) {
            self::$answers[$id][] = self::$current;
            ++self::$recorded;
        } else {
            ++self::$refused;
        }

        self::$current = null;
    }

    /** @psalm-capabilities read-globals */
    public static function isRecording(): bool
    {
        return self::$current !== null;
    }

    public static function ask(string $kind, string $name): void
    {
        if (self::$current !== null) {
            self::$current[$kind . ':' . $name] ??= self::answer($kind, $name);
        }
    }

    /**
     * The code of an included file is about to be analysed, with the variables of the body
     *
     * @return ?array<string, string>
     */
    public static function suspend(): ?array
    {
        $current = self::$current;
        self::$current = null;

        return $current;
    }

    /**
     * @param ?array<string, string> $current
     */
    public static function resume(?array $current): void
    {
        self::$current = $current;

        if ($current !== null) {
            self::$is_reusable = false;
        }
    }

    private static function isAnswered(string $id, string $scope): bool
    {
        foreach (self::$answers[$id] ?? [] as $answers) {
            foreach ($answers as $question => $answer) {
                $kind = $question[0];

                if (($kind === 's' ? $scope : self::answer($kind, substr($question, 2))) !== $answer) {
                    continue 2;
                }
            }

            // the variables of the includer that the body binds are used
            foreach ($answers as $question => $_) {
                if ($question[0] === 'g' && self::$global_context?->hasVariable(substr($question, 2))) {
                    self::$global_context->referenced_globals[substr($question, 2)] = true;
                }
            }

            return true;
        }

        return false;
    }

    private static function answer(string $kind, string $name): string
    {
        switch ($kind) {
            case 'f':
                return FileStorageProvider::getAll()[strtolower(self::$root_file_path)]->declaring_function_ids[$name]
                    ?? '';
            case 'c':
                $type = self::$global_context->constants[$name] ?? null;

                return (FileStorageProvider::getAll()[strtolower(self::$root_file_path)]->declaring_constants[$name]
                    ?? '') . '|' . $type?->getId();
            case 'n':
                $position = strrpos($name, '\\');
                $constants = NamespaceAnalyzer::getConstantsForNamespace($position ? substr($name, 0, $position) : '');
                $type = $constants[$position ? substr($name, $position + 1) : $name] ?? null;

                return $type?->getId() ?? '';
            case 'g':
                $type = self::$global_context?->vars_in_scope[$name] ?? null;

                return $type === null
                    ? ''
                    : $type->getId() . '|' . (int) $type->possibly_undefined . (int) $type->possibly_undefined_from_try
                        . (int) $type->from_docblock . '|' . implode(',', array_keys($type->parent_nodes));
            default:
                return self::$file_analyzer?->getIncludeState($name) ?? '';
        }
    }

    private static function describeScope(Context $context): string
    {
        return (int) $context->check_classes . (int) $context->check_variables . (int) $context->check_methods
            . (int) $context->check_consts . (int) $context->check_functions
            . (int) (self::$file_analyzer->cli_only ?? false)
            . (int) (self::$global_context !== null) . (int) (self::$global_context->is_global ?? false)
            . '|' . implode(',', array_keys($context->phantom_classes))
            . '|' . implode(',', array_keys($context->negated_phantom_classes))
            . '|' . implode(',', array_keys($context->phantom_functions));
    }
}
