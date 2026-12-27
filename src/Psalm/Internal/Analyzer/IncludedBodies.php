<?php

declare(strict_types=1);

namespace Psalm\Internal\Analyzer;

use Psalm\Context;
use Psalm\Internal\Analyzer\Statements\Expression\Call\ParamPropertyMutationResolver;
use Psalm\Internal\Analyzer\Statements\Expression\ObjectHandOffAnalyzer;
use Psalm\Internal\Analyzer\Statements\GlobalAnalyzer;
use Psalm\Internal\Provider\FileStorageProvider;
use Psalm\IssueBuffer;
use Psalm\Type\Union;

use function array_keys;
use function array_shift;
use function count;
use function implode;
use function strtolower;

/**
 * The body of a function or method of a file that others include is analysed for each of them, as what it reads may
 * depend on the file that includes it. Here is what each analysis read of that file: the body isn't analysed again
 * for a file giving it the same.
 *
 * @psalm-type Answers = array<string, array<string, Union|string|null>>
 * @internal
 */
final class IncludedBodies
{
    public const FUNCTION = 'function';
    public const CONSTANT = 'constant';
    public const DECLARED_CONSTANT = 'declared constant';
    public const GLOBAL = 'global';
    public const INCLUDE = 'include';

    /** Beyond it, looking for the same answers costs more than it saves */
    private const MAX_ANALYSES = 50;

    /** @var array<string, non-empty-list<array{string, Answers}>> the scope and the answers of the analyses of each body */
    private static array $analyses = [];

    /** @var ?array<string, array<string, true>> what the recorded body read, null when no body is recorded */
    private static ?array $read = null;

    private static bool $is_reusable = true;

    private static string $scope = '';

    private static string $root_file_path = '';

    private static ?Context $global_context = null;

    private static ?FileAnalyzer $file_analyzer = null;

    /** @psalm-capabilities write-globals */
    public static function clearCache(): void
    {
        self::$analyses = [];
        self::$read = null;
        self::release();
    }

    /**
     * Whether the body has to be analysed; end() must follow when it has
     */
    public static function start(string $id, SourceAnalyzer $source, Context $context, ?Context $global_context): bool
    {
        $codebase = $source->getCodebase();

        if (self::$read !== null
            || $codebase->alter_code
            || $codebase->store_node_types
            || $context->collect_initializations
            // the scan does not know every include: one with a computed path is only found by the analysis
            || ($source->getRootFilePath() === $source->getFilePath()
                && !$codebase->file_storage_provider->get($source->getFilePath())->required_by_file_paths)
        ) {
            return true;
        }

        self::$file_analyzer = $source->getFileAnalyzer();
        self::$root_file_path = $source->getRootFilePath();
        self::$global_context = $global_context;
        self::$scope = self::describeScope($context);

        // the analysis of the file itself counts the types it knows
        if (self::$root_file_path !== $source->getFilePath() && self::isAnswered($id)) {
            self::release();

            return false;
        }

        // recorded issues may be discarded
        if (IssueBuffer::isRecording()) {
            self::release();

            return true;
        }

        // what they memoize was read for another body
        GlobalAnalyzer::clearCache();
        ParamPropertyMutationResolver::clearCache();
        ObjectHandOffAnalyzer::clearCache();

        self::$read = [];
        self::$is_reusable = true;

        return true;
    }

    /**
     * @param bool $was_recording whether the body is the one start() records, and not one inside of it
     */
    public static function end(string $id, bool $was_recording): void
    {
        if (!$was_recording || self::$read === null) {
            return;
        }

        if (self::$is_reusable) {
            $answers = [];

            foreach (self::$read as $kind => $names) {
                foreach ($names as $name => $_) {
                    $answers[$kind][$name] = self::answer($kind, (string) $name);
                }
            }

            self::$analyses[$id][] = [self::$scope, $answers];

            if (count(self::$analyses[$id]) > self::MAX_ANALYSES) {
                array_shift(self::$analyses[$id]);
            }
        }

        self::$read = null;
        self::release();
    }

    /**
     * The analyzer holds the project, whose caches lock their directory
     *
     * @psalm-capabilities write-globals
     */
    private static function release(): void
    {
        self::$global_context = null;
        self::$file_analyzer = null;
    }

    /** @psalm-capabilities read-globals */
    public static function isRecording(): bool
    {
        return self::$read !== null;
    }

    /**
     * The code being analysed reads something that depends on the file including it. Recording it changes no result, so
     * it is typed as writing no more than references, which code of any purity may call.
     *
     * @psalm-capabilities write-refs
     * @psalm-suppress ImpureStaticProperty
     */
    public static function read(string $kind, string $name): void
    {
        if (self::$read !== null) {
            self::$read[$kind][$name] = true;
        }
    }

    /**
     * The code of an included file is about to be analysed, with the variables of the body
     *
     * @return ?array<string, array<string, true>>
     */
    public static function suspend(): ?array
    {
        $read = self::$read;
        self::$read = null;

        return $read;
    }

    /**
     * @param ?array<string, array<string, true>> $read
     */
    public static function resume(?array $read): void
    {
        self::$read = $read;

        if ($read !== null) {
            self::$is_reusable = false;
        }
    }

    private static function isAnswered(string $id): bool
    {
        foreach (self::$analyses[$id] ?? [] as [$scope, $answers]) {
            if ($scope !== self::$scope || !self::hasSameAnswers($answers)) {
                continue;
            }

            // the variables of the includer that the body binds are used
            foreach ($answers[self::GLOBAL] ?? [] as $var_id => $_) {
                if (self::$global_context?->hasVariable($var_id)) {
                    self::$global_context->referenced_globals[$var_id] = true;
                }
            }

            return true;
        }

        return false;
    }

    /**
     * @param Answers $answers
     */
    private static function hasSameAnswers(array $answers): bool
    {
        foreach ($answers as $kind => $answers_by_name) {
            foreach ($answers_by_name as $name => $answer) {
                $new_answer = self::answer($kind, (string) $name);

                if ($answer instanceof Union && $new_answer instanceof Union
                    // a variable bound to a global has its own node
                    ? !self::isSameType($answer, $new_answer, $kind !== self::GLOBAL)
                    : $answer !== $new_answer
                ) {
                    return false;
                }
            }
        }

        return true;
    }

    private static function answer(string $kind, string $name): Union|string|null
    {
        switch ($kind) {
            case self::FUNCTION:
                return FileStorageProvider::getAll()[strtolower(self::$root_file_path)]->declaring_function_ids[$name]
                    ?? null;
            case self::DECLARED_CONSTANT:
                $file_storages = FileStorageProvider::getAll();
                $file_path = $file_storages[strtolower(self::$root_file_path)]->declaring_constants[$name] ?? null;
                $file_storage = $file_path !== null ? $file_storages[strtolower($file_path)] ?? null : null;

                // each of the files including it may define the constant
                return isset($file_storage->unresolved_constants[$name])
                    || isset($file_storage->deprecated_constants[$name])
                    ? $file_path
                    : $file_storage->constants[$name] ?? $file_path;
            case self::CONSTANT:
                return self::$global_context->constants[$name] ?? null;
            case self::GLOBAL:
                $file_context = self::$global_context;
                // included from a function, only the variables it binds by `global` are globals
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

    /** @psalm-pure */
    private static function isSameType(Union $type, Union $other, bool $compare_nodes): bool
    {
        // the code of an included file makes new nodes, with the same ids, for each file including it
        return $type->equals($other, true, false)
            && (!$compare_nodes || array_keys($type->parent_nodes) === array_keys($other->parent_nodes))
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
        // a function of a file included from a method runs outside of the class, but is analysed with it
        return $context->self
            . '|' . (int) $context->check_classes
            . (int) $context->check_variables . (int) $context->check_methods
            . (int) $context->check_consts . (int) $context->check_functions
            . (int) (self::$file_analyzer->cli_only ?? false)
            . (int) (self::$global_context !== null) . (int) (self::$global_context->is_global ?? false)
            . '|' . implode(',', array_keys($context->phantom_classes))
            . '|' . implode(',', array_keys($context->negated_phantom_classes))
            . '|' . implode(',', array_keys($context->phantom_functions));
    }
}
