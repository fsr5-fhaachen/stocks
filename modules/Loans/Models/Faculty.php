<?php

namespace Modules\Loans\Models;

use App\Support\Audit\AuditSubject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Faculty ("Fachschaft"): the students of a course, represented by exactly one council
 * ("Fachschaftsrat"). Contacts and the public request form choose it; its council follows.
 *
 * @property int $id
 * @property string $name
 * @property int $council_id
 * @property bool $is_active
 */
class Faculty extends Model implements Auditable, AuditSubject
{
    use \OwenIt\Auditing\Auditable;

    /**
     * @var list<string>
     */
    protected $fillable = ['name', 'council_id', 'is_active'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'council_id' => 'integer'];
    }

    /**
     * @return BelongsTo<Council, $this>
     */
    public function council(): BelongsTo
    {
        return $this->belongsTo(Council::class);
    }

    /**
     * @return HasMany<Contact, $this>
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    /**
     * Name with its council, e.g. "Elektrotechnik (FSR 5)".
     */
    public function label(): string
    {
        return "{$this->name} ({$this->council->name})";
    }

    /**
     * Active faculties of active councils for a select field, sorted by council, each with the id
     * of its council (the contact form sets the council from it).
     *
     * @return list<array{value: int, label: string, council_id: int}>
     */
    public static function options(): array
    {
        return self::query()->with('council')->where('is_active', true)
            ->whereHas('council', fn ($query) => $query->where('is_active', true))
            ->get()->sortBy(fn (Faculty $faculty) => [$faculty->council->number, $faculty->name])->values()
            ->map(fn (Faculty $faculty) => ['value' => $faculty->id, 'label' => $faculty->label(), 'council_id' => $faculty->council_id])->all();
    }

    public static function auditTypeLabel(): string
    {
        return 'Fachschaft';
    }

    public static function auditName(array $attributes): string
    {
        return (string) ($attributes['name'] ?? '');
    }

    public static function auditFieldLabels(): array
    {
        return ['name' => 'Name', 'council_id' => 'Fachschaftsrat', 'is_active' => 'Aktiv'];
    }
}
