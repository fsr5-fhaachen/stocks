<?php

namespace Modules\Catalog\Support;

use App\Support\Table\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Catalog\Enums\RequestStatus;
use Modules\Catalog\Models\CatalogRequest;

/**
 * List of the requests of the public page. Filter "status" (open, accepted, declined); unconfirmed
 * requests only with "unconfirmed=1", they are not for the members yet.
 */
class RequestsTable extends Table
{
    /**
     * {@inheritDoc}
     */
    protected function query(): Builder
    {
        return CatalogRequest::query()->with(['faculty.council', 'council'])->withCount('items');
    }

    /**
     * {@inheritDoc}
     */
    protected function applyFilters(Builder $query): void
    {
        if (! $this->request->boolean('unconfirmed')) {
            $query->confirmed();
        }
        if ($status = RequestStatus::tryFrom((string) $this->request->query('status'))) {
            $query->where('status', $status);
        }
    }

    /**
     * {@inheritDoc}
     *
     * @param  CatalogRequest  $model
     */
    protected function row(Model $model): array
    {
        return [
            ...$model->only(['id', 'number', 'name', 'purpose', 'items_count']),
            'free_text' => filled($model->free_text),
            'portal' => $model->portal->label(),
            'affiliation' => $model->affiliation(),
            'status' => $model->status->value,
            'status_label' => $model->status->label(),
            'status_variant' => $model->status->variant(),
            'pickup_at' => $model->pickup_at->toIso8601String(),
            'return_at' => $model->return_at->toIso8601String(),
            'created_at' => $model->created_at->toIso8601String(),
        ];
    }

    /**
     * {@inheritDoc}
     */
    protected function searchColumns(): array
    {
        return ['number', 'name', 'email', 'purpose'];
    }

    /**
     * {@inheritDoc}
     */
    protected function sorts(): array
    {
        return ['number' => 'catalog_requests.number', 'created' => 'catalog_requests.created_at', 'pickup' => 'catalog_requests.pickup_at'];
    }

    /**
     * {@inheritDoc}
     */
    protected function applyDefaultSort(Builder $query): void
    {
        $query->orderByDesc('catalog_requests.created_at')->orderByDesc('catalog_requests.id');
    }
}
