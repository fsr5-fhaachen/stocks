<?php

namespace Modules\Catalog\Http;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Catalog\Enums\Portal;
use Modules\Catalog\Support\Portals;
use Modules\Catalog\Support\RequestBadge;

/**
 * Data of the dashboard tile: status of the portals for everybody, open requests for members with
 * "catalog.requests".
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, Portals $portals): JsonResponse
    {
        return response()->json([
            'portals' => collect(Portal::cases())->map(fn (Portal $portal) => [
                'key' => $portal->value,
                'label' => $portal->label(),
                'open' => $portals->isOpen($portal),
                'path' => $portal->path(),
            ])->all(),
            'has_password' => $portals->hasPassword(),
            'open_requests' => $request->user()->can('catalog.requests') ? RequestBadge::count() : null,
        ]);
    }
}
