<?php

namespace Modules\Catalog\Support;

use App\Models\Item;
use App\Models\ItemStock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Catalog\Enums\Portal;
use Modules\Catalog\Models\CatalogRequest;
use Modules\Catalog\Models\CatalogRequestItem;
use Modules\Loans\Support\Availability;

/**
 * One check of a selection for the cart, the request and accepting it (documentation/CATALOG.md#
 * boxen-und-inhalt).
 *
 * A line is an entry of the catalog (found by any of its pieces, the id of an entry is its first
 * piece and can change; two lines of one entry become one) or a part chosen from a box ("box" is
 * the id of the box entry, only boxes with "Inhalt öffentlich").
 *
 * A box and what lies in it can both be in a selection. The whole box wins: what lies in it comes
 * along and is shown under it, a line of equal pieces counts only the pieces outside the chosen
 * boxes, a chosen box inside another one comes along. A box of which something is lent elsewhere
 * stays free, with a note. Accepting books boxes first and never books a piece twice.
 */
class SelectionCheck
{
    /**
     * Lines a selection may have.
     *
     * @var int
     */
    public const MAX_LINES = 50;

    public function __construct(private readonly CatalogEntries $entries, private readonly Availability $availability) {}

    /**
     * Lines of a selection for guests: current id, how much there is, is free and can be chosen,
     * a fresh preview, the chosen box a line comes with ("covered_by") and notes. Never numbers,
     * places or loans; boxes are named only if they are entries of the portal.
     *
     * @param  list<array{id: int, quantity: int, box?: int|null}>  $lines
     * @return list<array{id: int, box: int|null, asked_ids: list<int>, name: string|null, kind: string|null, unit: string|null, total: int, free: int|null, max: int, quantity: int, photo: string|null, gone: bool, covered_by: int|null, notes: list<array{type: string, text: string}>}>
     */
    public function check(Portal $portal, array $lines, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $resolved = $this->resolve($portal, $lines);
        $boxes = collect($resolved)->pluck('entry')->filter(fn (?CatalogEntry $entry) => $entry?->kind() === 'box')->map(fn (CatalogEntry $entry) => $entry->first());
        $cover = $this->coverage($boxes);

        return array_map(fn (array $line) => $line['entry'] ? $this->entryLine($line, $cover, $from, $to) : ($line['part'] ? $this->partLine($line, $cover, $from, $to) : [
            'id' => $line['asked_ids'][0], 'box' => $line['box'], 'asked_ids' => $line['asked_ids'], 'name' => null, 'kind' => null, 'unit' => null,
            'total' => 0, 'free' => null, 'max' => 0, 'quantity' => $line['quantity'], 'photo' => null, 'gone' => true, 'covered_by' => null,
            'notes' => [['type' => 'gone', 'text' => 'Nicht mehr im Verleih. Entferne die Zeile.']],
        ]), $resolved);
    }

    /**
     * What accepting a request books per position: boxes first (a box inside another asked box
     * comes along), then pieces outside the asked boxes (free and loose first, then free ones in a
     * box, then taken ones), parts of boxes and bulk quantities. Notes for the members may name
     * numbers.
     *
     * @return array<int, array{items: list<array{0: Item, 1: int}>, notes: list<string>}> by position id, boxes first
     */
    public function allocate(CatalogRequest $request): array
    {
        $positions = $request->items()->with('item')->orderBy('id')->get();
        $entries = $positions->mapWithKeys(fn (CatalogRequestItem $position) => [$position->id => $position->item ? $this->entries->entryWith($request->portal, $position->item->id) : null]);
        $isBox = fn (CatalogRequestItem $position) => $position->item !== null && ($entries[$position->id]?->kind() === 'box' || ($entries[$position->id] === null && $position->item->is_container));
        $boxOf = fn (CatalogRequestItem $position) => $entries[$position->id]?->first() ?? $position->item;

        $boxes = $positions->filter($isBox)->map($boxOf);
        $result = [];
        $booked = collect();
        foreach ($positions->filter($isBox) as $position) {
            $box = $boxOf($position);
            $outer = $boxes->first(fn (Item $other) => $other->id !== $box->id && $box->isInside($other));
            $result[$position->id] = $outer
                ? ['items' => [], 'notes' => ["{$position->name}: kommt mit {$outer->number} {$outer->name} mit."]]
                : ['items' => [[$box, 1]], 'notes' => []];
            if (! $outer) {
                $booked->push($box);
            }
        }
        $cover = $this->coverage($booked);

        foreach ($positions->reject($isBox) as $position) {
            $result[$position->id] = $this->allocatePosition($request, $position, $entries[$position->id], $cover);
        }

        return $result;
    }

    /**
     * A line of an entry for guests.
     *
     * @param  array{entry: CatalogEntry, asked_ids: list<int>, quantity: int}  $line
     * @param  array{items: array<int, array{id: int, name: string, number: string}>, stock: array<int, array{id: int, name: string, number: string, quantity: int}>}  $cover
     * @return array<string, mixed>
     */
    private function entryLine(array $line, array $cover, ?Carbon $from, ?Carbon $to): array
    {
        $entry = $line['entry'];
        $notes = [];
        $coveredBy = null;
        $free = null;

        if ($entry->kind() === 'box') {
            $box = $cover['items'][$entry->id()] ?? null;
            [$max, $coveredBy] = [$box ? 0 : 1, $box['id'] ?? null];
            if ($box) {
                $notes[] = ['type' => 'covered', 'text' => "Kommt mit „{$box['name']}“ mit."];
            }
            if ($from && $to && ! $box) {
                $check = $this->availability->check($entry->first(), 1, $from, $to);
                $free = $check['blocked'] ? 0 : 1;
                if (! $check['blocked'] && $check['incomplete']) {
                    $notes[] = ['type' => 'partial', 'text' => 'Teilweise verliehen: Nicht alles aus der Box ist in dieser Zeit da.'];
                }
            }
        } elseif ($entry->kind() === 'bulk') {
            $inBoxes = $cover['stock'][$entry->id()] ?? null;
            $max = max(0, $entry->total() - ($inBoxes['quantity'] ?? 0));
            if ($inBoxes) {
                $notes[] = ['type' => 'covered', 'text' => "In „{$inBoxes['name']}“ sind noch {$inBoxes['quantity']} weitere, sie kommen mit der Box."];
            }
            if ($from && $to) {
                $free = max(0, $this->entries->freePieces($entry, $from, $to)['free'] - ($inBoxes['quantity'] ?? 0));
            }
        } else {
            $inBoxes = $entry->pieces()->filter(fn (Item $piece) => isset($cover['items'][$piece->id]));
            $max = $entry->total() - $inBoxes->count();
            if ($inBoxes->isNotEmpty()) {
                $name = $cover['items'][$inBoxes->first()->id]['name'];
                $notes[] = ['type' => 'covered', 'text' => $inBoxes->count() === 1 ? "In „{$name}“ ist noch 1 weiteres, es kommt mit der Box." : "In „{$name}“ sind noch {$inBoxes->count()} weitere, sie kommen mit der Box."];
            }
            if ($from && $to) {
                $free = count(array_filter($this->entries->freePieces($entry, $from, $to)['pieces'], fn (int $id) => ! isset($cover['items'][$id])));
            }
        }

        $quantity = max(1, min($line['quantity'], max(1, $entry->total())));
        if ($free !== null && $quantity > $free) {
            $notes[] = $this->shortNote($free);
        }

        return [
            'id' => $entry->id(),
            'box' => null,
            'asked_ids' => $line['asked_ids'],
            'name' => $entry->name(),
            'kind' => $entry->kind(),
            'unit' => $entry->kind() === 'bulk' ? $entry->first()->unit : null,
            'total' => $entry->total(),
            'free' => $free,
            'max' => $max,
            'quantity' => $quantity,
            'photo' => $this->entries->photoUrl($entry->photo(), thumb: true),
            'gone' => false,
            'covered_by' => $coveredBy,
            'notes' => $notes,
        ];
    }

    /**
     * A line of a part chosen from a box for guests.
     *
     * @param  array{part: array{item: Item, box: CatalogEntry, quantity: int}, box: int, asked_ids: list<int>, quantity: int}  $line
     * @param  array{items: array<int, array{id: int, name: string, number: string}>, stock: array<int, array{id: int, name: string, number: string, quantity: int}>}  $cover
     * @return array<string, mixed>
     */
    private function partLine(array $line, array $cover, ?Carbon $from, ?Carbon $to): array
    {
        ['item' => $item, 'box' => $box, 'quantity' => $total] = $line['part'];
        $boxName = $box->name();
        // the whole box is chosen too (or a box around it): the part comes along
        $coveredBy = isset($cover['items'][$box->id()]) ? $cover['items'][$box->id()]['id'] : null;
        $coveredBy ??= isset($cover['boxes'][$box->id()]) ? $box->id() : ($cover['items'][$item->id]['id'] ?? null);
        $notes = [];
        $free = null;
        if ($coveredBy !== null) {
            $notes[] = ['type' => 'covered', 'text' => 'Kommt mit der Box mit.'];
        } elseif ($from && $to) {
            $check = $this->availability->check($item->loadMissing('condition'), 1, $from, $to);
            $free = $item->isBulk() ? min($total, (int) $check['free']) : ($check['blocked'] ? 0 : 1);
        }

        $quantity = max(1, min($line['quantity'], $total));
        if ($free !== null && $quantity > $free) {
            $notes[] = $this->shortNote($free);
        }

        return [
            'id' => $item->id,
            'box' => $box->id(),
            'asked_ids' => $line['asked_ids'],
            'name' => "{$item->name} (aus „{$boxName}“)",
            'kind' => $item->isBulk() ? 'bulk' : ($item->is_container ? 'box' : 'single'),
            'unit' => $item->isBulk() ? $item->unit : null,
            'total' => $total,
            'free' => $free,
            'max' => $coveredBy !== null ? 0 : $total,
            'quantity' => $quantity,
            'photo' => $this->entries->photoUrl($item->photos()->first(), thumb: true),
            'gone' => false,
            'covered_by' => $coveredBy,
            'notes' => $notes,
        ];
    }

    /**
     * @return array{type: string, text: string}
     */
    private function shortNote(int $free): array
    {
        return ['type' => 'short', 'text' => $free === 0 ? 'In dieser Zeit belegt.' : "In dieser Zeit sind nur {$free} frei."];
    }

    /**
     * Items of one position that is no box.
     *
     * @param  array{items: array<int, array{id: int, name: string, number: string}>, stock: array<int, array{id: int, name: string, number: string, quantity: int}>}  $cover
     * @return array{items: list<array{0: Item, 1: int}>, notes: list<string>}
     */
    private function allocatePosition(CatalogRequest $request, CatalogRequestItem $position, ?CatalogEntry $entry, array $cover): array
    {
        $item = $position->item;
        if ($item === null) {
            return ['items' => [], 'notes' => ["{$position->name}: gibt es nicht mehr."]];
        }
        if ($entry === null) {
            // a part chosen from a box, or no longer released: the item itself, unless an asked
            // box brings it
            if (isset($cover['items'][$item->id])) {
                return ['items' => [], 'notes' => ["{$position->name}: kommt mit {$cover['items'][$item->id]['number']} mit."]];
            }

            return ['items' => [[$item, $item->isBulk() ? $position->quantity : 1]], 'notes' => []];
        }

        $notes = [];
        if ($entry->kind() === 'bulk') {
            if (isset($cover['stock'][$item->id])) {
                $notes[] = "{$position->name}: {$cover['stock'][$item->id]['quantity']} {$item->unit} kommen zusätzlich mit {$cover['stock'][$item->id]['number']} mit.";
            }

            return ['items' => [[$entry->first(), $position->quantity]], 'notes' => $notes];
        }

        $inBoxes = $entry->pieces()->filter(fn (Item $piece) => isset($cover['items'][$piece->id]));
        if ($inBoxes->isNotEmpty()) {
            $notes[] = "{$position->name}: {$inBoxes->count()} Stück kommen zusätzlich mit ".$inBoxes->map(fn (Item $piece) => $cover['items'][$piece->id]['number'])->unique()->implode(', ').' mit.';
        }
        $pieces = $entry->pieces()->reject(fn (Item $piece) => isset($cover['items'][$piece->id]))
            ->sortBy(fn (Item $piece) => [
                $this->availability->check($piece, 1, $request->pickup_at, $request->return_at)['blocked'] ? 1 : 0,
                $piece->container_id === null ? 0 : 1,
                $piece->id,
            ])->values();
        if ($pieces->count() < $position->quantity) {
            $notes[] = "{$position->name}: nur {$pieces->count()} von {$position->quantity} im Verleih.";
        }

        return ['items' => $pieces->take($position->quantity)->map(fn (Item $piece) => [$piece, 1])->values()->all(), 'notes' => $notes];
    }

    /**
     * Lines found by their entries or as parts of a box, two lines of one entry (or one part)
     * merged; lines the portal no longer shows keep their asked id.
     *
     * @param  list<array{id: int, quantity: int, box?: int|null}>  $lines
     * @return list<array{entry: CatalogEntry|null, part: array{item: Item, box: CatalogEntry, quantity: int}|null, box: int|null, asked_ids: list<int>, quantity: int}>
     */
    private function resolve(Portal $portal, array $lines): array
    {
        $resolved = [];
        foreach (array_slice($lines, 0, self::MAX_LINES) as $line) {
            $id = (int) $line['id'];
            $box = isset($line['box']) ? (int) $line['box'] : null;
            $entry = $box === null ? $this->entries->entryWith($portal, $id) : null;
            $part = $box !== null ? $this->entries->partOf($portal, $box, $id) : null;
            $key = match (true) {
                $entry !== null => 'entry:'.$entry->id(),
                $part !== null => "part:{$part['box']->id()}:{$id}",
                default => "gone:{$box}:{$id}",
            };
            if (isset($resolved[$key])) {
                $resolved[$key]['asked_ids'][] = $id;
                $resolved[$key]['quantity'] += max(1, (int) $line['quantity']);

                continue;
            }
            $resolved[$key] = ['entry' => $entry, 'part' => $part, 'box' => $box, 'asked_ids' => [$id], 'quantity' => max(1, (int) $line['quantity'])];
        }

        return array_values($resolved);
    }

    /**
     * What chosen boxes bring along: items in them (boxes in them included) and pieces of bulk
     * items lying in them, each with the id, name and number of the box; "boxes" are the chosen
     * boxes themselves.
     *
     * @param  Collection<int, Item>  $boxes
     * @return array{items: array<int, array{id: int, name: string, number: string}>, stock: array<int, array{id: int, name: string, number: string, quantity: int}>, boxes: array<int, true>}
     */
    private function coverage(Collection $boxes): array
    {
        $cover = ['items' => [], 'stock' => [], 'boxes' => []];
        foreach ($boxes as $box) {
            $cover['boxes'][$box->id] = true;
            $of = ['id' => $box->id, 'name' => $box->name, 'number' => "{$box->number} {$box->name}"];
            $contents = $this->availability->contentsOf($box);
            foreach ($contents as $id) {
                $cover['items'][$id] ??= $of;
            }
            $containers = [$box->id, ...Item::whereIn('id', $contents)->where('is_container', true)->pluck('id')->all()];
            foreach (ItemStock::whereIn('container_id', $containers)->where('quantity', '>', 0)->get(['item_id', 'quantity']) as $row) {
                $cover['stock'][$row->item_id] ??= [...$of, 'quantity' => 0];
                $cover['stock'][$row->item_id]['quantity'] += (int) $row->quantity;
            }
        }

        return $cover;
    }
}
