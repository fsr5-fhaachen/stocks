<?php

namespace Modules\Events\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Events\Models\ShiftAssignment;
use Modules\Events\Models\ShiftPlan;

/**
 * Take a helper out of a shift. No mail goes out (answer F22); the organizers tell the person.
 */
class UnassignHelper
{
    public function handle(ShiftAssignment $assignment): void
    {
        DB::transaction(function () use ($assignment) {
            ShiftPlan::lockForUpdate()->findOrFail($assignment->shift->shift_plan_id);
            $assignment->delete();
        });
    }
}
