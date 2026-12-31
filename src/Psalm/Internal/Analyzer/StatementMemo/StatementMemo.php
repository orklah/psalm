<?php

declare(strict_types=1);

namespace Psalm\Internal\Analyzer\StatementMemo;

use PhpParser\Node\Stmt;
use Psalm\Context;
use Psalm\Internal\Analyzer\Statements\BreakAnalyzer;
use Psalm\Internal\Analyzer\Statements\ContinueAnalyzer;
use Psalm\Internal\Analyzer\Statements\ReturnAnalyzer;
use Psalm\Internal\Analyzer\StatementsAnalyzer;
use Psalm\Internal\Clause;
use Psalm\Internal\DataFlow\DataFlowNode;
use Psalm\Internal\TypeVisitor\ContainsTypeVariableVisitor;
use Psalm\Issue\CodeIssue;
use Psalm\IssueBuffer;
use Psalm\Node\VirtualNode;
use Psalm\Type\TypeNode;
use Psalm\Type\Union;

use function array_any;
use function array_diff_key;
use function array_filter;
use function array_key_exists;
use function array_map;
use function array_slice;
use function array_unique;
use function array_values;
use function count;
use function get_object_vars;
use function is_array;
use function is_object;
use function ksort;
use function preg_match;
use function preg_match_all;
use function spl_object_id;
use function str_contains;
use function str_starts_with;
use function strpos;
use function strtolower;
use function strcspn;
use function substr;

/**
 * Each pass over a loop analyses its body again, though most of its statements start as they did in the pass before.
 * While the outermost loop of a function is analysed, this keeps what the last analysis of each statement started
 * with and what it did: when the statement starts the same way again, this is done again without analysing it.
 *
 * What a statement starts with is the whole context, except what it holds of the variables the statement doesn't
 * name (see self::KEYED_BY_VAR), which are left as they are. What it did to the taint graph, to the storages or to
 * the references of the file is still there.
 *
 * @internal
 */
final class StatementMemo
{
    /**
     * The properties of the context that hold something for each variable: only what they hold for the variables the
     * statement depends on has to be the same
     */
    private const KEYED_BY_VAR = [
        'vars_in_scope' => true,
        'vars_possibly_in_scope' => true,
        'assigned_var_ids' => true,
        'possibly_assigned_var_ids' => true,
        'branch_assigned_var_offsets' => true,
        'cond_referenced_var_ids' => true,
        'referenced_counts' => true,
        'arrays_before_item_writes' => true,
        'parent_remove_vars' => true,
    ];

    /** What an assignment gives the variable it overwrites, whatever these held for it */
    private const SET_BY_ASSIGNMENT = [
        'vars_in_scope' => true,
        'vars_possibly_in_scope' => true,
        'assigned_var_ids' => true,
        'possibly_assigned_var_ids' => true,
    ];

    /**
     * What differs from a pass to the next, compared otherwise or only used by the exits, which are replayed. The
     * stamps of $parent_remove_vars are only compared with those of the same analysis, and $types_assigned_in_try is
     * only read in a try, which starts it over.
     */
    private const NOT_COMPARED = [
        'parent_remove_vars' => true,
        'loop_scope' => true,
        'case_scope' => true,
        'reconciled_expression_clauses' => true,
        'types_assigned_in_try' => true,
    ];

    /** @var array<string, true> memos and what differs when they are filled */
    private const MEMO_PROPERTIES = [
        'id' => true,
        'exact_id' => true,
        'checked' => true,
    ];

    /**
     * How many analyses of a statement are kept besides the last one: an inner loop starts each pass of the outer one
     * as it started the previous one, not as it ended it
     */
    private const OLDER_RECORDS = 3;

    /** False to analyse every statement again: the tests check that it changes nothing */
    public static bool $is_enabled = true;

    /** @var array<int, StatementFootprint> by the id of the statement, which the footprint holds */
    private array $footprints = [];

    /** @var array<int, StatementRecord> the last analysis of each statement, the one the node data is about */
    private array $records = [];

    /** @var array<int, list<StatementRecord>> earlier ones, the last first */
    private array $older_records = [];

    /** @var array<string, list<string>> the properties and methods in an id, in lowercase */
    private array $names_by_var_id = [];

    /** @var list<StatementExit> the exits of the statements being recorded */
    private array $exits = [];

    public static array $bad = []; public static int $checked = 0; private static int $verifying = 0; private static bool $said = false;
    private static function diff(object $a, object $b): string { $y = (array) $b; foreach ((array) $a as $k => $v) { if (isset(self::MEMO_PROPERTIES[$k]) || self::isSame($v, $y[$k] ?? null)) { continue; } if (is_array($v) && is_array($y[$k] ?? null)) { foreach ($v as $i => $w) { if (is_object($w) && isset($y[$k][$i]) && $w::class === $y[$k][$i]::class && !self::isSame($w, $y[$k][$i])) { return '.' . $k . '[' . substr(strrchr($w::class, '\\'), 1) . ']' . self::diff($w, $y[$k][$i]); } } return '.' . $k . (count($v) === count($y[$k]) ? '(items)' : '(count)'); } return '.' . $k . (is_scalar($v) || $v === null ? '=' . var_export($v, true) : (is_object($v) && is_object($y[$k] ?? null) ? self::diff($v, $y[$k]) : '')); } return '?'; }
    private static function show(mixed $v): string {
        return match (true) { $v instanceof Union => $v->getId() . ' {' . implode(',', array_map(static fn($k) => substr((string) $k, -40), array_keys($v->parent_nodes))) . '}',
            is_array($v) => '[' . implode(', ', array_map(static fn($k, $x) => $k . '=>' . self::show($x), array_keys($v), $v)) . ']', is_object($v) => $v instanceof Clause ? 'clause ' . $v->hash : $v::class, default => var_export($v, true) };
    }
    private function verify(StatementRecord $record, StatementFootprint $footprint, Context $context, array $state, ?Context $global_context): ?bool {
        if (!self::$said) { self::$said = true; register_shutdown_function(static function (): void {
            $o = 'CHECKED ' . self::$checked . "\n"; uasort(self::$bad, static fn($a, $b) => $b[0] <=> $a[0]);
            foreach (self::$bad as $k => [$n, $ex]) { $o .= "BAD $n $k\n"; foreach ($ex as $e) { $o .= '     ' . strtr(substr($e, 0, 700), "\n", ' ') . "\n"; } }
            file_put_contents(getenv('LOOPPROBE_OUT') ?: 'php://stderr', $o, FILE_APPEND); }); }
        $expected = clone $context; $expected->included_files = $context->included_files;
        $stamp = Context::getLatestRemovalStamp();
        self::applyChanges($expected, $record->changes, $record->stamps[0], $stamp, $record->before['parent_remove_vars'], $context->parent_remove_vars);
        $old_data = $record->node_data; self::$checked++; self::$verifying++;
        $r = $this->record($footprint, $context, $state, $global_context);
        self::$verifying--;
        $new = $this->records[spl_object_id($footprint->stmt)];
        $where = $this->statements_analyzer->getFilePath() . ':' . $footprint->stmt->getStartLine() . ' ' . substr($footprint->stmt::class, 20);
        $bad = static function (string $k, string $e) use ($where): void { self::$bad[$k] ??= [0, []]; self::$bad[$k][0]++; if (count(self::$bad[$k][1]) < 6) { self::$bad[$k][1][] = $where . ' ' . $e; } };
        if (!$new->is_replayable) { $bad('not replayable now', ''); return $r; }
        foreach ($expected->getState() as $name => $value) {
            $actual = $context->$name;
            if ($value === $actual || $name === 'arrays_before_item_writes' || $name === 'cond_referenced_var_ids' || $name === 'types_assigned_in_try' || self::isSame($value, $actual)) { continue; }
            if (is_array($value) && is_array($actual)) {
                $any = false;
                foreach ($value + $actual as $k => $_) {
                    $x = $value[$k] ?? null; $y = $actual[$k] ?? null;
                    if ($x !== $y && !self::isSame($x, $y) && !($name === 'parent_remove_vars' && is_int($x) && is_int($y)) && !($x instanceof Clause && $y instanceof Clause && $x->wedge && $y->wedge) && !($x instanceof \Psalm\Internal\ReferenceConstraint && $x == $y)) { $any = true;
                        $kind = $x instanceof Union && $y instanceof Union && $x->getId() === $y->getId() ? (array_keys($x->parent_nodes) === array_keys($y->parent_nodes) ? ' flags/inner' . self::diff($x, $y) : ' parents') : '';
                        $bad($name . $kind, "$k: expected " . self::show($x) . ' ACTUAL ' . self::show($y)); break; }
                }
                if (!$any && false) { $bad($name . ' order', substr(implode(',', array_keys($value)), 0, 300) . ' ACTUAL ' . substr(implode(',', array_keys($actual)), 0, 300)); }
            } else { $bad($name, self::show($value) . ' ACTUAL ' . self::show($actual)); }
        }
        $issue = static fn(CodeIssue $i): string => $i::getIssueType() . ':' . $i->code_location->raw_file_start . ':' . $i->message;
        $a = array_map($issue, $record->issues); $b = array_map($issue, $new->issues);
        if ($a !== $b) { $bad('issues' . (array_diff($a, $b) || array_diff($b, $a) ? '' : ' order'), 'replayed only: ' . implode(' | ', array_diff($a, $b)) . ' ACTUAL only: ' . implode(' | ', array_diff($b, $a))); }
        foreach ($old_data[0] ?? [] as $j => $type) { $now = $this->statements_analyzer->node_data->getType($footprint->exprs[$j]);
            if ($now === null || !self::isSame($type, $now)) { $bad('node type' . ($now && $now->getId() === $type->getId() ? ' same id' . (array_keys($now->parent_nodes) === array_keys($type->parent_nodes) ? self::diff($type, $now) : '') : ''), $footprint->exprs[$j]::class . ' ' . self::show($type) . ' ACTUAL ' . self::show($now)); break; } }
        if ($record->mixed_counts !== $new->mixed_counts) { $bad('mixed counts', self::show($record->mixed_counts) . self::show($new->mixed_counts)); }
        if ($record->final_actions !== $new->final_actions) { $bad('final actions', self::show($record->final_actions) . self::show($new->final_actions)); }
        if (count($record->exits) !== count($new->exits)) { $bad('exits', count($record->exits) . ' ' . count($new->exits)); }
        if ($record->removed_issues !== $new->removed_issues) { $bad('removed issues', ''); }
        return $r;
    }

    /** How many statements are being recorded */
    private int $depth = 0;

    /** Whether the file may have a `switch (true)` */
    private readonly bool $has_switch_true;

    public function __construct(private readonly StatementsAnalyzer $statements_analyzer)
    {
        $this->has_switch_true = preg_match(
            '/\bswitch\b[^{:]*\btrue\b/i',
            $statements_analyzer->codebase->getFileContents($statements_analyzer->getFilePath()),
        ) !== 0;
    }

    /**
     * Analyses the statement, or does what its last analysis did if it started the same way
     */
    public function analyze(Stmt $stmt, Context $context, ?Context $global_context): ?bool
    {
        if ($stmt instanceof VirtualNode || $this->statements_analyzer->node_data->isTrialInProgress()) {
            return $this->statements_analyzer->analyzeStatement($stmt, $context, $global_context);
        }

        if ($stmt instanceof Stmt\Break_ || $stmt instanceof Stmt\Continue_) {
            if ($this->depth > 0 && (!$context->has_returned || $context->collect_initializations)) {
                $this->exits[] = new StatementExit($stmt, $this->getExitState($context));
            }

            return $this->statements_analyzer->analyzeStatement($stmt, $context, $global_context);
        }

        $id = spl_object_id($stmt);
        $footprint = $this->footprints[$id] ?? $this->getFootprint($stmt);

        if (!$this->isAllowed($footprint, $context)) {
            $this->setRecord($id, new StatementRecord($footprint));

            return $this->statements_analyzer->analyzeStatement($stmt, $context, $global_context);
        }

        $state = $context->getState();
        $last_record = $this->records[$id] ?? null;

        if ($last_record !== null) {
            // an earlier analysis was made with the node data of its time, which is set again
            $starts_without_node_data = $last_record->node_data !== null;

            foreach ([$last_record, ...$this->older_records[$id] ?? []] as $record) {
                if ($record->is_replayable
                    && $record->started_without_node_data === $starts_without_node_data
                    && $this->startsTheSame($record, $context, $state)
                    && !self::isNodeDataLost($record)
                ) {
            return $this->verify($record, $footprint, $context, $state, $global_context);
                }
            }
        }

        return $this->record($footprint, $context, $state, $global_context);
    }

    /**
     * What an earlier pass computed of the expressions of the statement is no longer true of the next one, unless the
     * statement starts the same way
     */
    public function detach(Stmt $stmt): void
    {
        $id = spl_object_id($stmt);
        $footprint = $this->footprints[$id] ?? $this->getFootprint($stmt);
        $record = $this->records[$id] ?? null;

        if ($record === null || $record->node_data === null) {
            $node_data = $this->statements_analyzer->node_data->detach($footprint->exprs);

            if ($record !== null) {
                $record->node_data = $node_data;
            }
        }

        foreach ($footprint->nested as $nested_stmt) {
            $this->detach($nested_stmt);
        }
    }

    private function attach(StatementRecord $record): void
    {
        $this->setRecord(spl_object_id($record->footprint->stmt), $record);

        if ($record->node_data !== null) {
            $this->statements_analyzer->node_data->attach($record->footprint->exprs, $record->node_data);
            $record->node_data = null;
        }

        foreach ($record->nested as $nested_record) {
            $this->attach($nested_record);
        }
    }

    private static function isNodeDataLost(StatementRecord $record): bool
    {
        return $record->is_node_data_lost || array_any($record->nested, self::isNodeDataLost(...));
    }

    /**
     * Makes it the last analysis of the statement
     */
    private function setRecord(int $id, StatementRecord $record): void
    {
        $last_record = $this->records[$id] ?? null;

        if ($last_record === $record) {
            return;
        }

        if ($last_record !== null && $last_record->node_data === null) {
            $last_record->is_node_data_lost = true;
        }

        $this->records[$id] = $record;
        $older_records = [];

        foreach ([$last_record, ...$this->older_records[$id] ?? []] as $older_record) {
            if ($older_record !== null
                && $older_record !== $record
                && $older_record->is_replayable
                && !$older_record->is_node_data_lost
                && count($older_records) < self::OLDER_RECORDS
            ) {
                $older_records[] = $older_record;
            }
        }

        $this->older_records[$id] = $older_records;
    }

    /**
     * Called where the state at a `return` is recorded
     */
    public function addReturn(Context $context): void
    {
        if ($this->depth > 0 && !$this->statements_analyzer->node_data->isTrialInProgress()) {
            $this->exits[] = new StatementExit(null, $this->getExitState($context));
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function getExitState(Context $context): ?array
    {
        return $context->finally_scope !== null ? null : $context->getState();
    }

    private function getFootprint(Stmt $stmt): StatementFootprint
    {
        $footprint = new StatementFootprint($stmt);

        foreach ($footprint->nested as $nested_stmt) {
            $footprint->addNested($this->footprints[spl_object_id($nested_stmt)] ?? $this->getFootprint($nested_stmt));
        }

        return $this->footprints[spl_object_id($stmt)] = $footprint;
    }

    /**
     * Whether a later analysis of the statement could be replaced by this one
     */
    private function isAllowed(StatementFootprint $footprint, Context $context): bool
    {
        return !$footprint->is_dynamic
            && !$footprint->jumps_through_blocks
            && $context->loop_scope !== null
            && $context->try_scope === null
            && $context->finally_scope === null
            && $context->getUnsealed() === null
            && $this->statements_analyzer->canRepeatStatements();
    }

    /**
     * @param array<string, mixed> $state
     */
    private function record(
        StatementFootprint $footprint,
        Context $context,
        array $state,
        ?Context $global_context,
    ): ?bool {
        $record = new StatementRecord($footprint);
        $statements_analyzer = $this->statements_analyzer;
        $analyzer = $statements_analyzer->codebase->analyzer;
        $file_path = $statements_analyzer->getFilePath();
        $loop_scope = $context->loop_scope;
        $case_scope = $context->case_scope;
        $references_in_scope = $context->references_in_scope;

        if ($loop_scope === null) {
            return $statements_analyzer->analyzeStatement($footprint->stmt, $context, $global_context);
        }

        $old_record = $this->records[spl_object_id($footprint->stmt)] ?? null;
        $record->started_without_node_data = $old_record !== null
            ? $old_record->node_data !== null
            : !$statements_analyzer->node_data->hasTypeOfAny($footprint->exprs);
        $record->before = $state;
        $record->shared_slots = $context->getSharedSlots();
        $record->vars_with_type_read = Context::getVarsWithTypeReadCount();
        $record->assigned_root_var_ids = $loop_scope->assigned_root_var_ids;
        $record->written_root_var_ids = $loop_scope->written_root_var_ids;

        $pass_assigned_types = $loop_scope->pass_assigned_types;

        foreach ($pass_assigned_types as $var_id => $type) {
            if (isset($footprint->var_ids[$var_id]) && $type === ($context->vars_in_scope[$var_id] ?? null)) {
                $record->holds_pass_assigned[$var_id] = true;
            }
        }

        // the statement adds to these: they are emptied to tell what it adds
        $final_actions = $loop_scope->final_actions;
        $loop_vars_possibly_in_scope = $loop_scope->vars_possibly_in_scope;
        $loop_scope->vars_possibly_in_scope = [];

        if ($footprint->has_try) {
            $record->final_actions_before = $final_actions;
        } else {
            $loop_scope->final_actions = [];
        }

        $leaves_case = $case_scope?->has_nested_statement_leaving_it;

        if ($case_scope !== null) {
            $case_scope->has_nested_statement_leaving_it = false;
        }

        $other_loop_state = self::getOtherLoopState(get_object_vars($loop_scope));
        $stamp = Context::getLatestRemovalStamp();
        $mixed_counts = $analyzer->getMixedCountsForFile($file_path);
        $type_variable_version = $statements_analyzer->type_variable_tracker->version;
        $call_variable_count = $statements_analyzer->type_variable_tracker->call_variable_count;
        $property_assertion_count = $statements_analyzer->node_data->property_assertion_count;
        $record->captured_by_reference = $statements_analyzer->getVarsCapturedByReference();
        $outer_mixed_assignments = $statements_analyzer->getOuterMixedAssignments();
        $recording_level = IssueBuffer::getRecordingLevel();
        $issues = IssueBuffer::getRecordedIssues();
        $removed_issue_count = count(IssueBuffer::getRemovedIssues());
        $exit_count = count($this->exits);
        ++$this->depth;

        $result = $statements_analyzer->analyzeStatement($footprint->stmt, $context, $global_context);

        --$this->depth;
        $exits = array_slice($this->exits, $exit_count);

        if ($this->depth === 0) {
            $this->exits = [];
        }

        $this->setRecord(spl_object_id($footprint->stmt), $record);

        foreach ($footprint->nested as $nested_stmt) {
            $nested_record = $this->records[spl_object_id($nested_stmt)] ?? null;

            // not reached this time when its node data is still out
            if ($nested_record !== null && $nested_record->node_data === null) {
                $record->nested[] = $nested_record;
            }
        }

        $record->final_actions = $loop_scope->final_actions;
        $record->loop_vars_possibly_in_scope = $loop_scope->vars_possibly_in_scope;
        $record->leaves_case = $case_scope !== null && $case_scope->has_nested_statement_leaving_it;

        self::mergeLoopActions($record, $context, $final_actions, $loop_vars_possibly_in_scope);

        if ($case_scope !== null) {
            $case_scope->has_nested_statement_leaving_it = $leaves_case || $record->leaves_case;
        }

        if ($result === false
            || $statements_analyzer->analysis_stopped
            || $context->loop_scope !== $loop_scope
            // binding a reference shares the slot of a variable, which replaying doesn't
            || $context->references_in_scope !== $references_in_scope
            || $context->getSharedSlots() !== $record->shared_slots
            || $type_variable_version !== $statements_analyzer->type_variable_tracker->version
            || !$statements_analyzer->canRepeatStatements()
            || $record->captured_by_reference !== $statements_analyzer->getVarsCapturedByReference()
        ) {
            return $result;
        }

        foreach ($exits as $exit) {
            if ($exit->jump !== null && !isset($footprint->jumps[spl_object_id($exit->jump)])) {
                continue;
            }

            if ($exit->state === null || $exit->state['references_in_scope'] !== $references_in_scope) {
                return $result;
            }

            $record->exits[] = new StatementExit($exit->jump, $exit->state);
        }

        // what a jump does to the loop is done again by replaying it
        if ($footprint->jumps === []
            && $other_loop_state !== self::getOtherLoopState(get_object_vars($loop_scope))
        ) {
            return $result;
        }

        foreach ($loop_scope->pass_assigned_types as $var_id => $type) {
            if ($type !== ($pass_assigned_types[$var_id] ?? null)) {
                $record->pass_assigned_types[$var_id] = $type;
            }
        }

        foreach (array_diff_key($pass_assigned_types, $loop_scope->pass_assigned_types) as $var_id => $_) {
            $record->pass_assigned_types[$var_id] = null;
        }

        foreach (array_slice(IssueBuffer::getRemovedIssues(), $removed_issue_count) as [$level, $removed_issue]) {
            // one only removed from what an inner loop recorded has no effect here
            if ($removed_issue[3] || $level <= $recording_level) {
                $record->removed_issues[] = $removed_issue;
            }
        }

        foreach ($statements_analyzer->getOuterMixedAssignments() as $offset => $assignment) {
            if (($outer_mixed_assignments[$offset] ?? null) !== $assignment) {
                $record->outer_mixed_assignments[$offset] = $assignment;
            }
        }

        $new_mixed_counts = $analyzer->getMixedCountsForFile($file_path);
        $record->mixed_counts = [$new_mixed_counts[0] - $mixed_counts[0], $new_mixed_counts[1] - $mixed_counts[1]];
        $record->issues = self::getNewIssues($issues, IssueBuffer::getRecordedIssues());
        $record->stamps = [$stamp, Context::getLatestRemovalStamp()];
        $record->type_variable_version = $type_variable_version;
        $record->uses_type_variables
            = $call_variable_count !== $statements_analyzer->type_variable_tracker->call_variable_count;
        $record->asserts_property
            = $property_assertion_count !== $statements_analyzer->node_data->property_assertion_count;
        $record->assignment_count = count($statements_analyzer->getUnusedVarLocations());
        $record->after = $context->getState();
        $record->is_replayable = true;

        return $result;
    }

    /**
     * @param array<int, CodeIssue> $old_issues
     * @param array<int, CodeIssue> $issues
     * @return list<CodeIssue>
     */
    private static function getNewIssues(array $old_issues, array $issues): array
    {
        if ($issues === $old_issues) {
            return [];
        }

        // some of the old ones may have been removed
        $old_ids = [];

        foreach ($old_issues as $issue) {
            $old_ids[spl_object_id($issue)] = true;
        }

        return array_values(array_filter(
            $issues,
            static fn(CodeIssue $issue): bool => !isset($old_ids[spl_object_id($issue)]),
        ));
    }

    /**
     * @param array<string, mixed> $loop_state
     * @return array<string, mixed> without what the statements add to, or what the exits do again
     */
    private static function getOtherLoopState(array $loop_state): array
    {
        unset(
            $loop_state['final_actions'],
            $loop_state['vars_possibly_in_scope'],
            $loop_state['pass_assigned_types'],
            $loop_state['inner_loop_start_vars'],
        );

        return $loop_state;
    }

    /**
     * @param array<string> $final_actions what the loop had before the statement
     * @param array<string, bool> $vars_possibly_in_scope
     */
    private static function mergeLoopActions(
        StatementRecord $record,
        Context $context,
        array $final_actions,
        array $vars_possibly_in_scope,
    ): void {
        if ($context->loop_scope === null) {
            return;
        }

        $context->loop_scope->vars_possibly_in_scope = $vars_possibly_in_scope + $record->loop_vars_possibly_in_scope;

        if ($record->footprint->has_try) {
            $context->loop_scope->final_actions = $record->final_actions;
        } elseif ($record->footprint->stmt instanceof Stmt\If_) {
            // see IfElseAnalyzer::analyze()
            $context->loop_scope->final_actions = array_unique([...$final_actions, ...$record->final_actions]);
        } else {
            $context->loop_scope->final_actions = [...$final_actions, ...$record->final_actions];
        }
    }

    /**
     * @param array<string, mixed> $state
     */
    private function startsTheSame(StatementRecord $record, Context $context, array $state): bool
    {
        $loop_scope = $context->loop_scope;

        if ($loop_scope === null
            || $record->vars_with_type_read !== Context::getVarsWithTypeReadCount()
            || $record->assigned_root_var_ids !== $loop_scope->assigned_root_var_ids
            || $record->written_root_var_ids !== $loop_scope->written_root_var_ids
            || ($record->footprint->has_try && $record->final_actions_before !== $loop_scope->final_actions)
            || $record->shared_slots !== $context->getSharedSlots()
            || $record->captured_by_reference !== $this->statements_analyzer->getVarsCapturedByReference()
        ) {
            return false;
        }

        $overwritten_var_id = $this->getOverwrittenVarId($record, $context);
        /** @var array<string, Union> $old_vars_in_scope */
        $old_vars_in_scope = $record->before['vars_in_scope'];

        // most of the statements that don't start the same way differ there
        foreach ($record->footprint->var_ids as $var_id => $_) {
            $type = $context->vars_in_scope[$var_id] ?? null;
            $old_type = $old_vars_in_scope[$var_id] ?? null;

            if ($var_id !== $overwritten_var_id
                && (!self::isSame($old_type, $type)
                    || isset($record->holds_pass_assigned[$var_id])
                        !== ($type !== null && $type === ($loop_scope->pass_assigned_types[$var_id] ?? null)))
            ) {
                return false;
            }
        }

        if (!self::isSame($record->before['clauses'], $context->clauses)) {
            return false;
        }

        if (!$record->is_prepared) {
            $this->prepare($record);

            if (!$record->is_replayable) {
                return false;
            }
        }

        if ($record->type_variable_version !== $this->statements_analyzer->type_variable_tracker->version
            && $this->usesTypeVariables($record)
        ) {
            return false;
        }

        foreach ($state as $name => $value) {
            $old_value = $record->before[$name] ?? null;

            if ($value === $old_value || isset(self::NOT_COMPARED[$name])) {
                continue;
            }

            // the other conditions only look at what they reference themselves
            if ($name === 'cond_referenced_var_ids' && !$this->has_switch_true) {
                continue;
            }

            if (isset(self::KEYED_BY_VAR[$name]) && is_array($value) && is_array($old_value)) {
                if ($name === 'arrays_before_item_writes') {
                    $old_value = self::getWritesWithChanges($old_value, $record->before['parent_remove_vars']);
                    $value = self::getWritesWithChanges($value, $state['parent_remove_vars']);
                }

                if ($overwritten_var_id !== null && isset(self::SET_BY_ASSIGNMENT[$name])) {
                    unset($old_value[$overwritten_var_id], $value[$overwritten_var_id]);
                }

                if (!$this->isSameForVars($record, $name, $old_value, $value)) {
                    return false;
                }
            } elseif (!self::isSame($old_value, $value)) {
                return false;
            }
        }

        // the assignments a possibly undefined variable may come from
        if ($record->assignment_count !== count($this->statements_analyzer->getUnusedVarLocations())) {
            foreach ($record->var_ids as $var_id => $_) {
                if ($var_id !== $overwritten_var_id
                    && isset($context->vars_possibly_in_scope[$var_id])
                    && ($context->vars_in_scope[$var_id]->possibly_undefined ?? true)
                ) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * The variable the statement overwrites, when nothing tells more of it than its type: a write forgets the clauses,
     * the items and the properties it doesn't fit
     */
    private function getOverwrittenVarId(StatementRecord $record, Context $context): ?string
    {
        $overwritten_var_id = $record->footprint->overwritten_var_id;

        if ($overwritten_var_id === null
            || $context->references_in_scope !== []
            || $context->references_possibly_bound_to !== []
            || $context->captured_by_ref !== []
            || $record->captured_by_reference !== []
        ) {
            return null;
        }

        $overwritten = [$overwritten_var_id => true];

        foreach ($context->clauses as $clause) {
            foreach ($clause->possibilities as $var_id => $_) {
                if (self::dependsOnAnyOf((string) $var_id, $overwritten)) {
                    return null;
                }
            }
        }

        foreach ([$record->before['vars_in_scope'], $context->vars_in_scope] as $vars_in_scope) {
            /** @var array<string, Union> $vars_in_scope */
            foreach ($vars_in_scope as $var_id => $_) {
                if ($var_id !== $overwritten_var_id
                    && ($var_id[0] === '#' || self::dependsOnAnyOf($var_id, $overwritten))
                ) {
                    return null;
                }
            }
        }

        return $overwritten_var_id;
    }

    /**
     * Whether the bounds of a type variable, which may have changed since, may change its analysis
     */
    private function usesTypeVariables(StatementRecord $record): bool
    {
        if ($record->uses_type_variables) {
            return true;
        }

        /** @var array<string, Union> $vars_in_scope */
        $vars_in_scope = $record->before['vars_in_scope'];

        foreach ($vars_in_scope as $var_id => $type) {
            if ($this->isRelevant($record, $var_id) && (new ContainsTypeVariableVisitor())->isIn($type)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Finds what the statement depends on and what it changed
     */
    private function prepare(StatementRecord $record): void
    {
        $record->is_prepared = true;
        $before = $record->before;
        $record->needs_all_vars = $before['is_global'] === true;
        $record->var_ids = $record->footprint->var_ids;

        foreach (['bound_globals', 'referenced_globals', 'references_to_external_scope', 'by_ref_param_out_nodes',
            'byref_constraints', 'captured_by_ref'] as $name
        ) {
            /** @var array<string, mixed> $vars */
            $vars = $before[$name];

            foreach ($vars as $var_id => $_) {
                $record->var_ids[self::getRoot($var_id)] = true;
            }
        }

        foreach ($record->captured_by_reference as $var_id => $_) {
            $record->var_ids[self::getRoot($var_id)] = true;
        }

        $record->needs_all_properties = $record->footprint->needs_all_properties
            || $record->asserts_property
            || $before['collect_initializations'] === true
            || $before['collect_mutations'] === true
            || $before['captured_by_ref'] !== []
            || $record->captured_by_reference !== []
            || $before['references_in_scope'] !== []
            || $before['references_possibly_bound_to'] !== []
            || $before['inside_conditional'] === true;

        foreach ([$record->after, ...array_map(
            static fn(StatementExit $exit): array => $exit->state ?? [],
            $record->exits,
        )] as $state) {
            /** @var array<string, int> $stamps */
            $stamps = $state['parent_remove_vars'] ?? [];

            foreach ($stamps as $var_id => $stamp) {
                if ($stamp > $record->stamps[0]) {
                    if (str_starts_with($var_id, '#')) {
                        $record->forgets_properties = true;
                    } elseif (!self::isOfProperty($var_id) || isset($state['vars_in_scope'][$var_id])) {
                        // the other ones were forgotten
                        $record->written_var_ids[$var_id] = true;
                    }
                }
            }
        }

        // a write to a variable changes the ones bound to it
        /** @var array<string, array<string, true>> $possible_references */
        $possible_references = $before['references_possibly_bound_to'];

        foreach ($possible_references as $var_id => $target_ids) {
            foreach ([$var_id => true] + $target_ids as $target_id => $_) {
                $record->var_ids[self::getRoot($target_id)] = true;
            }
        }

        /** @var array<string, string> $references */
        $references = $before['references_in_scope'];

        foreach ($references + $record->shared_slots as $var_id => $referenced_var_id) {
            $record->var_ids[self::getRoot($var_id)] = true;
            $record->var_ids[self::getRoot($referenced_var_id)] = true;
        }

        // a clause on a variable of the statement tells something of the other ones it is about
        /** @var list<Clause> $clauses */
        $clauses = $before['clauses'];

        do {
            $var_added = false;

            foreach ($clauses as $i => $clause) {
                $var_ids = [];
                $is_about_statement = false;

                foreach ($clause->possibilities as $var_id => $_) {
                    $var_ids[self::getRoot((string) $var_id)] = true;
                    $is_about_statement = $is_about_statement || $this->isRelevant($record, (string) $var_id);
                }

                if ($is_about_statement) {
                    unset($clauses[$i]);

                    if (array_diff_key($var_ids, $record->var_ids) !== []) {
                        $record->var_ids += $var_ids;
                        $var_added = true;
                    }
                }
            }
        } while ($var_added);

        $record->changes = $this->getChanges($record, $record->after);

        foreach ($record->exits as $exit) {
            if ($exit->state !== null) {
                $exit->changes = $this->getChanges($record, $exit->state);
            }
        }
    }

    /**
     * @param array<string, mixed> $after
     * @return array{array<string, mixed>, array<string, array{array<string, mixed>, list<string>}>} the properties
     *         that changed, and what changed in the ones keyed by variable: what was set and unset
     */
    private function getChanges(StatementRecord $record, array $after): array
    {
        $changes = [];
        $keyed_changes = [];

        foreach ($after as $name => $value) {
            $old_value = $record->before[$name] ?? null;

            if ($value === $old_value
                && ($record->footprint->overwritten_var_id === null || !isset(self::SET_BY_ASSIGNMENT[$name]))
            ) {
                continue;
            }

            if (!isset(self::KEYED_BY_VAR[$name]) || !is_array($value) || !is_array($old_value)) {
                $changes[$name] = $value;

                continue;
            }

            $set = [];
            $unset = [];

            /** @var mixed $item */
            foreach ($value as $key => $item) {
                $key = (string) $key;

                if (array_key_exists($key, $old_value)) {
                    if ($item === $old_value[$key]
                        && ($key !== $record->footprint->overwritten_var_id
                            || !isset(self::SET_BY_ASSIGNMENT[$name]))
                    ) {
                        continue;
                    }

                    if (!$this->isRelevant($record, $key)) {
                        if (!self::isOfProperty($key) && self::isSame($old_value[$key], $item)) {
                            continue;
                        }

                        $record->changed_keys[$name][$key] = true;
                    }
                } elseif (!$this->isRelevant($record, $key)) {
                    $record->changed_keys[$name][$key] = true;
                }

                // it may hold the stamp of a change, which replaying doesn't give
                if ($name === 'vars_in_scope' && str_starts_with($key, '#')) {
                    $record->is_replayable = false;
                }

                $set[$key] = $item;
            }

            foreach (array_diff_key($old_value, $value) as $key => $_) {
                $key = (string) $key;
                $unset[] = $key;

                if (!$this->isRelevant($record, $key)) {
                    $record->changed_keys[$name][$key] = true;
                }
            }

            if ($set !== [] || $unset !== []) {
                $keyed_changes[$name] = [$set, $unset];
            }
        }

        return [$changes, $keyed_changes];
    }

    /** @psalm-pure */
    private static function getRoot(string $var_id): string
    {
        return substr($var_id, 0, strcspn($var_id, '[-:('));
    }

    /**
     * Whether one of the variables the id is made of is among the given ones: `$a[$i]` goes with `$i` too
     *
     * @param array<string, true> $var_ids
     */
    private static function dependsOnAnyOf(string $var_id, array $var_ids): bool
    {
        if (isset($var_ids[self::getRoot($var_id)])) {
            return true;
        }

        if (strpos($var_id, '$', 1) === false) {
            return false;
        }

        preg_match_all('/\$\w+/', $var_id, $matches);

        return array_any($matches[0], static fn(string $name): bool => isset($var_ids[$name]));
    }

    /** @psalm-pure */
    private static function isOfProperty(string $var_id): bool
    {
        return str_contains($var_id, '->') || str_contains($var_id, '::') || str_contains($var_id, '(');
    }

    /**
     * Whether the statement names a property or a method of the id
     */
    private function namesPropertyOf(StatementRecord $record, string $var_id): bool
    {
        if (!isset($this->names_by_var_id[$var_id])) {
            preg_match_all('/(?:->|::\$?)(\w*)/', strtolower($var_id), $matches);
            $this->names_by_var_id[$var_id] = $matches[1] === [] ? [''] : $matches[1];
        }

        foreach ($this->names_by_var_id[$var_id] as $name) {
            if ($name === '' || isset($record->footprint->property_names[$name])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the statement does the same to a property it doesn't name whatever it holds: it leaves it as it is, or a
     * call in it makes it forget the property
     */
    private static function isTreatedTheSame(StatementRecord $record, string $var_id, mixed $a, mixed $b): bool
    {
        if (self::dependsOnAnyOf($var_id, $record->written_var_ids)) {
            return false;
        }

        if (!$record->forgets_properties) {
            return true;
        }

        return $a instanceof Union
            && $b instanceof Union
            && $a->has_mutations === $b->has_mutations
            && !isset($a->getAtomicTypes()['object'])
            && !isset($b->getAtomicTypes()['object']);
    }

    /**
     * Whether what the context holds for the variable may change the analysis of the statement. For the properties it
     * doesn't name, see isTreatedTheSame().
     */
    private function isRelevant(StatementRecord $record, string $var_id): bool
    {
        return $record->needs_all_vars
            || $var_id === ''
            || ($var_id[0] !== '$' && !self::isOfProperty($var_id))
            // the temporary variable of an expression
            || str_starts_with($var_id, '$<')
            || (self::isOfProperty($var_id)
                ? $record->needs_all_properties
                    || isset($record->written_var_ids[$var_id])
                    || $this->namesPropertyOf($record, $var_id)
                : self::dependsOnAnyOf($var_id, $record->var_ids));
    }

    /**
     * The stamps of $arrays_before_item_writes only tell which variables changed since
     *
     * @param array<string, array{Union, string, string, array<string, int>, bool}> $writes
     * @param array<string, int> $parent_remove_vars
     * @return array<string, array{Union, string, string, array<string, true>, bool}>
     * @psalm-pure
     */
    private static function getWritesWithChanges(array $writes, array $parent_remove_vars): array
    {
        foreach ($writes as $item_var_id => $write) {
            $changed = [];

            foreach ($parent_remove_vars as $var_id => $stamp) {
                if ($stamp !== ($write[3][$var_id] ?? null)) {
                    $changed[$var_id] = true;
                }
            }

            ksort($changed);
            $write[3] = $changed;
            $writes[$item_var_id] = $write;
        }

        return $writes;
    }

    private function isSameForVars(StatementRecord $record, string $name, array $old_value, array $value): bool
    {
        $changed_keys = $record->changed_keys[$name] ?? [];

        /** @var mixed $item */
        foreach ($value as $key => $item) {
            $is_known = array_key_exists($key, $old_value);

            if ($is_known && $item === $old_value[$key]) {
                continue;
            }

            if ((isset($changed_keys[$key]) || $this->isRelevant($record, (string) $key))
                && (!$is_known || !self::isSame($old_value[$key], $item))
            ) {
                return false;
            }

            if (self::isOfProperty((string) $key)
                && !self::isTreatedTheSame($record, (string) $key, $old_value[$key] ?? null, $item)
            ) {
                return false;
            }
        }

        foreach (array_diff_key($old_value, $value) as $key => $_) {
            if (isset($changed_keys[$key])
                || $this->isRelevant($record, (string) $key)
                || (self::isOfProperty((string) $key)
                    && !self::isTreatedTheSame($record, (string) $key, $old_value[$key], null))
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether two values made of types say the same: the same types in the same order, with the same flags and the
     * same data-flow nodes. False when in doubt.
     */
    private static function isSame(mixed $a, mixed $b): bool
    {
        if ($a === $b) {
            return true;
        }

        if (is_array($a)) {
            if (!is_array($b) || count($a) !== count($b)) {
                return false;
            }

            $keys = [];

            foreach ($b as $key => $_) {
                $keys[] = $key;
            }

            $i = 0;

            /** @var mixed $item */
            foreach ($a as $key => $item) {
                if ($key !== $keys[$i++] || !self::isSame($item, $b[$key])) {
                    return false;
                }
            }

            return true;
        }

        if (!is_object($a) || !is_object($b) || $a::class !== $b::class) {
            return false;
        }

        if ($a instanceof DataFlowNode) {
            return $b instanceof DataFlowNode && $a->id === $b->id;
        }

        if ($a instanceof Clause) {
            return $b instanceof Clause
                && $a->hash === $b->hash
                && $a->wedge === $b->wedge
                && $a->reconcilable === $b->reconcilable
                && $a->generated === $b->generated
                && $a->creating_conditional_id === $b->creating_conditional_id
                && $a->creating_object_id === $b->creating_object_id
                && $a->redefined_vars === $b->redefined_vars;
        }

        if (!$a instanceof TypeNode) {
            return false;
        }

        if ($a instanceof Union && $b instanceof Union && $a->getId() !== $b->getId()) {
            return false;
        }

        $b_properties = (array) $b;

        /** @var mixed $value */
        foreach ((array) $a as $name => $value) {
            if ($value !== $b_properties[$name]
                && !isset(self::MEMO_PROPERTIES[$name])
                && !self::isSame($value, $b_properties[$name])
            ) {
                return false;
            }
        }

        return true;
    }

    private function replay(StatementRecord $record, Context $context): void
    {
        $statements_analyzer = $this->statements_analyzer;
        $analyzer = $statements_analyzer->codebase->analyzer;
        $file_path = $statements_analyzer->getFilePath();
        $loop_scope = $context->loop_scope;

        if ($loop_scope === null) {
            return;
        }

        if ($record->uses_type_variables) {
            ++$statements_analyzer->type_variable_tracker->call_variable_count;
        }

        if ($record->asserts_property) {
            ++$statements_analyzer->node_data->property_assertion_count;
        }

        $old_stamps = $record->before['parent_remove_vars'];
        $stamps = $context->parent_remove_vars;
        $this->attach($record);

        foreach ($record->removed_issues as $removed_issue) {
            IssueBuffer::remove(...$removed_issue);
        }

        IssueBuffer::recordAgain($record->issues);

        $stamp = Context::getLatestRemovalStamp();
        $final_actions = $loop_scope->final_actions;

        if ($record->exits !== []) {
            // the issues of the exits are among those of the statement
            IssueBuffer::startRecording();

            foreach ($record->exits as $exit) {
                $exit_context = clone $context;
                self::applyChanges($exit_context, $exit->changes, $record->stamps[0], $stamp, $old_stamps, $stamps);

                if ($exit->jump === null) {
                    ReturnAnalyzer::recordReturn($statements_analyzer, $exit_context);

                    continue;
                }

                if ($this->depth > 0) {
                    $this->exits[] = new StatementExit($exit->jump, $this->getExitState($exit_context));
                }

                if ($exit->jump instanceof Stmt\Break_) {
                    BreakAnalyzer::analyze($statements_analyzer, $exit->jump, $exit_context);
                } else {
                    ContinueAnalyzer::analyze($statements_analyzer, $exit->jump, $exit_context);
                }
            }

            IssueBuffer::clearRecordingLevel();
            IssueBuffer::stopRecording();
        }

        // what the exits had for other variables was added by replaying them
        $vars_possibly_in_scope = $loop_scope->vars_possibly_in_scope;
        self::mergeLoopActions($record, $context, $final_actions, $vars_possibly_in_scope);

        foreach ($record->loop_vars_possibly_in_scope as $var_id => $_) {
            if (!isset($vars_possibly_in_scope[$var_id])
                && !$this->isRelevant($record, $var_id)
                && !isset($record->changed_keys['vars_possibly_in_scope'][$var_id])
            ) {
                unset($loop_scope->vars_possibly_in_scope[$var_id]);
            }
        }

        foreach ($record->pass_assigned_types as $var_id => $type) {
            if ($type === null) {
                unset($loop_scope->pass_assigned_types[$var_id]);
            } else {
                $loop_scope->pass_assigned_types[$var_id] = $type;
            }
        }

        if ($record->leaves_case && $context->case_scope !== null) {
            $context->case_scope->has_nested_statement_leaving_it = true;
        }

        if ($record->mixed_counts !== [0, 0]) {
            [$mixed_count, $nonmixed_count] = $analyzer->getMixedCountsForFile($file_path);
            $mixed_count += $record->mixed_counts[0];
            $analyzer->setMixedCountsForFile(
                $file_path,
                [$mixed_count < 0 ? 0 : $mixed_count, $nonmixed_count + $record->mixed_counts[1]],
            );
        }

        if ($record->outer_mixed_assignments !== []) {
            $statements_analyzer->addOuterMixedAssignments($record->outer_mixed_assignments);
        }

        self::applyChanges($context, $record->changes, $record->stamps[0], $stamp, $old_stamps, $stamps);
        Context::advanceRemovalStamp($stamp + $record->stamps[1] - $record->stamps[0]);
    }

    /**
     * @param array{array<string, mixed>, array<string, array{array<string, mixed>, list<string>}>} $changes
     * @param int $old_stamp the stamp the recorded analysis started with
     * @param int $stamp the one it would start with now
     * @param array<string, int> $old_stamps what $parent_remove_vars held before the recorded analysis
     * @param array<string, int> $stamps what it holds now
     */
    private static function applyChanges(
        Context $context,
        array $changes,
        int $old_stamp,
        int $stamp,
        array $old_stamps,
        array $stamps,
    ): void {
        /** @var mixed $value */
        foreach ($changes[0] as $name => $value) {
            $context->{$name} = $value;
        }

        foreach ($changes[1] as $name => [$set, $unset]) {
            foreach ($unset as $key) {
                unset($context->{$name}[$key]);
            }

            if ($name === 'parent_remove_vars') {
                /** @var int $value */
                foreach ($set as $key => $value) {
                    $context->parent_remove_vars[$key] = $value > $old_stamp ? $value - $old_stamp + $stamp : $value;
                }
            } elseif ($name === 'arrays_before_item_writes') {
                /** @var array{Union, string, string, array<string, int>, bool} $value */
                foreach ($set as $key => $value) {
                    $write_stamps = $stamps;

                    foreach ($value[3] as $var_id => $changed_at) {
                        if ($changed_at > $old_stamp) {
                            $write_stamps[$var_id] = $changed_at - $old_stamp + $stamp;
                        } elseif ($changed_at !== ($old_stamps[$var_id] ?? null)) {
                            $write_stamps[$var_id] = $changed_at;
                        }
                    }

                    $value[3] = $write_stamps;
                    $context->arrays_before_item_writes[$key] = $value;
                }
            } else {
                /** @var mixed $value */
                foreach ($set as $key => $value) {
                    $context->{$name}[$key] = $value;
                }
            }
        }
    }
}
