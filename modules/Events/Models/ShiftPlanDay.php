<?php

namespace Modules\Events\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A chosen day of a shift plan with the window shown in the calendar. Times of the plan are wall
 * clock minutes since midnight of this day: 1560 is 02:00 of the next day.
 *
 * @property int $id
 * @property int $shift_plan_id
 * @property Carbon $date
 * @property int $starts_minute
 * @property int $ends_minute
 */
class ShiftPlanDay extends Model
{
    /**
     * Latest end of a window and of a shift: 06:00 of the next day.
     */
    public const LATEST_MINUTE = 1800;

    /**
     * @var list<string>
     */
    protected $fillable = ['date', 'starts_minute', 'ends_minute'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    /**
     * @return BelongsTo<ShiftPlan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(ShiftPlan::class, 'shift_plan_id');
    }

    /**
     * @return HasMany<Shift, $this>
     */
    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class)->orderBy('starts_minute');
    }

    /**
     * The moment of a minute of this day in the time zone of the app. Set as wall clock time, not
     * by adding minutes, so nights with a change of the clock stay right.
     */
    public function at(int $minute): CarbonImmutable
    {
        return CarbonImmutable::parse($this->date->format('Y-m-d'), config('app.timezone'))
            ->addDays(intdiv($minute, 1440))
            ->setTime(intdiv($minute % 1440, 60), $minute % 60);
    }

    /**
     * Check if a minute of this day is a real wall clock time: the hour skipped when the clock goes
     * forward in March does not exist.
     */
    public function exists(int $minute): bool
    {
        return $this->at($minute)->format('H:i') === sprintf('%02d:%02d', intdiv($minute % 1440, 60), $minute % 60);
    }

    /**
     * Slots of the grid in the window; the last one is cut at the end of the window (10:00 to
     * 20:00 with 45 minutes ends with 19:45 to 20:00).
     *
     * @return list<array{start: int, end: int}>
     */
    public function slots(int $slotMinutes): array
    {
        $slots = [];
        for ($start = $this->starts_minute; $start < $this->ends_minute; $start += $slotMinutes) {
            $slots[] = ['start' => $start, 'end' => min($start + $slotMinutes, $this->ends_minute)];
        }

        return $slots;
    }

    /**
     * "Sa 22.03." for tabs and pages.
     */
    public function label(): string
    {
        return $this->date->locale('de')->isoFormat('dd DD.MM.');
    }
}
