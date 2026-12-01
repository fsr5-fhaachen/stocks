<?php

namespace Modules\Catalog\Http;

use App\Http\Controllers\Controller;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Enums\Portal;
use Modules\Catalog\Support\Portals;

/**
 * Settings of the public page (Verwaltung › Einstellungen › Öffentliche Seite): the two portals,
 * the password of the council portal (stored as hash, never sent back), the text of the start
 * page and how long unconfirmed and declined requests are kept.
 */
class SettingsController extends Controller
{
    public function edit(Settings $settings, Portals $portals): Response
    {
        return Inertia::render('Catalog::Settings', [
            'settings' => [
                'public_enabled' => (bool) $settings->get('catalog.public_enabled'),
                'councils_enabled' => (bool) $settings->get('catalog.councils_enabled'),
                'intro' => $settings->get('catalog.intro'),
                'request_retention_days' => (int) $settings->get('catalog.request_retention_days'),
            ],
            'hasPassword' => $portals->hasPassword(),
            'website' => $settings->get('organization.website'),
        ]);
    }

    /**
     * Save. An empty password keeps the stored one; "remove_password" deletes it (and closes the
     * council portal).
     */
    public function update(Request $request, Settings $settings, Portals $portals): RedirectResponse
    {
        $validated = $request->validate([
            'public_enabled' => ['boolean'],
            'councils_enabled' => ['boolean'],
            'password' => ['nullable', 'string', 'min:6', 'max:100'],
            'remove_password' => ['boolean'],
            'intro' => ['nullable', 'string', 'max:1000'],
            'request_retention_days' => ['required', 'integer', 'min:1', 'max:365'],
        ], attributes: ['password' => 'Passwort', 'request_retention_days' => 'Löschfrist']);

        $values = [
            'catalog.public_enabled' => $request->boolean('public_enabled'),
            'catalog.councils_enabled' => $request->boolean('councils_enabled'),
            'catalog.intro' => filled($validated['intro'] ?? null) ? trim($validated['intro']) : null,
            'catalog.request_retention_days' => (int) $validated['request_retention_days'],
        ];
        if ($request->boolean('remove_password')) {
            $values['catalog.councils_password'] = null;
            $values['catalog.councils_enabled'] = false;
        } elseif (filled($validated['password'] ?? null)) {
            $values['catalog.councils_password'] = Hash::make($validated['password']);
        }
        if ($values['catalog.councils_enabled'] && ! $portals->hasPassword() && ! isset($values['catalog.councils_password'])) {
            throw ValidationException::withMessages(['password' => 'Ohne Passwort lässt sich der Verleih für Fachschaftsräte nicht einschalten.']);
        }
        $settings->set($values);

        return back()->with('success', 'Die Einstellungen der öffentlichen Seite wurden gespeichert.');
    }

    /**
     * Switch one portal on or off (dashboard tile).
     */
    public function toggle(Request $request, Settings $settings, Portals $portals): RedirectResponse
    {
        $validated = $request->validate(['portal' => ['required', 'in:public,councils'], 'enabled' => ['required', 'boolean']]);
        $portal = Portal::from($validated['portal']);
        $enabled = $request->boolean('enabled');
        if ($enabled && $portal === Portal::Councils && ! $portals->hasPassword()) {
            throw ValidationException::withMessages(['portal' => 'Lege zuerst ein Passwort für den Verleih für Fachschaftsräte fest.']);
        }
        $settings->set([$portal->settingKey() => $enabled]);

        return back()->with('success', $portal->label().($enabled ? ' ist jetzt online.' : ' ist jetzt offline.'));
    }
}
