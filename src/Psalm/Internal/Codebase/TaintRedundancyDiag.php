<?php

declare(strict_types=1);

namespace Psalm\Internal\Codebase;

use Psalm\Internal\DataFlow\DataFlowNode;

use function array_fill;
use function array_key_first;
use function array_pop;
use function array_slice;
use function arsort;
use function count;
use function file_put_contents;
use function getenv;
use function hrtime;
use function is_string;
use function json_encode;
use function memory_get_usage;
use function sort;
use function str_starts_with;
use function substr;

use const JSON_PRETTY_PRINT;
use const PHP_INT_MAX;

/**
 * Temporary diagnostic (never to be merged): how much of the taint walk is redundant.
 *
 * PSALM_TAINT_DIAG=<file> with PSALM_TAINT_DIAG_MODE:
 * - time: only the times of the steps
 * - count: counts the dominated states, redundant edges and cycles, changes nothing to the walk
 * - prune-top, prune-any, prune-loose: what-if, the dominated states are neither made nor walked
 *
 * State a dominates state b of the same node and context if a has the taints of b, and the open assignments of a are
 * those of b with some of the outer ones forgotten (per expression type), as is the element slot.
 *
 * - mask: what-if, a flow only carries the taints that can be reported past a node (see dgUseful())
 * - mask-check: the same masks, only counted and checked against the traces of the flows reported
 * - mask-unsafe: the masks without what the conditions on user input read
 *
 * @internal
 */
trait TaintRedundancyDiag
{
    private int $dg_mode = 0;
    private string $dg_file = '';
    /** @var array<string, mixed> */
    private array $dg_out = [];
    private int $dg_clock = 0;
    /** @var array<string, true> */
    private array $dg_overwrite_reachable = [];
    /** @var array<string, true> */
    private array $dg_conversion_reachable = [];
    /** @var array<int, list<int>> */
    private array $dg_candidates = [];
    /** @var array<int, list<int>> */
    private array $dg_top_candidates = [];
    private int $dg_outcome = 0;
    private int $dg_mask = 0;
    private int $dg_context_kind = 0;
    /** @var list<int> */
    private array $dg_reaches = [];
    /** @var list<int> */
    private array $dg_state_edges = [];
    /** @var list<int> */
    private array $dg_state_walks = [];
    /** @var list<int> how the state was dominated at its walks (or-ed) */
    private array $dg_state_masks = [];
    /** @var array<string, int> */
    private array $dg_node_walks = [];
    /** @var array<string, array<string, int>> */
    private array $dg_counts = [];
    /** @var list<int>|null */
    private ?array $dg_trace = null;
    /** @var array<int, int> */
    private array $dg_dominators = [];
    /** @var list<int> */
    private array $dg_final_masks = [];
    /** @var list<array{string, string, string, int, list<int>}> */
    private array $dg_flows = [];
    private int $dg_pruned_reach = 0;
    private int $dg_pruned_walk = 0;
    private int $dg_walks = 0;

    private const DG_TOP_STRICT = 1;
    private const DG_ANY_STRICT = 2;
    private const DG_TOP_LOOSE = 4;
    private const DG_ANY_LOOSE = 8;
    private const DG_CROSS = 16;
    private const DG_MASKS = [
        'top_strict' => self::DG_TOP_STRICT,
        'any_strict' => self::DG_ANY_STRICT,
        'top_loose' => self::DG_TOP_LOOSE,
        'any_loose' => self::DG_ANY_LOOSE,
        'outside_whole_covers_convergence' => self::DG_CROSS,
        'any_strict_or_cross' => self::DG_ANY_STRICT | self::DG_CROSS,
    ];

    private const DG_F_TOP = 1 << 32;
    private const DG_F_OVERWRITE = 2 << 32;
    private const DG_F_CONVERSION = 4 << 32;
    private const DG_F_SLOT = 8 << 32;

    private const DG_KINDS = ['outside', 'convergence', 'convergence filter', 'call', 'call filter'];

    private function dgStart(): void
    {
        $this->dg_file = (string) getenv('PSALM_TAINT_DIAG');
        if ($this->dg_file === '') {
            return;
        }
        $this->dg_mode = match ((string) getenv('PSALM_TAINT_DIAG_MODE')) {
            'count' => 2,
            'prune-top' => 3,
            'prune-any' => 4,
            'prune-loose' => 5,
            'mask' => 6,
            'mask-check' => 7,
            'mask-unsafe' => 8,
            default => 1,
        };
        $this->dg_clock = hrtime(true);
    }

    private function dgMark(string $name): void
    {
        if ($this->dg_mode === 0) {
            return;
        }
        $now = hrtime(true);
        $this->dg_out['seconds'][$name] = ($now - $this->dg_clock) / 1e9;
        $this->dg_out['memory_mb'][$name] = memory_get_usage() >> 20;
        $this->dg_clock = hrtime(true);
    }

    private function dgWrite(): void
    {
        if ($this->dg_mode === 0) {
            return;
        }
        $this->dg_out['walks'] = $this->dg_walks;
        $this->dg_out['edges followed'] = $this->dg_edges;
        $this->dg_out['counts'] = $this->dg_counts;
        $this->dg_out['pruned_at_reach'] = $this->dg_pruned_reach;
        $this->dg_out['pruned_at_walk'] = $this->dg_pruned_walk;
        file_put_contents($this->dg_file, (string) json_encode($this->dg_out, JSON_PRETTY_PRINT) . "\n");
    }

    /** The nodes from which an overwrite edge, and an array conversion, can be reached: before the edges are dropped */
    private function dgPrepare(): void
    {
        $reverse = [];
        $overwrites = [];
        $conversions = [];

        foreach ($this->forward_edges as $from => $destinations) {
            foreach ($destinations as $to => $path) {
                $reverse[$to][] = $from;
                $type = $this->getPathTypeId($path->type);
                if (isset($this->overwrite_path_types[$type])) {
                    $overwrites[$from] = true;
                }
                if (isset($this->array_conversion_path_types[$type])) {
                    $conversions[$from] = true;
                }
            }
        }

        foreach ([&$overwrites, &$conversions] as &$seen) {
            $queue = [];
            foreach ($seen as $id => $_) {
                $queue[] = $id;
            }
            while ($queue) {
                $id = array_pop($queue);
                foreach ([$reverse[$id] ?? [], (array) ($this->specialization_links[$id] ?? [])] as $ids) {
                    foreach ($ids as $from) {
                        if (!isset($seen[$from])) {
                            $seen[$from] = true;
                            $queue[] = $from;
                        }
                    }
                }
            }
        }
        unset($seen);

        $this->dg_overwrite_reachable = $overwrites;
        $this->dg_conversion_reachable = $conversions;
    }

    /**
     * The open assignments forgetting some of those of $open_assignments, with flags for what can make them take less:
     * the most general one first
     *
     * @return list<int>
     */
    private function dgCandidates(int $open_assignments): array
    {
        if (isset($this->dg_candidates[$open_assignments])) {
            return $this->dg_candidates[$open_assignments];
        }

        [$made, $closed] = $this->open_assignments[$open_assignments];
        $slot = $this->open_assignment_slots[$open_assignments];
        $options = [];

        foreach ([self::ARRAY_FAMILY, self::PROPERTY_FAMILY] as $family) {
            $count = count($made[$family]);
            $options[$family] = [];
            for ($length = 0; $length <= $count; $length++) {
                $options[$family][] = [
                    $length === 0 ? [] : array_slice($made[$family], -$length),
                    $closed[$family] === self::NO_CALL ? self::NO_CALL : self::FORGOTTEN,
                ];
            }
            if ($closed[$family] !== self::NO_CALL && $closed[$family] !== self::FORGOTTEN) {
                $options[$family][] = [$made[$family], $closed[$family]];
            }
        }

        $slots = $slot >= 0 || $slot === self::INHERITED_SLOT
            ? [self::NO_SLOT, self::BLOCKED_SLOT, $slot]
            : ($slot === self::BLOCKED_SLOT ? [self::NO_SLOT, $slot] : [$slot]);
        $candidates = [];

        foreach ($options[self::ARRAY_FAMILY] as [$array_made, $array_closed]) {
            $forgotten = array_slice($made[self::ARRAY_FAMILY], 0, count($made[self::ARRAY_FAMILY]) - count($array_made));
            $unsafe = false;
            foreach ($forgotten as $assignment) {
                if ($assignment < 0) {
                    $unsafe = true;
                } elseif (!isset($this->overwrite_path_types[$assignment])) {
                    $class = $this->getClass($assignment, self::ARRAY_FAMILY);
                    $unsafe = $unsafe || !($class === self::KEY_CLASS
                        || (str_starts_with($class, ':') && DataFlowGraph::isKnownExactly(substr($class, 1))));
                }
            }

            foreach ($options[self::PROPERTY_FAMILY] as [$property_made, $property_closed]) {
                $property_differs = count($property_made) !== count($made[self::PROPERTY_FAMILY]);

                foreach ($slots as $candidate_slot) {
                    $candidate = $this->internOpenAssignments(
                        [$array_made, $property_made],
                        [$array_closed, $property_closed],
                        $candidate_slot,
                    );
                    if ($candidate === $open_assignments) {
                        continue;
                    }
                    if ($array_made === [] && $property_made === []
                        && ($array_closed === self::NO_CALL || $array_closed === self::FORGOTTEN)
                        && ($property_closed === self::NO_CALL || $property_closed === self::FORGOTTEN)
                        && ($candidate_slot === self::NO_SLOT || $candidate_slot === self::BLOCKED_SLOT)
                    ) {
                        $candidate |= self::DG_F_TOP;
                    }
                    if ($array_closed === self::NO_CALL && ($unsafe || $property_differs)) {
                        $candidate |= self::DG_F_OVERWRITE;
                    }
                    if ($property_differs) {
                        $candidate |= self::DG_F_CONVERSION;
                    }
                    if ($candidate_slot >= 0 && $forgotten !== []) {
                        $candidate |= self::DG_F_SLOT;
                    }
                    $candidates[] = $candidate;
                }
            }
        }

        $this->dg_candidates[$open_assignments] = $candidates;
        $top = [];
        foreach ($candidates as $candidate) {
            if (($candidate & self::DG_F_TOP) !== 0) {
                $top[] = $candidate;
            }
        }
        $this->dg_top_candidates[$open_assignments] = $top;

        return $candidates;
    }

    /** Prune modes: whether a state of the node covers flows with these open assignments and taints */
    private function dgIsCovered(string $node_id, int $context, int $open_assignments, int $kept, int $added): bool
    {
        $states = $this->state_ids[$node_id] ?? null;
        if ($states === null) {
            return false;
        }
        $candidates = $this->dg_candidates[$open_assignments] ?? $this->dgCandidates($open_assignments);
        if ($this->dg_mode === 3) {
            $candidates = $this->dg_top_candidates[$open_assignments];
        }
        $prefix = ($context + 1) << 32;

        foreach ($candidates as $candidate) {
            $state = $states[$prefix | ($candidate & 0xFFFFFFFF)] ?? null;
            if ($state !== null
                && ($kept & ~$this->state_kept[$state]) === 0
                && ($added & ~$this->state_added[$state]) === 0
                && !isset($this->copy_positions[$state])
                && ($this->dg_mode === 5 || $this->dgIsStrict($candidate, $node_id))
            ) {
                return true;
            }
        }

        return false;
    }

    private function dgIsStrict(int $candidate, string $node_id): bool
    {
        return $candidate < self::DG_F_OVERWRITE
            || (($candidate & self::DG_F_SLOT) === 0
                && (($candidate & self::DG_F_OVERWRITE) === 0 || !isset($this->dg_overwrite_reachable[$node_id]))
                && (($candidate & self::DG_F_CONVERSION) === 0 || !isset($this->dg_conversion_reachable[$node_id])));
    }

    /** @return array{int, int} how state $state is dominated now, and by which state (strictly if any), or -1 */
    private function dgDominated(int $state): array
    {
        if (isset($this->copy_positions[$state])) {
            return [0, -1];
        }
        $id = $this->state_nodes[$state];
        $key = $this->state_keys[$state];
        $states = $this->state_ids[$id];
        $kept = $this->state_kept[$state];
        $added = $this->state_added[$state];
        $prefix = ($key >> 32) << 32;
        $mask = 0;
        $strict_by = -1;
        $loose_by = -1;

        if (count($states) === 1) {
            return [0, -1];
        }

        foreach ($this->dgCandidates($key & 0xFFFFFFFF) as $candidate) {
            $other = $states[$prefix | ($candidate & 0xFFFFFFFF)] ?? null;
            if ($other === null
                || ($kept & ~$this->state_kept[$other]) !== 0
                || ($added & ~$this->state_added[$other]) !== 0
                || isset($this->copy_positions[$other])
            ) {
                continue;
            }
            $top = ($candidate & self::DG_F_TOP) !== 0;
            $mask |= self::DG_ANY_LOOSE | ($top ? self::DG_TOP_LOOSE : 0);
            $loose_by = $loose_by === -1 ? $other : $loose_by;
            if ($this->dgIsStrict($candidate, $id)) {
                $mask |= self::DG_ANY_STRICT | ($top ? self::DG_TOP_STRICT : 0);
                $strict_by = $strict_by === -1 ? $other : $strict_by;
            }
        }

        // the whole value, outside of any context
        $outside = $states[self::NO_OPEN_ASSIGNMENTS] ?? null;
        $cross_by = -1;
        if ($prefix !== 0
            && $outside !== null
            && $this->entry_kinds[($key >> 32) - 1] === self::ENTRY_CONVERGENCE
            && ($this->getUnionTaints($state) & ~$this->state_added[$outside]) === 0
        ) {
            $mask |= self::DG_CROSS;
            $cross_by = $outside;
        }

        return [$mask, $strict_by !== -1 ? $strict_by : ($cross_by !== -1 ? $cross_by : $loose_by)];
    }

    private function dgContextKind(int $state): int
    {
        $context = ($this->state_keys[$state] >> 32) - 1;

        return $context === -1 ? 0 : ($this->entry_kinds[$context] === self::ENTRY_CALL ? 3 : 1)
            + ($this->entry_bases[$context] === $context ? 0 : 1);
    }

    private function dgAdd(string $group, string $name, int $by = 1): void
    {
        $this->dg_counts[$group][$name] = ($this->dg_counts[$group][$name] ?? 0) + $by;
    }

    private function dgAddMasked(string $group, int $mask, int $by = 1): void
    {
        $this->dgAdd($group, 'total', $by);
        foreach (self::DG_MASKS as $name => $bits) {
            if (($mask & $bits) !== 0) {
                $this->dgAdd($group, $name, $by);
            }
        }
    }

    /** Called when a state is walked; returns whether not to walk it (prune modes only) */
    private function dgWalk(int $state): bool
    {
        $this->dg_walks++;

        if ($this->dg_mode === 1 || $this->dg_mode > 5) {
            return false;
        }

        if ($this->dg_mode > 2) {
            $key = $this->state_keys[$state];
            if (!isset($this->copy_positions[$state])
                && $this->dgIsCovered(
                    $this->state_nodes[$state],
                    ($key >> 32) - 1,
                    $key & 0xFFFFFFFF,
                    $this->state_kept[$state],
                    $this->state_added[$state],
                )
            ) {
                $this->dg_pruned_walk++;

                return true;
            }

            return false;
        }

        [$this->dg_mask] = $this->dgDominated($state);
        $this->dg_context_kind = $this->dgContextKind($state);
        $this->dg_state_walks[$state] = ($this->dg_state_walks[$state] ?? 0) + 1;
        $this->dg_state_masks[$state] = ($this->dg_state_masks[$state] ?? 0) | $this->dg_mask;
        $kind = self::DG_KINDS[$this->dg_context_kind];
        $this->dgAddMasked('walks', $this->dg_mask);
        $this->dgAddMasked("walks: $kind", $this->dg_mask);

        return false;
    }

    private function dgWalkEdges(int $state, string $from_id): void
    {
        $edges = is_string($this->walk_edges[$from_id]) ? 1 : count($this->walk_edges[$from_id]);
        $this->dg_node_walks[$from_id] = ($this->dg_node_walks[$from_id] ?? 0) + 1;
        $this->dg_state_edges[$state] = ($this->dg_state_edges[$state] ?? 0) + $edges;
        $this->dgAddMasked('walks following edges', $this->dg_mask);
        $this->dgAddMasked('edges followed', $this->dg_mask, $edges);
        $this->dgAddMasked('edges followed: ' . self::DG_KINDS[$this->dg_context_kind], $this->dg_mask, $edges);
    }

    /** @param 1|2|3 $outcome */
    private function dgReached(int $predecessor, int $state, int $outcome): void
    {
        $this->dg_outcome = $outcome;
        if ($predecessor !== -1) {
            $this->dg_reaches[] = ($predecessor << 32) | $state;
        }
        $this->dgAdd('reach() calls', match ($outcome) {
            1 => 'new state',
            2 => 'more taints',
            3 => 'nothing new',
        });
    }

    private function dgTookEdge(): void
    {
        $this->dgAdd('edges by outcome', match ($this->dg_outcome) {
            0 => 'ignored fetch, or no taint left',
            1 => 'new state',
            2 => 'more taints',
            default => 'nothing new',
        });
    }

    /** Once the walk is done, before its structures go */
    private function dgFixedPoint(): void
    {
        if ($this->dg_mode === 0) {
            return;
        }
        $total = count($this->state_nodes);
        $this->dg_out['states'] = $total;
        $this->dg_out['nodes with states'] = count($this->state_ids);
        $this->dg_out['entries'] = count($this->entry_nodes);
        $this->dg_out['flows recorded'] = count($this->flows);
        if ($this->dg_mode !== 2) {
            return;
        }

        for ($state = 0; $state < $total; $state++) {
            [$mask, $by] = $this->dgDominated($state);
            $this->dg_final_masks[] = $mask;
            if ($by !== -1) {
                $this->dg_dominators[$state] = $by;
            }
            $kind = self::DG_KINDS[$this->dgContextKind($state)];
            $this->dgAddMasked('states at the fixed point', $mask);
            $this->dgAddMasked("states at the fixed point: $kind", $mask);
            $this->dgAddMasked('edges at the fixed point', $mask, $this->dg_state_edges[$state] ?? 0);
        }

        $this->dgDescendants();
        $this->dgGraph();
    }

    /** What is left if the walk doesn't go on from the dominated states: the rest is only descended from them */
    private function dgDescendants(): void
    {
        $edges = $this->dg_reaches;
        $this->dg_reaches = [];
        foreach ($this->entry_roots as $entry => $root) {
            if ($root === null || $this->entry_caller_states[$entry] === '') {
                continue;
            }
            foreach ($this->getCallerStates($entry) as $caller) {
                $edges[] = ($caller << 32) | $root;
            }
        }
        sort($edges);
        $total = count($this->state_nodes);
        $starts = array_fill(0, $total + 1, 0);
        foreach ($edges as $edge) {
            $starts[($edge >> 32) + 1]++;
        }
        for ($i = 1; $i <= $total; $i++) {
            $starts[$i] += $starts[$i - 1];
        }

        foreach ([
            'nothing (control)' => 0,
            'top_strict' => self::DG_TOP_STRICT,
            'any_strict' => self::DG_ANY_STRICT,
            'any_loose' => self::DG_ANY_LOOSE,
            'any_strict_or_cross' => self::DG_ANY_STRICT | self::DG_CROSS,
        ] as $name => $bits) {
            $seen = [];
            $queue = [];
            foreach ($this->state_firsts as $state => $first) {
                if ($first >> 32 === 0) {
                    $seen[$state] = true;
                    $queue[] = $state;
                }
            }
            $expanded = 0;
            $expanded_edges = 0;
            while ($queue) {
                $state = array_pop($queue);
                if (($this->dg_final_masks[$state] & $bits) !== 0) {
                    continue;
                }
                $expanded++;
                $expanded_edges += $this->dg_state_edges[$state] ?? 0;
                for ($i = $starts[$state], $end = $starts[$state + 1]; $i < $end; $i++) {
                    $to = $edges[$i] & 0xFFFFFFFF;
                    if (!isset($seen[$to])) {
                        $seen[$to] = true;
                        $queue[] = $to;
                    }
                }
            }
            $this->dg_out['left without'][$name] = [
                'states reached' => count($seen),
                'states walked on from' => $expanded,
                'edges followed' => $expanded_edges,
            ];
        }
    }

    /** The exclusions of isPassThroughNode() but the one on the number of edges */
    private function dgIsMergeable(string $id): bool
    {
        $row = $this->nodes[$id] ?? null;

        return $row !== null
            && !isset($this->sinks[$id])
            && !isset($this->sources[$id])
            && !isset($this->shared_state[$id])
            && !isset($this->closures[$id])
            && !isset($this->specializations[$id])
            && $this->table->hasLocation($row)
            && $this->table->getSpecializationKey($id, $row) === null
            && $this->isWalkedFrom($row)
            && !DataFlowNode::isPropertyOrGlobal($id);
    }

    private function dgGraph(): void
    {
        $numbers = [];
        $ids = [];
        $mergeable = [];
        $number = function (string $id) use (&$numbers, &$ids, &$mergeable): int {
            if (!isset($numbers[$id])) {
                $numbers[$id] = count($ids);
                $ids[] = $id;
                $mergeable[] = $this->dgIsMergeable($id);
            }

            return $numbers[$id];
        };

        // neutral edges
        $next = [];
        $edges = 0;
        $neutral = 0;
        $followed = 0;
        $followed_neutral = 0;
        foreach ($this->walk_edges as $from => $destinations) {
            $walks = $this->dg_node_walks[$from] ?? 0;
            $from_number = $number($from);
            foreach (is_string($destinations)
                ? [$destinations => $this->single_edge_paths[$from]] : $destinations as $to => $path) {
                $edges++;
                $followed += $walks;
                $type = $this->getPathTypeId($path->type);
                if ($path->added_taints !== 0 || $path->removed_taints !== 0 || $path->restored_taints !== 0
                    || $this->path_type_effects[$type] !== [-1, null, -1, -1, null, false]
                    || isset($this->decoded_taints[$type])
                    || isset($this->array_conversion_path_types[$type])
                    || isset($this->overwrite_path_types[$type])
                ) {
                    continue;
                }
                $neutral++;
                $followed_neutral += $walks;
                $next[$from_number][$number($to)] = true;
            }
        }
        $node_states = [];
        foreach ($this->state_ids as $id => $states) {
            $node_states[$id] = count($states);
        }
        $this->dg_out['graph'] = [
            'nodes with edges' => count($this->walk_edges),
            'edges' => $edges,
            'neutral edges' => $neutral,
            'edges followed' => $followed,
            'neutral edges followed' => $followed_neutral,
        ];

        // cycles
        foreach (['mergeable nodes' => true, 'any node' => false] as $name => $only_mergeable) {
            $components = self::dgComponents($next, $only_mergeable ? $mergeable : array_fill(0, count($ids), true));
            $sizes = [];
            $result = ['components' => count($components), 'nodes' => 0, 'biggest' => 0, 'states' => 0,
                'states once merged' => 0, 'edges followed from them' => 0, 'edges followed inside them' => 0];
            $samples = [];
            foreach ($components as $index => $members) {
                $in = [];
                foreach ($members as $member) {
                    $in[$member] = true;
                }
                $keys = [];
                foreach ($members as $member) {
                    $id = $ids[$member];
                    $walks = $this->dg_node_walks[$id] ?? 0;
                    $result['states'] += $node_states[$id] ?? 0;
                    foreach ($this->state_ids[$id] ?? [] as $key => $_) {
                        $keys[$key] = true;
                    }
                    $result['edges followed from them'] += $walks
                        * (is_string($this->walk_edges[$id]) ? 1 : count($this->walk_edges[$id]));
                    foreach ($next[$member] ?? [] as $to => $_) {
                        if (isset($in[$to])) {
                            $result['edges followed inside them'] += $walks;
                        }
                    }
                }
                $result['nodes'] += count($members);
                $result['states once merged'] += count($keys);
                $sizes[count($members)] = ($sizes[count($members)] ?? 0) + 1;
                $result['biggest'] = count($members) > $result['biggest'] ? count($members) : $result['biggest'];
                $samples[$index] = count($members);
            }
            arsort($sizes);
            $result['sizes'] = array_slice($sizes, 0, 15, true);
            arsort($samples);
            foreach (array_slice($samples, 0, 5, true) as $index => $_) {
                $sample = [];
                foreach (array_slice($components[$index], 0, 8) as $member) {
                    $sample[] = $ids[$member];
                }
                $result['samples'][] = $sample;
            }
            $this->dg_out['cycles of neutral edges'][$name] = $result;
        }

        // redundant edges, one at a time, so that each is redundant with those left
        $live = $next;
        $checks = 0;
        $result = ['through one node' => 0, 'through one node, followed' => 0,
            'through two nodes' => 0, 'through two nodes, followed' => 0, 'sources given up on' => 0];
        foreach ($live as $from => $destinations) {
            if (count($destinations) < 2) {
                continue;
            }
            $walks = $this->dg_node_walks[$ids[$from]] ?? 0;
            $budget = 200000;
            foreach ($destinations as $to => $_) {
                $length = 0;
                foreach ($live[$from] as $middle => $_) {
                    if ($middle === $to || $middle === $from || !$mergeable[$middle]) {
                        continue;
                    }
                    $budget--;
                    if (isset($live[$middle][$to])) {
                        $length = 1;
                        break;
                    }
                }
                if ($length === 0) {
                    foreach ($live[$from] as $middle => $_) {
                        if ($middle === $to || $middle === $from || !$mergeable[$middle]) {
                            continue;
                        }
                        foreach ($live[$middle] ?? [] as $second => $_) {
                            if (--$budget < 0) {
                                break 2;
                            }
                            if ($second !== $to && $second !== $from && $mergeable[$second]
                                && isset($live[$second][$to])
                            ) {
                                $length = 2;
                                break 2;
                            }
                        }
                    }
                }
                if ($length !== 0) {
                    $name = $length === 1 ? 'through one node' : 'through two nodes';
                    $result[$name]++;
                    $result["$name, followed"] += $walks;
                    unset($live[$from][$to]);
                }
                if ($budget < 0) {
                    $result['sources given up on']++;
                    break;
                }
            }
            $checks += 200000 - $budget;
        }
        $result['checks'] = $checks;
        $this->dg_out['redundant neutral edges'] = $result;
    }

    /**
     * The strongly connected components of two nodes or more (Tarjan, without recursion)
     *
     * @param array<int, array<int, true>> $next
     * @param list<bool> $allowed
     * @return list<list<int>>
     */
    private static function dgComponents(array $next, array $allowed): array
    {
        $index = [];
        $low = [];
        $on_stack = [];
        $stack = [];
        $components = [];
        $count = 0;

        foreach ($next as $start => $_) {
            if (isset($index[$start]) || !$allowed[$start]) {
                continue;
            }
            $index[$start] = $low[$start] = $count++;
            $stack[] = $start;
            $on_stack[$start] = true;
            $frames = [[$start, $next[$start]]];

            while ($frames) {
                $depth = count($frames) - 1;
                $node = $frames[$depth][0];
                $to = array_key_first($frames[$depth][1]);

                if ($to !== null) {
                    unset($frames[$depth][1][$to]);
                    if (!$allowed[$to]) {
                        continue;
                    }
                    if (!isset($index[$to])) {
                        $index[$to] = $low[$to] = $count++;
                        $stack[] = $to;
                        $on_stack[$to] = true;
                        $frames[] = [$to, $next[$to] ?? []];
                    } elseif (isset($on_stack[$to]) && $index[$to] < $low[$node]) {
                        $low[$node] = $index[$to];
                    }

                    continue;
                }

                array_pop($frames);
                if ($frames) {
                    $parent = $frames[$depth - 1][0];
                    if ($low[$node] < $low[$parent]) {
                        $low[$parent] = $low[$node];
                    }
                }
                if ($low[$node] === $index[$node]) {
                    $members = [];
                    do {
                        $member = array_pop($stack);
                        unset($on_stack[$member]);
                        $members[] = $member;
                    } while ($member !== $node);
                    if (count($members) > 1) {
                        $components[] = $members;
                    }
                }
            }
        }

        return $components;
    }

    private function dgReported(string $sink_id, string $predecessor_id, string $origin, int $taint): void
    {
        $this->dg_flows[] = [$sink_id, $predecessor_id, $origin, $taint, $this->dg_trace ?? []];
        $this->dg_trace = null;
    }

    /** Once the flows are reported: those going through dominated states, and the origins of those states */
    private function dgOrigins(): void
    {
        if ($this->dg_mode !== 2) {
            return;
        }

        $known = [];
        foreach ($this->dg_flows as [$sink, $predecessor, $origin, $taint]) {
            $known["$sink\0$predecessor\0$taint"][$origin] = true;
        }

        foreach ($this->dg_flows as [$sink, $predecessor, $origin, $taint, $trace]) {
            $walked = 0;
            $final = 0;
            foreach ($trace as $state) {
                $walked |= $this->dg_state_masks[$state] ?? 0;
                $final |= $this->dg_final_masks[$state];
            }
            $this->dgAddMasked('reported flows through a state dominated when walked', $walked);
            $this->dgAddMasked('reported flows through a state dominated at the fixed point', $final);

            // the trace starts at the sink: past the first dominated state, the flow comes from its dominator
            foreach ($trace as $state) {
                if (($this->dg_final_masks[$state] & self::DG_ANY_STRICT) === 0) {
                    continue;
                }
                $group = 'reported flows through a strictly dominated state: origin of the dominator';
                $by = $this->dg_dominators[$state];
                if (($this->getUnionTaints($by) & $taint) === 0) {
                    $this->dgAdd($group, 'another taint is followed there');
                    break;
                }
                $other = $this->findOrigin($by, 0, $taint, PHP_INT_MAX);
                $this->dgAdd($group, $other === $origin
                    ? 'same'
                    : (isset($known["$sink\0$predecessor\0$taint"][$other])
                        ? 'other, whose flow is reported too'
                        : 'other, whose flow is not reported'));
                break;
            }
        }
        $this->dg_out['reported flows'] = count($this->dg_flows);
        $this->dg_out['reported flows, distinct sink, predecessor and taint'] = count($known);

        // one dominated state in 20
        $seen = 0;
        foreach ($this->dg_dominators as $state => $by) {
            if (($this->dg_final_masks[$state] & self::DG_ANY_STRICT) === 0 || $seen++ % 20 !== 0) {
                continue;
            }
            $taints = $this->getUnionTaints($state) & ~TaintShadows::INTERNAL;
            $same = 0;
            $other = 0;
            for ($taint = 1; $taints !== 0 && $taint > 0; $taint <<= 1) {
                if (($taints & $taint) === 0) {
                    continue;
                }
                $taints &= ~$taint;
                if ($this->findOrigin($state, 0, $taint, PHP_INT_MAX)
                    === $this->findOrigin($by, 0, $taint, PHP_INT_MAX)
                ) {
                    $same++;
                } else {
                    $other++;
                }
            }
            $this->dgAdd(
                'origin of the dominated states (1 in 20)',
                $same + $other === 0 ? 'no taint' : ($other === 0 ? 'same for each taint'
                    : ($same === 0 ? 'other for each taint' : 'other for some taints')),
            );
        }
        $this->dg_out['counts'] = $this->dg_counts;
    }

    /** @var array<string, int> node => the taints worth carrying there */
    private array $dg_useful = [];
    private int $dg_edges = 0;
    private int $dg_flagged = 0;

    /**
     * Backward pass: the taints a sink past each node can report, and those the walk reads on the way there:
     *
     * - a taint and its shadows go together: a convergence gives a taint back to the flows having its shadow (see
     *   revealHiddenTaints()), and walks are told apart by the shadows without taint (see getHiddenShadows());
     * - where an edge adding user input, or decoding, is reachable, all the kinds of user input, whatever the edges in
     *   between remove: walkEdges() reads if the flow has one, and getTaintsAddedTo() if the call entering the walk had
     *   one, which the flow of the walk can have lost since;
     * - ENCODED_INPUT with any kind of user input (see getTaintsAddedTo()).
     */
    private function dgUseful(): void
    {
        $input = $this->codebase->getInputTaints();
        $input |= TaintShadows::of($input) | \Psalm\Type\TaintKind::ENCODED_INPUT;
        $flag = 1 << 62; // an edge adding user input is reachable
        $safe = $this->dg_mode !== 8;
        $closures = [];
        $reverse = [];

        foreach ($this->forward_edges as $from => $destinations) {
            foreach ($destinations as $to => $_) {
                $reverse[$to][] = $from;
            }
        }

        $useful = [];
        $queue = [];
        $queued = [];
        $raise = static function (string $id, int $taints) use (&$useful, &$queue, &$queued, &$closures, $input, $flag): void {
            $old = $useful[$id] ?? 0;
            if (($taints & ~$old) === 0) {
                return;
            }
            $taints |= $old;
            if (!isset($closures[$taints])) {
                $closed = $taints;
                do {
                    $previous = $closed;
                    if (($closed & $flag) !== 0) {
                        $closed |= $input;
                    }
                    if (($closed & $input) !== 0) {
                        $closed |= \Psalm\Type\TaintKind::ENCODED_INPUT;
                    }
                    $closed |= TaintShadows::of($closed) | TaintShadows::restore($closed);
                } while ($closed !== $previous);
                $closures[$taints] = $closed;
            }
            $useful[$id] = $closures[$taints];
            if (!isset($queued[$id])) {
                $queued[$id] = true;
                $queue[] = $id;
            }
        };

        foreach ($this->sink_taints as $id => $taints) {
            $raise($id, $taints);
        }

        while ($queue) {
            $id = array_pop($queue);
            unset($queued[$id]);
            $taints = $useful[$id];

            foreach ($reverse[$id] ?? [] as $from) {
                $path = $this->forward_edges[$from][$id];
                $left = $taints & ~$path->removed_taints;
                $needed = ($left & ~$flag) | ($taints & $flag);

                if (($path->added_taints & $left & $input) !== 0
                    || isset($this->decoded_taints[$this->getPathTypeId($path->type)])
                ) {
                    $needed |= $safe ? $flag : $input;
                }

                for ($shadows = $path->restored_taints & TaintShadows::ALL; $shadows !== 0; $shadows &= $shadows - 1) {
                    $shadow = $shadows & -$shadows;
                    if ((TaintShadows::restore($shadow) & $left) !== 0) {
                        $needed |= $shadow;
                    }
                }

                if (($needed & ~($useful[$from] ?? 0)) !== 0) {
                    $raise($from, $needed);
                }
            }

            foreach ((array) ($this->specialization_links[$id] ?? []) as $linked_id) {
                if (($taints & ~($useful[$linked_id] ?? 0)) !== 0) {
                    $raise($linked_id, $taints);
                }
            }
        }

        foreach ($useful as $id => $taints) {
            if (($taints & $flag) !== 0) {
                $useful[$id] = $taints ^ $flag;
                $this->dg_flagged += isset($this->forward_edges[$id]) ? 1 : 0;
            }
        }

        $this->dg_useful = $useful;
    }

    private static function dgBits(int $taints): int
    {
        for ($count = 0; $taints !== 0; $taints &= $taints - 1) {
            $count++;
        }

        return $count;
    }

    private function dgUsefulStats(): void
    {
        $all = 0;
        foreach ($this->dg_useful as $taints) {
            $all |= $taints;
        }
        $reported = $all & ~TaintShadows::INTERNAL;
        $bits = [];
        $masks = [];
        $smaller = 0;
        $nodes = 0;
        foreach ($this->forward_edges as $id => $_) {
            $taints = $this->dg_useful[$id] ?? 0;
            $nodes++;
            $smaller += $taints !== $all ? 1 : 0;
            $count = self::dgBits($taints & $reported);
            $bits[$count] = ($bits[$count] ?? 0) + 1;
            $masks[$taints] = ($masks[$taints] ?? 0) + 1;
        }
        \ksort($bits);
        arsort($masks);
        $this->dg_out['useful'] = [
            'nodes with edges reaching a sink' => $nodes,
            'taints useful somewhere, shadows left out' => self::dgBits($reported),
            'nodes with a mask smaller than everything' => $smaller,
            'nodes reaching an edge adding user input or decoding' => $this->dg_flagged,
            'nodes by number of useful taints' => $bits,
            'distinct masks' => count($masks),
            'top masks' => array_slice($masks, 0, 15, true),
        ];
    }

    private function dgCountUseful(string $what, string $node_id, int $kept, int $added): void
    {
        $useful = $this->dg_useful[$node_id] ?? 0;
        $this->dgAdd('useful taints: ' . $what, 'total');
        if ((($kept | $added) & $useful) === 0 && !isset($this->taint_adding_reachable[$node_id])) {
            $this->dgAdd('useful taints: ' . $what, 'none useful');
        } elseif ((($kept | $added) & $useful) === 0) {
            $this->dgAdd('useful taints: ' . $what, 'none useful, but at a node reaching an edge adding taints');
        } elseif (($added & ~$useful) !== 0) {
            $this->dgAdd('useful taints: ' . $what, 'some useless');
        }
    }

    private function dgCheckUseful(string $id, int $context, int $open, int $kept, int $added, int $useful): void
    {
        if (!isset($this->dg_useful[$id]) && ($kept | $added) !== 0) {
            $this->dgAdd('useful taints: errors', 'node without a mask');
        }
    }

    /** The taint of a reported flow must be useful at each state of its trace, up to an edge that added it */
    private function dgCheckTrace(string $predecessor_id, int $taint): void
    {
        $this->dgAdd('useful taints: traces', 'reported flows');
        $origin = null;
        foreach ($this->dg_trace ?? [] as $i => $state) {
            $id = $this->state_nodes[$state];
            if ((($this->dg_useful[$id] ?? 0) & $taint) !== 0) {
                continue;
            }
            $origin ??= $i;
        }
        if ((($this->dg_useful[$predecessor_id] ?? 0) & $taint) === 0) {
            $this->dgAdd('useful taints: errors', 'reported taint not useful where the flow enters the sink');
        } elseif ($origin !== null) {
            $this->dgAdd('useful taints: traces', 'taint not useful somewhere before (added by an edge since, if right)');
        }
        $this->dg_trace = null;
    }
}
