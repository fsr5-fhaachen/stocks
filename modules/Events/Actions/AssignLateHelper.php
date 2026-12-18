<?php

namespace Modules\Events\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Events\Enums\AssignmentSource;
use Modules\Events\Models\ShiftAssignment;
use Modules\Events\Models\ShiftHelper;
use Modules\Events\Models\ShiftPlan;
use Modules\Events\Support\HelperMails;
use Modules\Events\Support\ShiftAssigner;
use Modules\Events\Support\ShiftPlanState;

/**
 * A helper who finishes the form after publishing (answer F19) is drawn into free places by the
 * same rules: needed places first, then reinforcement. Gets the mail with the shifts if anything
 * fits; otherwise the organizers see the person under "Nachträglich, nicht eingeteilt".
 */
class AssignLateHelper
{
    public function __construct(private readonly ShiftAssigner $assigner, private readonly HelperMails $mails) {}

    public function handle(ShiftHelper $helper): int
    {
        $count = DB::transaction(function () use ($helper) {
            $plan = ShiftPlan::lockForUpdate()->findOrFail($helper->shift_plan_id);
            if (! $plan->isPublished() || ShiftAssignment::where('shift_helper_id', $helper->id)->exists()) {
                return 0;
            }
            $state = new ShiftPlanState($plan);
            $result = $this->assigner->assign($state->shiftRows(), $state->helperRows(), $state->pairs(), $plan->assignment_seed ?? 1, $plan->max_shifts_per_day, true, [$helper->id]);
            foreach ($result['assigned'] as [$shiftId, $helperId]) {
                ShiftAssignment::create(['shift_id' => $shiftId, 'shift_helper_id' => $helperId, 'source' => AssignmentSource::Auto]);
            }

            return count($result['assigned']);
        });

        if ($count > 0) {
            $this->mails->sendShifts($helper->fresh());
        }

        return $count;
    }
}
