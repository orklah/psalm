<?php

declare(strict_types=1);

namespace Psalm\Internal\Analyzer\StatementMemo;

use Psalm\Issue\CodeIssue;
use Psalm\Type\Union;

/**
 * The last analysis of a statement: what the context held before and after it, and what it did besides
 *
 * @internal
 */
final class StatementRecord
{
    /** Whether replaying it does all that the analysis did */
    public bool $is_replayable = false;
    public string $why = '';
    public float $time = 0.0;

    /**
     * What the node data held for the expressions of the statement, once taken out of it: see StatementMemo::detach()
     *
     * @var array<int, array<int, mixed>>|null
     */
    public ?array $node_data = null;

    /**
     * Whether the node data held nothing for the expressions of the statement when it was analysed: an issue about a
     * condition is not raised again when its assertions are still there
     */
    public bool $started_without_node_data = false;

    /** Whether the statement was analysed again in the same pass, which replaced its node data */
    public bool $is_node_data_lost = false;

    /** @var list<StatementRecord> the last analyses of the statements in its blocks when it ended */
    public array $nested = [];

    /** @var array<string, mixed> the properties of the context */
    public array $before = [];

    /** @var array<string, mixed> */
    public array $after = [];

    /**
     * The contexts at the returns, breaks and continues out of the statement
     *
     * @var list<StatementExit>
     */
    public array $exits = [];

    /** @var list<CodeIssue> */
    public array $issues = [];

    /** @var list<array{string, string, int, bool}> the arguments of IssueBuffer::remove() */
    public array $removed_issues = [];

    /** @var array{int, int} */
    public array $mixed_counts = [0, 0];

    /** @var array<int, array{string, bool}> see StatementsAnalyzer::$outer_mixed_assignments */
    public array $outer_mixed_assignments = [];

    /** @var array{int, int} the counter of Context::$parent_remove_vars before and after */
    public array $stamps = [0, 0];

    public int $type_variable_version = 0;

    /** Whether it uses the variables of the type variable tracker, whatever the types it starts with */
    public bool $uses_type_variables = false;

    /** Whether a call in it asserts something of a property */
    public bool $asserts_property = false;

    /** @var array<string, bool> see StatementsAnalyzer::$vars_captured_by_reference */
    public array $captured_by_reference = [];

    public int $vars_with_type_read = 0;

    public int $assignment_count = 0;

    /** @var array<string, true> */
    public array $assigned_root_var_ids = [];

    /** @var array<string, true> */
    public array $written_root_var_ids = [];

    /** @var array<string, true> the variables holding what the pass assigned (see LoopScope::$pass_assigned_types) */
    public array $holds_pass_assigned = [];

    /** @var array<string, Union|null> */
    public array $pass_assigned_types = [];

    /** @var array<string> */
    public array $final_actions_before = [];

    /** @var array<string> the ones of the statement, or all of them after a try */
    public array $final_actions = [];

    /** @var array<string, bool> */
    public array $loop_vars_possibly_in_scope = [];

    public bool $leaves_case = false;

    // what follows is computed from the rest once the statement is about to be analysed again

    public bool $is_prepared = false;

    /** @var array<string, string> see Context::getSharedSlots() */
    public array $shared_slots = [];

    /** Whether it may depend on any variable */
    public bool $needs_all_vars = false;

    /** @var array<string, true> the variables it depends on */
    public array $var_ids = [];

    /** Whether it may read what the context holds for any property */
    public bool $needs_all_properties = false;

    /** @var array<string, true> the ids it wrote to, items and properties too */
    public array $written_var_ids = [];

    /** Whether a call in it may have changed any property */
    public bool $forgets_properties = false;

    /** @var array<string, array<string, true>> the other keys it changed, by property */
    public array $changed_keys = [];

    /** @var array{array<string, mixed>, array<string, array{array<string, mixed>, list<string>}>} */
    public array $changes = [[], []];

    public function __construct(public readonly StatementFootprint $footprint)
    {
    }
}
