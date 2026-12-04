<?php

namespace Modules\Loans\Support;

use App\Models\Item;
use App\Models\ItemComponent;
use Illuminate\Support\Collection;
use Modules\Loans\Actions\CheckComponents;
use Modules\Loans\Models\LoanComponentCheck;
use Modules\Loans\Models\LoanItem;

/**
 * Components ("Bestandteile") of the rows of a loan for the pages of issue and return and for the
 * documents (documentation/LOANS.md#bestandteile). Ticking and booking: CheckComponents.
 */
class LoanComponents
{
    /**
     * Validation rules of a tick: what is missing per component id, null takes it back.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'missing' => ['required', 'array', 'max:100'],
            'missing.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ];
    }

    /**
     * Components of a row at the issue: single items and boxes to tick ("before" is what is known
     * missing at the item), sets only to show ("before" is missing over all sets).
     *
     * @return array{set: bool, list: list<array<string, mixed>>}|null
     */
    public static function forIssue(LoanItem $row): ?array
    {
        $checks = $row->componentChecks->where('phase', LoanComponentCheck::ISSUE)->keyBy('item_component_id');

        return self::payload($row, fn (ItemComponent $component) => [
            'before' => $component->missing,
            'missing' => $row->isBulk() ? null : $checks->get($component->id)?->missing,
            'max' => $component->quantity,
        ]);
    }

    /**
     * Components of a row at the return or the inspection: single items and boxes with what was
     * missing at the issue ("before"), sets with "Es fehlen" up to the component in all sets.
     *
     * @return array{set: bool, list: list<array<string, mixed>>}|null
     */
    public static function forReturn(LoanItem $row): ?array
    {
        $issue = $row->componentChecks->where('phase', LoanComponentCheck::ISSUE)->keyBy('item_component_id');
        $return = $row->componentChecks->where('phase', LoanComponentCheck::RETURN)->keyBy('item_component_id');

        return self::payload($row, fn (ItemComponent $component) => [
            'before' => $row->isBulk() ? 0 : ($issue->get($component->id)?->missing ?? $component->missing),
            'missing' => $return->get($component->id)?->missing,
            'max' => CheckComponents::expected($row, $component),
        ]);
    }

    /**
     * Components of a row of the material list: as checked at the issue (the ticks so far in a
     * preview), else the list of the item with what is known missing. Sets are shown per set.
     *
     * @return list<array{name: string, quantity: int, missing: int|null}>
     */
    public static function forList(Item $item, ?LoanItem $row): array
    {
        $checks = $row ? self::ordered($row->componentChecks()->where('phase', LoanComponentCheck::ISSUE)->with('component')->get()) : collect();
        $line = fn (LoanComponentCheck $check) => ['name' => $check->name, 'quantity' => $check->quantity, 'missing' => $check->missing];
        // left: as it was checked, even if the list of the item changed since
        if ($row?->issued_at !== null && $checks->isNotEmpty()) {
            return $checks->map($line)->values()->all();
        }
        $checks = $checks->keyBy('item_component_id');

        return $item->components->map(fn (ItemComponent $component) => $checks->has($component->id) ? $line($checks->get($component->id)) : [
            'name' => $component->name,
            'quantity' => $component->quantity,
            'missing' => $item->isBulk() ? null : $component->missing,
        ])->values()->all();
    }

    /**
     * What is missing of a row at the return, for the receipt: single items and boxes all that is
     * missing now, sets what is missing in the sets that came back.
     *
     * @return list<string>
     */
    public static function missingAtReturn(LoanItem $row): array
    {
        return self::ordered($row->componentChecks()->where('phase', LoanComponentCheck::RETURN)->where('missing', '>', 0)->with('component')->get())
            ->map(fn (LoanComponentCheck $check) => $check->missingLine())->values()->all();
    }

    /**
     * What was missing of a single item or box when it left, e.g. "1 × Hammer".
     *
     * @return list<string>
     */
    public static function missingAtIssue(LoanItem $row): array
    {
        return self::ordered($row->componentChecks()->where('phase', LoanComponentCheck::ISSUE)->where('missing', '>', 0)->with('component')->get())
            ->map(fn (LoanComponentCheck $check) => $check->missingLine())->values()->all();
    }

    /**
     * Checks in the order of the list of the item; those of components removed since at the end.
     *
     * @param  Collection<int, LoanComponentCheck>  $checks
     * @return Collection<int, LoanComponentCheck>
     */
    private static function ordered(Collection $checks): Collection
    {
        return $checks->sortBy([
            fn (LoanComponentCheck $a, LoanComponentCheck $b) => ($a->component->position ?? PHP_INT_MAX) <=> ($b->component->position ?? PHP_INT_MAX),
            fn (LoanComponentCheck $a, LoanComponentCheck $b) => $a->id <=> $b->id,
        ])->values();
    }

    /**
     * @param  callable(ItemComponent): array<string, mixed>  $extra
     * @return array{set: bool, list: list<array<string, mixed>>}|null
     */
    private static function payload(LoanItem $row, callable $extra): ?array
    {
        $components = $row->item->components;
        if ($components->isEmpty()) {
            return null;
        }

        return [
            'set' => $row->isBulk(),
            'list' => $components->map(fn (ItemComponent $component) => [
                'id' => $component->id,
                'name' => $component->name,
                'quantity' => $component->quantity,
                ...$extra($component),
            ])->values()->all(),
        ];
    }
}
