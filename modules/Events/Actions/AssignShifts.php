<?php

namespace Modules\Events\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Events\Enums\AssignmentSource;
use Modules\Events\Models\ShiftAssignment;
use Modules\Events\Models\ShiftPlan;
use Modules\Events\Support\ShiftAssigner;
use Modules\Events\Support\ShiftPlanState;

/**
 * "Auslosen": draw the helpers into the shifts (ShiftAssigner). Assignments set by hand always stay;
 * drawn ones are replaced unless "replace_auto" is off. Not while the plan is published.
 */
class AssignShifts
{
    public function __construct(private readonly ShiftAssigner $assigner) {}

    /**
     * @param  array{replace_auto: bool, only_complete: bool, max_shifts_per_day: int, seed?: int|null}  $options
     * @return array{filled: int, total: int, seed: int, open: list<array{shift: int, places: int, counts: array<string, int>}>, optional_open: int}
     */
    public function handle(ShiftPlan $plan, array $options): array
    {
        return DB::transaction(function () use ($plan, $options) {
            $plan = ShiftPlan::lockForUpdate()->findOrFail($plan->id);
            if ($plan->isPublished()) {
                throw ValidationException::withMessages(['message' => 'Der Plan ist veröffentlicht. Zum neu Auslosen erst zurückziehen.']);
            }
            $state = new ShiftPlanState($plan);
            if ($state->helpers->isEmpty()) {
                throw ValidationException::withMessages(['message' => 'Es hat sich noch niemand angemeldet.']);
            }
            if ($state->shifts->isEmpty()) {
                throw ValidationException::withMessages(['message' => 'Der Plan hat noch keine Schichten.']);
            }

            if ($options['replace_auto']) {
                ShiftAssignment::whereIn('shift_id', $state->shifts->keys())->where('source', AssignmentSource::Auto)->delete();
                $state->assignments = $state->assignments->reject(fn (ShiftAssignment $assignment) => $assignment->source === AssignmentSource::Auto)->values();
            }

            $seed = $options['seed'] ?? random_int(1, 2 ** 31 - 1);
            $result = $this->assigner->assign($state->shiftRows(), $state->helperRows(), $state->pairs(), $seed, $options['max_shifts_per_day'], $options['only_complete']);

            $now = now();
            ShiftAssignment::insert(array_map(fn (array $pair) => [
                'shift_id' => $pair[0],
                'shift_helper_id' => $pair[1],
                'source' => AssignmentSource::Auto->value,
                'created_at' => $now,
                'updated_at' => $now,
            ], $result['assigned']));

            $plan->forceFill([
                'assignment_seed' => $seed,
                'assignment_options' => ['replace_auto' => $options['replace_auto'], 'only_complete' => $options['only_complete']],
                'assigned_at' => $now,
                'max_shifts_per_day' => $options['max_shifts_per_day'],
            ])->save();
            $plan->helpers()->update(['changed_after_assignment' => false]);

            $total = $state->shifts->sum('capacity');

            return [
                'filled' => $total - array_sum(array_column($result['open'], 'places')),
                'total' => $total,
                'seed' => $seed,
                'open' => $result['open'],
                'optional_open' => $result['optionalOpen'],
            ];
        });
    }
}
