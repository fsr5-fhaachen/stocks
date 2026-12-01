<?php

namespace Modules\Catalog\Http;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Support\Portals;

/**
 * Password page of the council portal. The unlock holds for the browser session, at most a day,
 * and ends when the password changes (Modules\Catalog\Support\Portals).
 */
class UnlockController extends Controller
{
    public function __construct(private readonly Portals $portals) {}

    public function show(Request $request): Response|RedirectResponse
    {
        if ($this->portals->isUnlocked($request)) {
            return to_route('catalog.councils.index');
        }

        return Inertia::render('Catalog::Unlock');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'string', 'max:200']]);
        if (! $this->portals->checkPassword($request->input('password'))) {
            throw ValidationException::withMessages(['password' => 'Das Passwort stimmt nicht.']);
        }
        $this->portals->unlock($request);

        return redirect()->intended(route('catalog.councils.index', absolute: false));
    }
}
