<?php

namespace Modules\Catalog\Http;

use App\Http\Controllers\Controller;
use App\Support\Settings;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Catalog\Enums\Portal;
use Modules\Catalog\Support\Portals;
use Symfony\Component\HttpFoundation\Response;

/**
 * Start page of guests on "/" (set as App\Support\Extensions\GuestHome): the two portals with
 * their status, the login and the web page of the organization. It stays while both portals are
 * off.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request, Portals $portals, Settings $settings): Response
    {
        return Inertia::render('Catalog::Home', [
            'intro' => $settings->get('catalog.intro'),
            'website' => $settings->get('organization.website'),
            'portals' => collect(Portal::cases())->map(fn (Portal $portal) => [
                'key' => $portal->value,
                'label' => $portal->label(),
                'path' => $portal->path(),
                'open' => $portals->isOpen($portal),
            ])->all(),
        ])->toResponse($request);
    }
}
