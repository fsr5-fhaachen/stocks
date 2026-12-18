<?php

namespace Modules\Events\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Events\Enums\ShiftPreferenceLevel;

/**
 * Wish of a helper for a shift: "Will gar nicht" or "Will ich haben" ("Normal" is not stored).
 *
 * @property int $id
 * @property int $shift_helper_id
 * @property int $shift_id
 * @property ShiftPreferenceLevel $level
 */
class ShiftPreference extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = ['shift_id', 'level'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['level' => ShiftPreferenceLevel::class];
    }

    /**
     * @return BelongsTo<ShiftHelper, $this>
     */
    public function helper(): BelongsTo
    {
        return $this->belongsTo(ShiftHelper::class, 'shift_helper_id');
    }

    /**
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }
}
