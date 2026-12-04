<?php

namespace Modules\Catalog\Support;

use Illuminate\Support\Facades\Cache;
use Modules\Catalog\Enums\RequestStatus;
use Modules\Catalog\Models\CatalogRequest;

/**
 * Number of open requests for the badge of the menu entry "Anfragen", kept until a request changes.
 */
class RequestBadge
{
    /**
     * @var string
     */
    private const CACHE_KEY = 'catalog.open_requests';

    public static function count(): int
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => CatalogRequest::where('status', RequestStatus::Open)->count());
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
