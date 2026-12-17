<?php

namespace Modules\Events\Models;

use App\Models\User;
use App\Support\Audit\AuditSubject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Event ("Veranstaltung"): something the organization plans, with a responsible member and an
 * organizing team. Other modules hang their parts on it (the loan module its loans and internal
 * loans, see EventExtensions); this model knows none of them.
 *
 * The columns responsible_contact_id and responsible_name belong to the loan module (suggested
 * borrower of new loans); the event module never writes them.
 *
 * @property int $id
 * @property string $name
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property string|null $place
 * @property string|null $notes
 * @property int|null $responsible_user_id
 * @property int|null $created_by
 * @property int|null $responsible_contact_id
 * @property string|null $responsible_name
 */
class Event extends Model implements Auditable, AuditSubject
{
    use \OwenIt\Auditing\Auditable;

    /**
     * @var list<string>
     */
    protected $fillable = ['name', 'starts_at', 'ends_at', 'place', 'notes', 'responsible_user_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function responsibleUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Members of the organizing team ("Orga-Team"); with "events.create" they may change this event.
     *
     * @return BelongsToMany<User, $this>
     */
    public function organizers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'event_organizers')->withTimestamps();
    }

    /**
     * @return HasOne<ShiftPlan, $this>
     */
    public function shiftPlan(): HasOne
    {
        return $this->hasOne(ShiftPlan::class);
    }

    /**
     * Check if a user belongs to the organizing team or is responsible.
     */
    public function isOrganizer(User $user): bool
    {
        return $this->responsible_user_id === $user->id || $this->organizers()->whereKey($user->id)->exists();
    }

    /**
     * Events for a select field, newest first.
     *
     * @return list<array{value: int, label: string}>
     */
    public static function options(): array
    {
        return self::where('ends_at', '>=', now()->subMonths(3))->orderByDesc('starts_at')->limit(100)->get()
            ->map(fn (Event $event) => $event->option())->all();
    }

    /**
     * The event as an option of a select field.
     *
     * @return array{value: int, label: string}
     */
    public function option(): array
    {
        return ['value' => $this->id, 'label' => $this->name.' ('.$this->starts_at->format('d.m.Y').')'];
    }

    public static function auditTypeLabel(): string
    {
        return 'Veranstaltung';
    }

    public static function auditName(array $attributes): string
    {
        return (string) ($attributes['name'] ?? '');
    }

    public static function auditFieldLabels(): array
    {
        return ['name' => 'Name', 'starts_at' => 'Beginn', 'ends_at' => 'Ende', 'place' => 'Ort', 'notes' => 'Notiz',
            'responsible_user_id' => 'Verantwortlich', 'responsible_contact_id' => 'Ausleihende Person (Vorschlag)'];
    }
}
