<?php

namespace Modules\Events\Models;

use App\Support\Audit\AuditSubject;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * A shift of a plan: a name (the column in the calendar), time on its day, an optional place
 * (free text, not a location of the inventory) and how many people it needs, plus optional places
 * as reinforcement ("Verstärkung"). Floaters ("Springer") have no place and their own column.
 *
 * @property int $id
 * @property int $shift_plan_id
 * @property int $shift_plan_day_id
 * @property string $name
 * @property string|null $description
 * @property string|null $place
 * @property int $starts_minute
 * @property int $ends_minute
 * @property int $capacity
 * @property int $optional_capacity
 * @property bool $is_floater
 * @property int $sequence
 */
class Shift extends Model implements Auditable, AuditSubject
{
    use \OwenIt\Auditing\Auditable;

    /**
     * @var list<string>
     */
    protected $fillable = ['shift_plan_day_id', 'name', 'description', 'place', 'starts_minute', 'ends_minute', 'capacity', 'optional_capacity', 'is_floater'];

    /**
     * @var list<string>
     */
    protected $auditExclude = ['sequence', 'times_changed_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_floater' => 'boolean', 'times_changed_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<ShiftPlan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(ShiftPlan::class, 'shift_plan_id');
    }

    /**
     * @return BelongsTo<ShiftPlanDay, $this>
     */
    public function day(): BelongsTo
    {
        return $this->belongsTo(ShiftPlanDay::class, 'shift_plan_day_id');
    }

    /**
     * Helpers in the shift; the first ones by id fill the needed places.
     *
     * @return HasMany<ShiftAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(ShiftAssignment::class)->orderBy('id');
    }

    /**
     * Needed places still free (never negative).
     */
    public function openPlaces(int $assigned): int
    {
        return max(0, $this->capacity - $assigned);
    }

    /**
     * Places of reinforcement still free; they count only once the needed places are full.
     */
    public function openOptionalPlaces(int $assigned): int
    {
        return max(0, $this->capacity + $this->optional_capacity - max($assigned, $this->capacity));
    }

    /**
     * @return HasMany<ShiftPreference, $this>
     */
    public function preferences(): HasMany
    {
        return $this->hasMany(ShiftPreference::class);
    }

    public function startsAt(): CarbonImmutable
    {
        return $this->day->at($this->starts_minute);
    }

    public function endsAt(): CarbonImmutable
    {
        return $this->day->at($this->ends_minute);
    }

    /**
     * Length from the real moments (a night with a change of the clock is an hour shorter or longer).
     */
    public function durationMinutes(): int
    {
        return (int) $this->startsAt()->diffInMinutes($this->endsAt());
    }

    /**
     * "10:00–13:30", "22:00–02:00 (+1)".
     */
    public function timeLabel(): string
    {
        return self::clock($this->starts_minute).'–'.self::clock($this->ends_minute);
    }

    /**
     * A wall clock minute as "HH:MM", with "(+1)" on the next day.
     */
    public static function clock(int $minute): string
    {
        return sprintf('%02d:%02d', intdiv($minute % 1440, 60), $minute % 60).($minute >= 1440 ? ' (+1)' : '');
    }

    public static function auditTypeLabel(): string
    {
        return 'Schicht';
    }

    public static function auditName(array $attributes): string
    {
        return (string) ($attributes['name'] ?? '');
    }

    public static function auditFieldLabels(): array
    {
        return ['name' => 'Name', 'description' => 'Kurzbeschreibung', 'place' => 'Ort', 'shift_plan_day_id' => 'Tag', 'starts_minute' => 'Beginn (Minute)',
            'ends_minute' => 'Ende (Minute)', 'capacity' => 'Personen', 'optional_capacity' => 'Verstärkung', 'is_floater' => 'Springer'];
    }
}
