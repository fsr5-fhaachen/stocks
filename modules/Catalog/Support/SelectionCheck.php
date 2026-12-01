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
 * along, a chosen box or part inside another chosen box is shown under it. The quantity of a line
 * of an entry always comes on top of what chosen boxes and parts bring of it (decision of Maurice):
 * the cart shows the sum and how it is split ("Insgesamt 17: 12 aus „Partybox“, 5 einzeln."). A
 * box of which something is lent elsewhere stays free, with a note. Accepting books boxes first,
 * then parts, then entries, and never books a piece twice.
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
     * a fresh preview, the chosen box a line comes with ("covered_by"), what chosen boxes and parts
     * bring of an entry ("from_boxes", the quantity "loose" comes on top) and notes. Never numbers, places or loans;
     * boxes are named only if they are entries of the portal or parts were chosen from them.
     *
     * @param  list<array{id: int, quantity: int, box?: int|null}>  $lines
     * @return list<array{id: int, box: int|null, asked_ids: list<int>, name: string|null, kind: string|null, unit: string|null, total: int, free: int|null, max: int, quantity: int, photo: string|null, gone: bool, covered_by: int|null, from_boxes: list<array{id: int, name: string, quantity: int}>, loose: int, notes: list<array{type: string, text: string}>}>
     */
    public function check(Portal $portal, array $lines, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $resolved = $this->resolve($portal, $lines);
        // chosen boxes, also a box chosen as a part of a box
        $boxes = collect($resolved)->map(fn (array $line) => match (true) {
            $line['entry']?->kind() === 'box' => $line['entry']->first(),
            $line['part'] !== null && $line['part']['item']->is_container => $line['part']['item'],
            default => null,
        })->filter();
        $cover = $this->coverage($boxes);
        foreach ($resolved as $line) {
            $part = $line['part'];
            if ($part !== null && ! $part['item']->is_container && $this->partCoveredBy($part, $cover) === null) {
                $cover['parts'][$part['item']->id][] = [
                    'id' => $part['box']->id(), 'name' => $part['box']->name(), 'number' => "„{$part['item']->name} (aus „{$part['box']->name()}“)“",
                    'quantity' => $part['item']->isBulk() ? max(1, min($line['quantity'], $part['quantity'])) : 1,
                ];
            }
        }

        return array_map(fn (array $line) => $line['entry'] ? $this->entryLine($line, $cover, $from, $to) : ($line['part'] ? $this->partLine($line, $cover, $from, $to) : [
            'id' => $line['asked_ids'][0], 'box' => $line['box'], 'asked_ids' => $line['asked_ids'], 'name' => null, 'kind' => null, 'unit' => null,
            'total' => 0, 'free' => null, 'max' => 0, 'quantity' => $line['quantity'], 'photo' => null, 'gone' => true, 'covered_by' => null,
            'from_boxes' => [], 'loose' => $line['quantity'],
            'notes' => [['type' => 'gone', 'text' => 'Nicht mehr im Verleih. Entferne die Zeile.']],
        ]), $resolved);
    }

    /**
     * What accepting a request books per position: boxes first (a box inside another asked box
     * comes along), then parts of boxes, then entries: what the boxes and parts bring of an entry
     * counts towards its quantity, the rest is booked (pieces free and loose first, then free ones
     * in a box, then taken ones). "notes" are what cannot be booked, "info" how a position is
     * split or that it comes along; both are for the members and may name numbers.
     *
     * @return array<int, array{items: list<array{0: Item, 1: int}>, notes: list<string>, info: list<string>}> by position id, boxes first
     */
    public function allocate(CatalogRequest $request): array
    {
        $positions = $request->items()->with('item')->orderBy('id')->get();
        // a part chosen from a box is stored with "(aus „Box“)" in its name, even if it is an entry too
        $entries = $positions->mapWithKeys(fn (CatalogRequestItem $position) => [$position->id => $position->item && ! preg_match('/ \(aus „[^“]*“\)$/u', $position->name) ? $this->entries->entryWith($request->portal, $position->item->id) : null]);
        $isBox = fn (CatalogRequestItem $position) => $position->item !== null && ($entries[$position->id]?->kind() === 'box' || ($entries[$position->id] === null && $position->item->is_container));
        $boxOf = fn (CatalogRequestItem $position) => $entries[$position->id]?->first() ?? $position->item;

        $boxes = $positions->filter($isBox)->map($boxOf);
        $result = [];
        $booked = collect();
        foreach ($positions->filter($isBox) as $position) {
            $box = $boxOf($position);
            $outer = $boxes->first(fn (Item $other) => $other->id !== $box->id && $box->isInside($other));
            $result[$position->id] = $outer
                ? ['items' => [], 'notes' => [], 'info' => ["{$position->name}: kommt mit {$outer->number} {$outer->name} mit."]]
                : ['items' => [[$box, 1]], 'notes' => [], 'info' => []];
            if (! $outer) {
                $booked->push($box);
            }
        }
        $cover = $this->coverage($booked);

        // parts of boxes, then entries (they count what boxes and parts bring)
        [$parts, $rest] = $positions->reject($isBox)->partition(fn (CatalogRequestItem $position) => $position->item !== null && $entries[$position->id] === null);
        $partItems = [];
        foreach ($parts as $position) {
            $result[$position->id] = $this->allocatePosition($request, $position, null, $cover, []);
            if ($result[$position->id]['items'] !== []) {
                $item = $position->item;
                $partItems[] = $item->id;
                $cover['parts'][$item->id][] = ['id' => -$position->id, 'name' => $position->name, 'number' => "„{$position->name}“", 'quantity' => $item->isBulk() ? $position->quantity : 1];
            }
        }
        foreach ($rest as $position) {
            $result[$position->id] = $this->allocatePosition($request, $position, $entries[$position->id], $cover, $partItems);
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
        }

        // the quantity comes on top of what chosen boxes and parts bring of the entry
        $brought = $entry->kind() === 'box' ? [] : $this->brought($cover, $entry);
        $bringing = array_sum(array_column($brought, 'quantity'));
        if ($entry->kind() !== 'box') {
            $max = max(0, $entry->total() - $bringing);
            if ($from && $to) {
                $freePieces = $this->entries->freePieces($entry, $from, $to);
                $free = $entry->kind() === 'bulk'
                    ? max(0, $freePieces['free'] - $bringing)
                    : count(array_filter($freePieces['pieces'], fn (int $id) => ! isset($cover['items'][$id]) && ! isset($cover['parts'][$id])));
            }
        }

        $quantity = max(1, min($line['quantity'], max(1, $max)));
        if ($brought !== []) {
            $notes[] = ['type' => 'covered', 'text' => $this->splitText($brought, $quantity, 'name')];
        }
        if ($entry->kind() !== 'box' && $max === 0) {
            $notes[] = ['type' => 'short', 'text' => 'Mehr gibt es nicht: alle kommen schon mit der Box mit.'];
        } elseif ($free !== null && $quantity > $free) {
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
            'from_boxes' => array_map(fn (array $of) => ['id' => $of['id'], 'name' => $of['name'], 'quantity' => $of['quantity']], $brought),
            'loose' => $quantity,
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
        $coveredBy = $this->partCoveredBy($line['part'], $cover);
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
            'from_boxes' => [],
            'loose' => $quantity,
            'notes' => $notes,
        ];
    }

    /**
     * The chosen box a part comes with: its own box chosen whole, or a chosen box around it.
     *
     * @param  array{item: Item, box: CatalogEntry, quantity: int}  $part
     * @param  array{items: array<int, array{id: int, name: string, number: string}>, boxes: array<int, true>}  $cover
     */
    private function partCoveredBy(array $part, array $cover): ?int
    {
        ['item' => $item, 'box' => $box] = $part;
        if (isset($cover['items'][$box->id()])) {
            return $cover['items'][$box->id()]['id'];
        }

        return isset($cover['boxes'][$box->id()]) ? $box->id() : ($cover['items'][$item->id]['id'] ?? null);
    }

    /**
     * What chosen boxes and parts bring of an entry, by box (or part).
     *
     * @param  array{items: array<int, array{id: int, name: string, number: string}>, stock: array<int, list<array{id: int, name: string, number: string, quantity: int}>>, parts: array<int, list<array{id: int, name: string, number: string, quantity: int}>>}  $cover
     * @return list<array{id: int, name: string, number: string, quantity: int}>
     */
    private function brought(array $cover, CatalogEntry $entry): array
    {
        $by = [];
        $add = function (array $of, int $quantity) use (&$by): void {
            $by[$of['id']] ??= ['id' => $of['id'], 'name' => $of['name'], 'number' => $of['number'], 'quantity' => 0];
            $by[$of['id']]['quantity'] += $quantity;
        };
        if ($entry->kind() === 'bulk') {
            foreach ([...$cover['stock'][$entry->first()->id] ?? [], ...$cover['parts'][$entry->first()->id] ?? []] as $of) {
                $add($of, $of['quantity']);
            }
        } else {
            foreach ($entry->pieces() as $piece) {
                if (isset($cover['items'][$piece->id])) {
                    $add($cover['items'][$piece->id], 1);
                }
                foreach ($cover['parts'][$piece->id] ?? [] as $of) {
                    $add($of, 1);
                }
            }
        }

        return array_values($by);
    }

    /**
     * The sum and how it is split: "Insgesamt 17: 12 aus „Partybox“, 5 einzeln." Guests see names,
     * members numbers ($label "number").
     *
     * @param  list<array{id: int, name: string, number: string, quantity: int}>  $brought
     */
    private function splitText(array $brought, int $loose, string $label): string
    {
        $sum = array_sum(array_column($brought, 'quantity'));
        $named = fn (array $of) => $label === 'name' ? "„{$of['name']}“" : $of['number'];
        $from = count($brought) <= 2
            ? array_map(fn (array $of) => "{$of['quantity']} aus {$named($of)}", $brought)
            : ["{$sum} aus ".count($brought).' Boxen'];

        return 'Insgesamt '.($sum + $loose).': '.implode(', ', [...$from, "{$loose} einzeln"]).'.';
    }

    /**
     * @return array{type: string, text: string}
     */
    private function shortNote(int $free): array
    {
        return ['type' => 'short', 'text' => $free === 0 ? 'In dieser Zeit belegt.' : "In dieser Zeit sind nur {$free} frei."];
    }

    /**
     * Items of one position that is no box: what boxes and parts bring counts towards an entry.
     *
     * @param  array{items: array<int, array{id: int, name: string, number: string}>, stock: array<int, list<array{id: int, name: string, number: string, quantity: int}>>, parts: array<int, list<array{id: int, name: string, number: string, quantity: int}>>}  $cover
     * @param  list<int>  $partItems  items already booked as parts
     * @return array{items: list<array{0: Item, 1: int}>, notes: list<string>, info: list<string>}
     */
    private function allocatePosition(CatalogRequest $request, CatalogRequestItem $position, ?CatalogEntry $entry, array $cover, array $partItems): array
    {
        $item = $position->item;
        if ($item === null) {
            return ['items' => [], 'notes' => ["{$position->name}: gibt es nicht mehr."], 'info' => []];
        }
        if ($entry === null) {
            // a part chosen from a box, or no longer released: the item itself, unless an asked
            // box brings it
            if (isset($cover['items'][$item->id])) {
                return ['items' => [], 'notes' => [], 'info' => ["{$position->name}: kommt mit {$cover['items'][$item->id]['number']} mit."]];
            }

            return ['items' => [[$item, $item->isBulk() ? $position->quantity : 1]], 'notes' => [], 'info' => []];
        }

        // the quantity comes on top of what boxes and parts bring
        $brought = $this->brought($cover, $entry);
        $needed = $position->quantity;
        $info = $brought === [] ? [] : ["{$position->name}: ".$this->splitText($brought, $needed, 'number')];
        if ($entry->kind() === 'bulk') {
            return ['items' => [[$entry->first(), $needed]], 'notes' => [], 'info' => $info];
        }

        $notes = [];
        $pieces = $entry->pieces()->reject(fn (Item $piece) => isset($cover['items'][$piece->id]) || in_array($piece->id, $partItems, true))
            ->sortBy(fn (Item $piece) => [
                $this->availability->check($piece, 1, $request->pickup_at, $request->return_at)['blocked'] ? 1 : 0,
                $piece->container_id === null ? 0 : 1,
                $piece->id,
            ])->values();
        if ($pieces->count() < $needed) {
            $notes[] = "{$position->name}: nur {$pieces->count()} von {$needed} im Verleih.";
        }

        return ['items' => $pieces->take($needed)->map(fn (Item $piece) => [$piece, 1])->values()->all(), 'notes' => $notes, 'info' => $info];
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
     * items lying in them (per box), each with the id, name and number of the outermost chosen box;
     * "boxes" are the chosen boxes themselves, "parts" what single parts of boxes bring (filled by
     * the caller). A chosen box inside another chosen one counts only through the outer one.
     *
     * @param  Collection<int, Item>  $boxes
     * @return array{items: array<int, array{id: int, name: string, number: string}>, stock: array<int, list<array{id: int, name: string, number: string, quantity: int}>>, boxes: array<int, true>, parts: array<int, list<array{id: int, name: string, number: string, quantity: int}>>}
     */
    private function coverage(Collection $boxes): array
    {
        $cover = ['items' => [], 'stock' => [], 'boxes' => [], 'parts' => []];
        $boxes = $boxes->unique('id');
        foreach ($boxes as $box) {
            $cover['boxes'][$box->id] = true;
        }
        $outer = $boxes->reject(fn (Item $box) => $boxes->contains(fn (Item $other) => $other->id !== $box->id && $box->isInside($other)));
        foreach ($outer as $box) {
            $of = ['id' => $box->id, 'name' => $box->name, 'number' => "{$box->number} {$box->name}"];
            $contents = $this->availability->contentsOf($box);
            foreach ($contents as $id) {
                $cover['items'][$id] ??= $of;
            }
            $containers = [$box->id, ...Item::whereIn('id', $contents)->where('is_container', true)->pluck('id')->all()];
            foreach (ItemStock::whereIn('container_id', $containers)->where('quantity', '>', 0)->get(['item_id', 'quantity']) as $row) {
                $cover['stock'][$row->item_id][$box->id] ??= [...$of, 'quantity' => 0];
                $cover['stock'][$row->item_id][$box->id]['quantity'] += (int) $row->quantity;
            }
        }
        $cover['stock'] = array_map(array_values(...), $cover['stock']);

        return $cover;
    }
}
