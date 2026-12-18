<?php

namespace Modules\Events\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * A helper of a shift plan, without an account: signed up through the link of the plan (or added
 * by the organizers) and reaches the own page through a personal link (HelperLink). Not in the
 * audit log: owen-it would store address and browser of guests (documentation/EVENTS.md).
 *
 * @property int $id
 * @property int $shift_plan_id
 * @property string $name
 * @property string $name_key
 * @property string|null $email
 * @property string|null $department
 * @property int|null $max_shifts
 * @property string|null $note
 * @property int $access_version
 * @property Carbon|null $privacy_accepted_at
 * @property Carbon|null $availability_saved_at
 * @property Carbon|null $preferences_saved_at
 * @property Carbon|null $published_mail_at
 * @property bool $changed_after_assignment
 * @property int|null $added_by
 * @property Carbon $created_at
 */
class ShiftHelper extends Model
{
    use Notifiable;

    /**
     * @var list<string>
     */
    protected $fillable = ['name', 'email', 'department', 'max_shifts', 'note'];

    /**
     * Defaults of the table, also on a model not read back (the key of the link uses the version).
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['access_version' => 1, 'changed_after_assignment' => false];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'privacy_accepted_at' => 'datetime',
            'availability_saved_at' => 'datetime',
            'preferences_saved_at' => 'datetime',
            'published_mail_at' => 'datetime',
            'changed_after_assignment' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<ShiftPlan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(ShiftPlan::class, 'shift_plan_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function adder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    /**
     * @return HasMany<ShiftAvailability, $this>
     */
    public function availabilities(): HasMany
    {
        return $this->hasMany(ShiftAvailability::class)->orderBy('starts_minute');
    }

    /**
     * @return HasMany<ShiftPreference, $this>
     */
    public function preferences(): HasMany
    {
        return $this->hasMany(ShiftPreference::class);
    }

    /**
     * @return HasMany<ShiftAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(ShiftAssignment::class);
    }

    /**
     * Check if the free times cover a shift completely (same day, no gap). Needs the
     * availabilities loaded or loads them.
     */
    public function covers(Shift $shift): bool
    {
        $start = $shift->starts_minute;
        foreach ($this->availabilities->where('shift_plan_day_id', $shift->shift_plan_day_id)->sortBy('starts_minute') as $free) {
            if ($free->starts_minute <= $start && $free->ends_minute > $start) {
                $start = $free->ends_minute;
            }
            if ($start >= $shift->ends_minute) {
                return true;
            }
        }

        return false;
    }

    /**
     * First name and initial of the last name, "Lea S." (what co-workers see).
     */
    public function shortName(): string
    {
        $parts = preg_split('/\s+/u', trim($this->name)) ?: [];
        $first = array_shift($parts) ?? '';
        $last = array_pop($parts);

        return $last ? $first.' '.mb_substr($last, 0, 1).'.' : $first;
    }

    /**
     * Mail of the helper only goes to the own address (no account).
     */
    public function routeNotificationForMail(): ?string
    {
        return $this->email;
    }
}
