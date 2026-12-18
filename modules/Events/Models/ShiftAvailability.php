<?php

namespace Modules\Events\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A free time of a helper on a day of the plan, in wall clock minutes like shifts. The times of a
 * day are merged when saved and never overlap.
 *
 * @property int $id
 * @property int $shift_helper_id
 * @property int $shift_plan_day_id
 * @property int $starts_minute
 * @property int $ends_minute
 */
class ShiftAvailability extends Model
{
    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = ['shift_plan_day_id', 'starts_minute', 'ends_minute'];

    /**
     * @return BelongsTo<ShiftHelper, $this>
     */
    public function helper(): BelongsTo
    {
        return $this->belongsTo(ShiftHelper::class, 'shift_helper_id');
    }
}
