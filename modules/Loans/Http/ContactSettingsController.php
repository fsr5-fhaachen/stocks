<?php

namespace Modules\Loans\Http;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Loans\Models\Council;
use Modules\Loans\Models\Faculty;

/**
 * Settings of the contacts (Verleih › Kontakte › Einstellungen): councils ("Fachschaftsräte") and
 * their faculties ("Fachschaften"). With contacts they can only be switched off, not deleted.
 */
class ContactSettingsController extends Controller
{
    /**
     * Display both lists.
     */
    public function edit(): Response
    {
        return Inertia::render('Loans::Contacts/Settings', [
            'councils' => Council::withCount('contacts', 'faculties')->orderBy('number')->get(),
            'faculties' => Faculty::with('council')->withCount('contacts')->get()
                ->sortBy(fn (Faculty $faculty) => [$faculty->council->number, $faculty->name])->values()
                ->map(fn (Faculty $faculty) => [
                    ...$faculty->only(['id', 'name', 'council_id', 'is_active', 'contacts_count']),
                    'council' => $faculty->council->name,
                ]),
        ]);
    }

    /**
     * Add a council.
     */
    public function storeCouncil(Request $request): RedirectResponse
    {
        Council::create($this->validatedCouncil($request, null));

        return back()->with('success', 'Der Fachschaftsrat wurde angelegt.');
    }

    /**
     * Change a council, e.g. switch it off.
     */
    public function updateCouncil(Request $request, Council $council): RedirectResponse
    {
        $council->update($this->validatedCouncil($request, $council));

        return back()->with('success', "{$council->name} wurde gespeichert.");
    }

    /**
     * Delete a council without contacts and faculties; otherwise it can only be switched off.
     */
    public function destroyCouncil(Council $council): RedirectResponse
    {
        if ($council->contacts()->exists() || $council->faculties()->exists()) {
            throw ValidationException::withMessages(['council' => "{$council->name} hat Kontakte oder Fachschaften. Schalte ihn stattdessen aus."]);
        }
        $council->delete();

        return back()->with('success', "{$council->name} wurde gelöscht.");
    }

    /**
     * Add a faculty.
     */
    public function storeFaculty(Request $request): RedirectResponse
    {
        Faculty::create($this->validatedFaculty($request));

        return back()->with('success', 'Die Fachschaft wurde angelegt.');
    }

    /**
     * Change a faculty. A new council moves its contacts along (they follow their faculty).
     */
    public function updateFaculty(Request $request, Faculty $faculty): RedirectResponse
    {
        $faculty->update($this->validatedFaculty($request));
        $faculty->contacts()->update(['council_id' => $faculty->council_id]);

        return back()->with('success', "{$faculty->name} wurde gespeichert.");
    }

    /**
     * Delete a faculty without contacts; with contacts it can only be switched off.
     */
    public function destroyFaculty(Faculty $faculty): RedirectResponse
    {
        if ($faculty->contacts()->exists()) {
            throw ValidationException::withMessages(['faculty' => "{$faculty->name} hat Kontakte. Schalte sie stattdessen aus."]);
        }
        $faculty->delete();

        return back()->with('success', "{$faculty->name} wurde gelöscht.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedCouncil(Request $request, ?Council $council): array
    {
        return $request->validate([
            'number' => ['required', 'integer', 'min:1', 'max:999', Rule::unique('councils', 'number')->ignore($council?->id)],
            'name' => ['required', 'string', 'max:100'],
            'is_active' => ['boolean'],
        ], attributes: ['number' => 'Nummer']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedFaculty(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'council_id' => ['required', 'integer', 'exists:councils,id'],
            'is_active' => ['boolean'],
        ], attributes: ['council_id' => 'Fachschaftsrat']);
    }
}
