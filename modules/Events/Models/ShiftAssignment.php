<?php

namespace Modules\Events\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Events\Enums\AssignmentSource;

/**
 * A helper in a shift. Within the capacity of the shift the first ones (by id) fill the needed
 * places, the later ones the reinforcement ("Verstärkung").
 *
 * @property int $id
 * @property int $shift_id
 * @property int $shift_helper_id
 * @property AssignmentSource $source
 * @property int|null $assigned_by
 */
class ShiftAssignment extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = ['shift_id', 'shift_helper_id', 'source', 'assigned_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['source' => AssignmentSource::class];
    }

    /**
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * @return BelongsTo<ShiftHelper, $this>
     */
    public function helper(): BelongsTo
    {
        return $this->belongsTo(ShiftHelper::class, 'shift_helper_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
