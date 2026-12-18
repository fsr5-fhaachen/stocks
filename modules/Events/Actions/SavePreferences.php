<?php

namespace Modules\Events\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Events\Enums\ShiftPreferenceLevel;
use Modules\Events\Models\ShiftHelper;
use Modules\Events\Models\ShiftPlan;

/**
 * Save the wishes of a helper per shift ("Will gar nicht", "Normal", "Will ich haben"). Only shifts
 * of the own plan count; "Normal" removes the wish. Wishes for shifts outside the own times may
 * stay, the draw only looks at shifts the helper has time for.
 */
class SavePreferences
{
    /**
     * @param  array<int|string, int>  $levels  shift id => -1, 0 or 1
     */
    public function handle(ShiftHelper $helper, array $levels): void
    {
        DB::transaction(function () use ($helper, $levels) {
            $plan = ShiftPlan::lockForUpdate()->findOrFail($helper->shift_plan_id);
            $shiftIds = $plan->shifts()->pluck('id')->flip();

            foreach ($levels as $shiftId => $value) {
                if (! $shiftIds->has((int) $shiftId)) {
                    continue;
                }
                $level = ShiftPreferenceLevel::from((int) $value);
                if ($level === ShiftPreferenceLevel::Normal) {
                    $helper->preferences()->where('shift_id', $shiftId)->delete();
                } else {
                    $helper->preferences()->updateOrCreate(['shift_id' => (int) $shiftId], ['level' => $level]);
                }
            }
            $helper->forceFill(['preferences_saved_at' => now()])->save();
        });
    }
}
