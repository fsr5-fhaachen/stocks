<?php

namespace Modules\Events\Models;

use App\Support\Audit\AuditSubject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Shift plan of an event (one per event): the chosen days with their time window, the grid of the
 * calendar ("Raster") and the order of the columns. Columns are the names of the shifts.
 *
 * @property int $id
 * @property int $event_id
 * @property int $slot_minutes
 * @property list<string>|null $column_order
 * @property string|null $intro
 * @property bool $link_enabled
 * @property int $link_version
 * @property Carbon|null $signup_closes_at
 * @property bool $show_names
 * @property Carbon|null $first_opened_at
 * @property int $max_shifts_per_day
 * @property int|null $assignment_seed
 * @property array{replace_auto?: bool, only_complete?: bool}|null $assignment_options
 * @property Carbon|null $assigned_at
 * @property Carbon|null $published_at
 * @property int|null $published_by
 */
class ShiftPlan extends Model implements Auditable, AuditSubject
{
    use \OwenIt\Auditing\Auditable;

    /**
     * At most so many shifts and places per plan (the draw of a later step runs over all of them).
     */
    public const MAX_SHIFTS = 300;

    public const MAX_PLACES = 2000;

    /**
     * Key of the fixed column of the floaters ("Springer"), always on the right.
     */
    public const FLOATER_COLUMN = '__floater';

    /**
     * @var list<string>
     */
    protected $fillable = ['slot_minutes', 'column_order', 'intro', 'show_names', 'signup_closes_at'];

    /**
     * Defaults of the table, also on a model not read back (the key of the link uses the version).
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['link_enabled' => false, 'link_version' => 1, 'show_names' => true, 'max_shifts_per_day' => 3];

    /**
     * @var list<string>
     */
    protected $auditExclude = ['first_opened_at', 'assignment_seed', 'assignment_options', 'assigned_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'column_order' => 'array',
            'link_enabled' => 'boolean',
            'show_names' => 'boolean',
            'signup_closes_at' => 'datetime',
            'first_opened_at' => 'datetime',
            'assignment_options' => 'array',
            'assigned_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return HasMany<ShiftPlanDay, $this>
     */
    public function days(): HasMany
    {
        return $this->hasMany(ShiftPlanDay::class)->orderBy('date');
    }

    /**
     * @return HasMany<Shift, $this>
     */
    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class);
    }

    /**
     * @return HasMany<ShiftHelper, $this>
     */
    public function helpers(): HasMany
    {
        return $this->hasMany(ShiftHelper::class);
    }

    /**
     * @return HasManyThrough<ShiftAssignment, Shift, $this>
     */
    public function assignments(): HasManyThrough
    {
        return $this->hasManyThrough(ShiftAssignment::class, Shift::class);
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    /**
     * Names of the columns in their order: the saved order, then names without a place in it in
     * alphabetical order. Floaters are not in it, they have their own column.
     *
     * @return list<string>
     */
    public function columns(): array
    {
        $names = $this->shifts()->where('is_floater', false)->distinct()->orderBy('name')->pluck('name')->all();
        $ordered = array_values(array_filter($this->column_order ?? [], fn (string $name) => in_array($name, $names, true)));

        return [...$ordered, ...array_values(array_diff($names, $ordered))];
    }

    public static function auditTypeLabel(): string
    {
        return 'Schichtplan';
    }

    public static function auditName(array $attributes): string
    {
        return 'Schichtplan';
    }

    public static function auditFieldLabels(): array
    {
        return [
            'slot_minutes' => 'Raster (Minuten)',
            'column_order' => 'Reihenfolge der Spalten',
            'intro' => 'Begrüßung',
            'link_enabled' => 'Anmeldelink offen',
            'link_version' => 'Anmeldelink (Version)',
            'signup_closes_at' => 'Anmeldeschluss',
            'show_names' => 'Mitschichtler zeigen',
        ];
    }
}
