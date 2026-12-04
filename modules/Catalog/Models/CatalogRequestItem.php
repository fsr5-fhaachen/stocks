<?php

namespace Modules\Catalog\Models;

use App\Models\Item;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Position of a request: a kind of equal single items (by its first piece), a bulk item or a box,
 * with the wanted quantity and the name when it was sent.
 *
 * @property int $id
 * @property int $request_id
 * @property int|null $item_id
 * @property int $quantity
 * @property string $name
 */
class CatalogRequestItem extends Model
{
    /**
     * @var bool
     */
    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = ['item_id', 'quantity', 'name'];

    /**
     * @return BelongsTo<CatalogRequest, $this>
     */
    public function request(): BelongsTo
    {
        return $this->belongsTo(CatalogRequest::class, 'request_id');
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
