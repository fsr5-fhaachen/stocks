<?php

namespace Modules\Events\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Events\Enums\AssignmentSource;
use Modules\Events\Enums\ShiftPreferenceLevel;
use Modules\Events\Models\Shift;
use Modules\Events\Models\ShiftAssignment;
use Modules\Events\Models\ShiftHelper;
use Modules\Events\Models\ShiftPlan;
use Modules\Events\Support\HelperMails;
use Modules\Events\Support\ShiftPlanState;

/**
 * Put a helper into a shift by hand ("Einteilen"). An overlapping shift of the same person is
 * always refused. What the draw would not do (refused shift, no or only part of the time, above
 * the own limit or the limit per day, shift full) needs "confirm" after a question that names it.
 * After publishing the person gets the mail with the shifts if not yet sent (answer F19).
 */
class AssignHelper
{
    public function __construct(private readonly HelperMails $mails) {}

    public function handle(Shift $shift, ShiftHelper $helper, User $user, bool $confirm = false): ShiftAssignment
    {
        $assignment = DB::transaction(function () use ($shift, $helper, $user, $confirm) {
            $plan = ShiftPlan::lockForUpdate()->findOrFail($shift->shift_plan_id);
            if ($helper->shift_plan_id !== $plan->id) {
                abort(404);
            }
            $state = new ShiftPlanState($plan);
            $shift = $state->shifts[$shift->id];
            $helper = $state->helpers[$helper->id];
            if ($state->assignmentsIn($shift)->contains('shift_helper_id', $helper->id)) {
                throw ValidationException::withMessages(['message' => "{$helper->name} ist schon in dieser Schicht."]);
            }

            $mine = $state->assignmentsOf($helper)->map(fn (ShiftAssignment $assignment) => $state->shifts[$assignment->shift_id]);
            $clash = $mine->first(fn (Shift $other) => $state->overlaps($shift, $other));
            if ($clash) {
                throw ValidationException::withMessages(['message' => "{$helper->name} ist zu der Zeit schon eingeteilt ({$clash->name} {$clash->timeLabel()})."]);
            }

            if (! $confirm && ($warnings = $this->warnings($state, $shift, $helper, $mine->count(), $mine->where('shift_plan_day_id', $shift->shift_plan_day_id)->count())) !== []) {
                throw ValidationException::withMessages(['confirm' => implode(' ', $warnings).' Trotzdem einteilen?']);
            }

            return ShiftAssignment::create([
                'shift_id' => $shift->id,
                'shift_helper_id' => $helper->id,
                'source' => AssignmentSource::Manual,
                'assigned_by' => $user->id,
            ]);
        });

        if ($assignment->shift->plan->isPublished()) {
            $this->mails->sendShifts($assignment->helper);
        }

        return $assignment;
    }

    /**
     * @return list<string>
     */
    private function warnings(ShiftPlanState $state, Shift $shift, ShiftHelper $helper, int $count, int $sameDay): array
    {
        $first = explode(' ', trim($helper->name))[0];
        $warnings = [];
        $level = $helper->preferences->firstWhere('shift_id', $shift->id)?->level;
        if (! $helper->covers($shift)) {
            $warnings[] = $state->touches($helper, $shift)
                ? "{$first} hat nur für einen Teil von {$shift->timeLabel()} Zeit."
                : "{$first} hat für {$shift->timeLabel()} keine Zeit eingetragen.";
        } elseif ($level === ShiftPreferenceLevel::Avoid) {
            $warnings[] = "{$first} will diese Schicht gar nicht.";
        }
        if ($helper->max_shifts !== null && $count >= $helper->max_shifts) {
            $warnings[] = "{$first} will höchstens {$helper->max_shifts} ".($helper->max_shifts === 1 ? 'Schicht' : 'Schichten').'.';
        }
        if ($sameDay >= $state->plan->max_shifts_per_day) {
            $warnings[] = "{$first} hat an dem Tag schon {$sameDay} Schichten.";
        }
        if ($state->assignmentsIn($shift)->count() >= $shift->capacity + $shift->optional_capacity) {
            $warnings[] = 'Die Schicht ist schon voll.';
        }

        return $warnings;
    }
}
