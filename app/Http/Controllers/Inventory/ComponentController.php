<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\ItemComponent;
use App\Support\Inventory\ItemComponents;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Checking the components of an item ("Bestandteile prüfen"): how many of each are missing now.
 * A single item or box with nothing missing counts as complete again (components_checked_at); at a
 * bulk set the numbers count over all sets, 0 means filled up again.
 */
class ComponentController extends Controller
{
    /**
     * Store what is missing of each component.
     */
    public function check(Request $request, Item $item): RedirectResponse
    {
        $validated = $request->validate([
            'missing' => ['array'],
            'missing.*' => ['integer', 'min:0', 'max:100000'],
        ]);
        $components = $item->components()->get();
        if ($components->isEmpty()) {
            throw ValidationException::withMessages(['missing' => "{$item->number} hat keine Bestandteile."]);
        }

        DB::transaction(function () use ($item, $components, $validated) {
            foreach ($components as $component) {
                $missing = (int) ($validated['missing'][$component->id] ?? 0);
                if ($missing > ($max = ItemComponents::maxMissing($item, $component))) {
                    throw ValidationException::withMessages(["missing.{$component->id}" => "Von {$component->name} können höchstens {$max} fehlen."]);
                }
                $component->forceFill(['missing' => $missing])->save();
            }
            if (! $item->isBulk()) {
                $complete = $components->every(fn (ItemComponent $component) => $component->missing === 0);
                $item->forceFill(['components_checked_at' => $complete ? now() : null])->save();
            }
        });

        $missing = $components->filter(fn (ItemComponent $component) => $component->missing > 0)
            ->map(fn (ItemComponent $component) => "{$component->missing} {$component->name}")->implode(', ');

        return back()->with('success', $missing === '' ? "{$item->number} ist vollständig." : "Es fehlen {$missing}.");
    }
}
