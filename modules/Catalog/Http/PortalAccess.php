<?php

namespace Modules\Catalog\Http;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Catalog\Enums\Portal;
use Modules\Catalog\Support\Portals;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware "catalog.portal:<portal>" of the guest routes of a portal. A switched off portal
 * answers with the page "Zurzeit geschlossen" (pages and posts, status 200), the council portal
 * without unlock leads to its password page. The portal is passed on as request attribute.
 */
class PortalAccess
{
    public function __construct(private readonly Portals $portals) {}

    public function handle(Request $request, Closure $next, string $portal): Response
    {
        $portal = Portal::from($portal);
        $request->attributes->set('catalog.portal', $portal);

        if (! $this->portals->isOpen($portal)) {
            return Inertia::render('Catalog::Closed', ['portal' => $portal->label()])->toResponse($request);
        }

        if ($portal === Portal::Councils && ! $request->routeIs('catalog.councils.unlock*') && ! $this->portals->isUnlocked($request)) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Bitte gib das Passwort ein.'], 403)
                : redirect()->guest(route('catalog.councils.unlock', absolute: false));
        }

        return $next($request);
    }
}
