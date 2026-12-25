<?php

declare(strict_types=1);

namespace Psalm\Internal\Analyzer;

use Psalm\Context;
use Psalm\Internal\Analyzer\Statements\Expression\Call\ParamPropertyMutationResolver;
use Psalm\Internal\Analyzer\Statements\Expression\ObjectHandOffAnalyzer;
use Psalm\Internal\Analyzer\Statements\GlobalAnalyzer;
use Psalm\Internal\Provider\FileStorageProvider;
use Psalm\IssueBuffer;
use Psalm\Storage\FileStorage;
use Psalm\Type\Union;

use function array_keys;
use function array_shift;
use function count;
use function implode;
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
    /** Beyond it, looking for the same answers costs more than it saves */
    private const MAX_ANSWERS = 50;

    /** @var array<string, list<array<string, Union|string|null>>> the answers of the analyses of each body */
    private static array $answers = [];

    /** @var ?array<string, Union|string|null> null when no body is recorded */
    private static ?array $current = null;

    private static bool $is_reusable = true;

    private static string $root_file_path = '';

    private static ?Context $global_context = null;

    private static ?FileAnalyzer $file_analyzer = null;

    /** @psalm-capabilities write-globals */
    public static function clearCache(): void
    {
        self::$answers = [];
        self::$current = null;
        self::$global_context = null;
        self::$file_analyzer = null;
    }

    /**
     * Whether the body has to be analysed; end() must follow when it has
     */
    public static function start(string $id, SourceAnalyzer $source, Context $context, ?Context $global_context): bool
    {
        $codebase = $source->getCodebase();

        if (self::$current !== null
            || $codebase->alter_code
            || $codebase->store_node_types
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

            if (count(self::$answers[$id]) > self::MAX_ANSWERS) {
                array_shift(self::$answers[$id]);
            }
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
     * @return ?array<string, Union|string|null>
     */
    public static function suspend(): ?array
    {
        $current = self::$current;
        self::$current = null;

        return $current;
    }

    /**
     * @param ?array<string, Union|string|null> $current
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
                $new_answer = $kind === 's' ? $scope : self::answer($kind, substr($question, 2));

                if ($answer instanceof Union && $new_answer instanceof Union
                    // a variable bound to a global has its own node
                    ? !self::isSameType($answer, $new_answer, $kind !== 'g')
                    : $answer !== $new_answer
                ) {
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

    private static function answer(string $kind, string $name): Union|string|null
    {
        switch ($kind) {
            case 'f':
                return self::getRootFileStorage()->declaring_function_ids[$name] ?? null;
            case 'd':
                return self::getRootFileStorage()->declaring_constants[$name] ?? null;
            case 'c':
                return self::$global_context->constants[$name] ?? null;
            case 'g':
                // included from a function, only the variables it binds by `global` are globals
                $file_context = self::$global_context;
                $is_included_from_function = $file_context !== null && !$file_context->is_global;

                return ($is_included_from_function ? $file_context->bound_globals[$name] ?? null : null)
                    ?? GlobalAnalyzer::getTypeFoundByFunctions(
                        ProjectAnalyzer::getInstance()->getCodebase(),
                        $is_included_from_function ? null : $file_context,
                        $name,
                    );
            default:
                return self::$file_analyzer?->getIncludeState($name);
        }
    }

    private static function getRootFileStorage(): FileStorage
    {
        return FileStorageProvider::getAll()[strtolower(self::$root_file_path)];
    }

    /** @psalm-mutation-free */
    private static function isSameType(Union $type, Union $other, bool $compare_nodes): bool
    {
        return $type->equals($other, true, $compare_nodes)
            && $type->kind_from_docblock === $other->kind_from_docblock
            && $type->from_array_key === $other->from_array_key
            && $type->int_mask_bits === $other->int_mask_bits
            && $type->from_property === $other->from_property
            && $type->from_static_property === $other->from_static_property
            && $type->from_global_state === $other->from_global_state
            && $type->possibly_missing_offset === $other->possibly_missing_offset
            && $type->ignore_isset === $other->ignore_isset
            && $type->explicit_never === $other->explicit_never
            && $type->from_template_default === $other->from_template_default
            && $type->allow_mutations === $other->allow_mutations
            && $type->has_mutations === $other->has_mutations;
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
