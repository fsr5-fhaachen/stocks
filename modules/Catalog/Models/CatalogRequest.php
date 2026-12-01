<?php

namespace Modules\Catalog\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Catalog\Enums\Portal;
use Modules\Catalog\Enums\RequestStatus;
use Modules\Loans\Models\Contact;
use Modules\Loans\Models\Council;
use Modules\Loans\Models\Faculty;
use Modules\Loans\Models\Loan;

/**
 * Request of a guest from the public page (documentation/CATALOG.md). The guest reaches it with
 * one link (/anfrage/{request}/{token}) that later leads to the borrower page of the loan made
 * from it. Only the SHA-256 of the token is stored.
 *
 * @property int $id
 * @property string $number e.g. "A-2026-0001"
 * @property Portal $portal
 * @property RequestStatus $status
 * @property string $name
 * @property string $email
 * @property string $phone
 * @property int|null $faculty_id
 * @property int|null $council_id
 * @property bool $is_external
 * @property string $purpose
 * @property string|null $free_text
 * @property Carbon $pickup_at
 * @property Carbon $return_at
 * @property string $token_hash
 * @property Carbon|null $confirmed_at
 * @property Carbon $privacy_accepted_at
 * @property Carbon|null $decided_at
 * @property int|null $decided_by
 * @property string|null $decline_reason
 * @property int|null $contact_id
 * @property int|null $loan_id
 * @property Carbon $created_at
 */
class CatalogRequest extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'number', 'portal', 'status', 'name', 'email', 'phone', 'faculty_id', 'council_id', 'is_external',
        'purpose', 'free_text', 'pickup_at', 'return_at', 'token_hash', 'privacy_accepted_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['token_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'portal' => Portal::class,
            'status' => RequestStatus::class,
            'is_external' => 'boolean',
            'pickup_at' => 'datetime',
            'return_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'privacy_accepted_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    /**
     * A new random token; the request keeps its hash.
     */
    public static function newToken(): string
    {
        return Str::random(43);
    }

    /**
     * Hash of a token as stored.
     */
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Check a token from a link.
     */
    public function hasToken(string $token): bool
    {
        return hash_equals($this->token_hash, self::hashToken($token));
    }

    /**
     * Address of the request for the guest (confirmation and later its status).
     */
    public function url(string $token): string
    {
        return route('catalog.request.show', [$this, $token]);
    }

    /**
     * @return HasMany<CatalogRequestItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(CatalogRequestItem::class, 'request_id');
    }

    /**
     * @return BelongsTo<Faculty, $this>
     */
    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    /**
     * @return BelongsTo<Council, $this>
     */
    public function council(): BelongsTo
    {
        return $this->belongsTo(Council::class);
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /**
     * @return BelongsTo<Loan, $this>
     */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * Who the guest belongs to: "Informatik (FSR 5)", "FSR 5" or "extern".
     */
    public function affiliation(): string
    {
        return match (true) {
            $this->is_external => 'extern',
            $this->faculty !== null => $this->faculty->label(),
            default => $this->council->name ?? '—',
        };
    }

    /**
     * Requests the members see: confirmed by the guest.
     *
     * @param  Builder<CatalogRequest>  $query
     */
    public function scopeConfirmed(Builder $query): void
    {
        $query->where('status', '!=', RequestStatus::Unconfirmed);
    }
}
