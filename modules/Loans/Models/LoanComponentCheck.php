<?php

namespace Modules\Loans\Models;

use App\Models\ItemComponent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Check of one component ("Bestandteil") of a row at the issue or the return. At a single item or
 * box "missing" is what of the component was not there (out of "quantity"); at a set it is what is
 * missing in the sets that came back ("quantity" is the component in all of them).
 *
 * @property int $id
 * @property int $loan_item_id
 * @property int|null $item_component_id
 * @property string $phase issue or return
 * @property string $name
 * @property int $quantity
 * @property int $missing
 * @property int|null $checked_by
 * @property Carbon|null $checked_at null: not ticked, booked as missing at the end
 */
class LoanComponentCheck extends Model
{
    public const ISSUE = 'issue';

    public const RETURN = 'return';

    /**
     * @var list<string>
     */
    protected $fillable = ['item_component_id', 'phase', 'name', 'quantity', 'missing', 'checked_by', 'checked_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['quantity' => 'integer', 'missing' => 'integer', 'checked_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<LoanItem, $this>
     */
    public function loanItem(): BelongsTo
    {
        return $this->belongsTo(LoanItem::class);
    }

    /**
     * @return BelongsTo<ItemComponent, $this>
     */
    public function component(): BelongsTo
    {
        return $this->belongsTo(ItemComponent::class, 'item_component_id');
    }

    /**
     * Line for documents, e.g. "1 × Hammer" or "1 von 6 × Schraubendreher".
     */
    public function missingLine(): string
    {
        return $this->missing === $this->quantity || $this->quantity === 1 ? "{$this->missing} × {$this->name}" : "{$this->missing} von {$this->quantity} × {$this->name}";
    }
}
