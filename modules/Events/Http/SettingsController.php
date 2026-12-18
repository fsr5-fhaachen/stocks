<?php

namespace Modules\Events\Http;

use App\Http\Controllers\Controller;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings of the event module (Verwaltung › Einstellungen › Veranstaltungen): deadline for the
 * data of helpers, most helpers per plan, the welcome text of new plans and the departments of the
 * signup.
 */
class SettingsController extends Controller
{
    public function edit(Settings $settings): Response
    {
        return Inertia::render('Events::Settings', [
            'settings' => [
                'helper_retention_days' => (int) $settings->get('events.helper_retention_days'),
                'max_helpers_per_plan' => (int) $settings->get('events.max_helpers_per_plan'),
                'default_intro' => $settings->get('events.default_intro'),
                'departments' => implode("\n", (array) $settings->get('events.departments')),
            ],
        ]);
    }

    public function update(Request $request, Settings $settings): RedirectResponse
    {
        $validated = $request->validate([
            'helper_retention_days' => ['required', 'integer', 'min:1', 'max:365'],
            'max_helpers_per_plan' => ['required', 'integer', 'min:1', 'max:2000'],
            'default_intro' => ['nullable', 'string', 'max:2000'],
            'departments' => ['required', 'string', 'max:5000'],
        ], attributes: [
            'helper_retention_days' => 'Löschfrist', 'max_helpers_per_plan' => 'Höchstzahl', 'default_intro' => 'Begrüßung', 'departments' => 'Fachbereiche',
        ]);
        $departments = array_values(array_unique(array_filter(array_map(fn (string $line) => mb_substr(trim($line), 0, 100), preg_split('/\R/', $validated['departments']) ?: []))));

        $settings->set([
            'events.helper_retention_days' => (int) $validated['helper_retention_days'],
            'events.max_helpers_per_plan' => (int) $validated['max_helpers_per_plan'],
            'events.default_intro' => filled($validated['default_intro'] ?? null) ? trim($validated['default_intro']) : null,
            'events.departments' => $departments,
        ]);

        return back()->with('success', 'Die Einstellungen der Veranstaltungen wurden gespeichert.');
    }
}
