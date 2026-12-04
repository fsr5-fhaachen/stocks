<?php

namespace Modules\Catalog\Support;

use App\Models\Item;
use App\Models\ItemStock;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Loans\Enums\LoanStatus;
use Modules\Loans\Models\LoanItem;
use Modules\Loans\Support\Availability;

/**
 * Taken times of a catalog entry for the bars on its page: from confirmed and issued loans (drafts
 * reserve nothing), a box that is out takes what lies in it (also pieces of a bulk item), an
 * overdue loan holds until now plus the buffer. A box of which something is out stays free. Only times and quantities leave the server, never loans, names or numbers.
 */
class AvailabilityBars
{
    public function __construct(private readonly Availability $availability, private readonly Settings $settings) {}

    /**
     * Times in which something of the entry is taken, cut to the asked time.
     *
     * @return list<array{from: string, to: string, taken: int, total: int}>
     */
    public function of(CatalogEntry $entry, Carbon $from, Carbon $to): array
    {
        $pieces = $entry->pieces();
        $isBulk = $entry->kind() === 'bulk';
        $boxesAround = $this->availability->boxesAroundAll($pieces);
        // pieces of a bulk item in boxes go with a booked box: stock => boxes it lies in
        $stocks = $isBulk ? $this->stocksInBoxes($entry->first()) : collect();
        $stockBoxes = $stocks->flatMap(fn (array $stock) => $stock['boxes'])->unique()->values()->all();
        $ids = $pieces->pluck('id')->merge(collect($boxesAround)->flatten())->merge($stockBoxes)->unique()->values();
        $buffer = (int) $this->settings->get('loans.buffer_hours', 0);

        $rows = LoanItem::query()->select('loan_items.*')
            ->join('loans', 'loans.id', '=', 'loan_items.loan_id')
            ->whereIn('loans.status', LoanStatus::reserving())
            ->whereNull('loan_items.returned_at')
            ->whereIn('loan_items.item_id', $ids)
            ->where('loans.pickup_at', '<', $to->copy()->addHours($buffer))
            ->where(fn (Builder $query) => $query->where('loans.return_at', '>', $from->copy()->subHours($buffer))
                ->orWhere(fn (Builder $query) => $query->where('loans.status', LoanStatus::Issued)->where('loans.return_at', '<', now())->whereNotNull('loan_items.issued_at')))
            ->with('loan')
            ->get();
        // a loan with rows of the bulk item itself (contents of its box after "Vorbereiten") counts those
        $ownRows = $isBulk ? LoanItem::where('item_id', $pieces->first()->id)->whereIn('loan_id', $rows->pluck('loan_id')->unique())->pluck('loan_id')->unique()->all() : [];

        // what each row takes: pieces (directly or through a box around them), or a bulk quantity
        $intervals = $rows->map(function (LoanItem $row) use ($pieces, $boxesAround, $isBulk, $buffer, $stocks, $ownRows) {
            $loan = $row->loan;
            $overdue = $loan->status === LoanStatus::Issued && $loan->return_at->isPast() && $row->issued_at !== null;
            $taken = match (true) {
                $isBulk && $row->item_id === $pieces->first()->id => (int) $row->quantity,
                $isBulk => in_array($row->loan_id, $ownRows, true) ? 0 : (int) $stocks->filter(fn (array $stock) => in_array($row->item_id, $stock['boxes'], true))->sum('quantity'),
                default => $pieces->filter(fn (Item $piece) => $piece->id === $row->item_id || in_array($row->item_id, $boxesAround[$piece->id] ?? [], true))->pluck('id')->all(),
            };

            // the buffer between two loans is taken too, as in Availability
            return ['from' => $loan->pickup_at->copy()->subHours($buffer), 'to' => $overdue ? now()->addHours($buffer) : $loan->return_at->copy()->addHours($buffer), 'taken' => $taken];
        })->filter(fn (array $interval) => $interval['taken'] !== 0 && $interval['taken'] !== [])->values();

        $total = $entry->total();
        $points = $intervals->flatMap(fn (array $interval) => [$interval['from']->copy()->max($from), $interval['to']->copy()->min($to)])
            ->push($from, $to)->map(fn (Carbon $time) => $time->getTimestamp())
            ->filter(fn (int $time) => $time >= $from->getTimestamp() && $time <= $to->getTimestamp())->unique()->sort()->values();

        $bars = [];
        for ($index = 0; $index < $points->count() - 1; $index++) {
            [$start, $end] = [$points[$index], $points[$index + 1]];
            $active = $intervals->filter(fn (array $interval) => $interval['from']->getTimestamp() < $end && $interval['to']->getTimestamp() > $start);
            $taken = $isBulk
                ? (int) $active->sum('taken')
                : $active->flatMap(fn (array $interval) => $interval['taken'])->unique()->count();
            if ($taken === 0) {
                continue;
            }
            $last = array_key_last($bars);
            if ($last !== null && $bars[$last]['end'] === $start && $bars[$last]['taken'] === min($taken, $total)) {
                $bars[$last]['end'] = $end;
            } else {
                $bars[] = ['start' => $start, 'end' => $end, 'taken' => min($taken, $total)];
            }
        }

        return array_map(fn (array $bar) => [
            'from' => Carbon::createFromTimestamp($bar['start'], config('app.timezone'))->toIso8601String(),
            'to' => Carbon::createFromTimestamp($bar['end'], config('app.timezone'))->toIso8601String(),
            'taken' => $bar['taken'],
            'total' => $total,
        ], $bars);
    }

    /**
     * Stock of a bulk item lying in boxes, each with the box and the boxes around it.
     *
     * @return Collection<int, array{quantity: int, boxes: list<int>}>
     */
    private function stocksInBoxes(Item $item): Collection
    {
        $stocks = ItemStock::where('item_id', $item->id)->whereNotNull('container_id')->where('quantity', '>', 0)->get(['container_id', 'quantity']);
        if ($stocks->isEmpty()) {
            return collect();
        }
        $around = $this->availability->boxesAroundAll(Item::whereIn('id', $stocks->pluck('container_id')->unique())->get(['id', 'container_id']));

        return $stocks->map(fn (ItemStock $stock) => ['quantity' => (int) $stock->quantity, 'boxes' => [$stock->container_id, ...($around[$stock->container_id] ?? [])]])->values();
    }
}
