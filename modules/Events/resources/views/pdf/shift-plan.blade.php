{{--
    Shift plan of an event as pdf (Modules\Events\Http\ShiftPlanController::pdf): one landscape page per
    day, a row per slot of the grid, a column per name of the shifts and the floaters on the right. A
    shift stands in the row where it begins, with its exact time; the rows it runs through are shaded.
--}}
@php
    use Modules\Events\Models\Shift;
    $floaterColumn = \Modules\Events\Models\ShiftPlan::FLOATER_COLUMN;
@endphp
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <title>Schichtplan {{ $event->name }}</title>
    <style>
        @page { margin: 12mm 12mm 14mm 12mm; }
        body { margin: 0; font-family: DejaVu Sans, sans-serif; font-size: 7.5pt; color: #111; }
        h1 { font-size: 13pt; margin: 0 0 1mm 0; }
        .muted { color: #555; }
        .day { page-break-after: always; }
        .day:last-child { page-break-after: auto; }
        table.grid { width: 100%; border-collapse: collapse; table-layout: fixed; margin-top: 3mm; }
        table.grid th { font-size: 7pt; text-align: left; border-bottom: 0.8pt solid #555; padding: 1mm; }
        table.grid td { border-bottom: 0.3pt solid #ccc; border-left: 0.3pt solid #ddd; padding: 0.8mm 1mm; vertical-align: top; height: 5mm; }
        table.grid td.time { width: 14mm; border-left: none; color: #555; white-space: nowrap; }
        td.busy { background: #f1f1f1; }
        .shift { font-weight: bold; }
        .meta { font-weight: normal; color: #444; }
        .logo { height: 10mm; float: right; }
    </style>
</head>
<body>
@foreach ($plan->days as $day)
    @php
        $shifts = $day->shifts;
        $keys = [...$columns, ...($shifts->contains('is_floater', true) ? [$floaterColumn] : [])];
        $columnOf = fn (Shift $shift) => $shift->is_floater ? $floaterColumn : $shift->name;
    @endphp
    <div class="day">
        @if ($logo)<img class="logo" src="{{ $logo }}" alt="">@endif
        <h1>Schichtplan {{ $event->name }}</h1>
        <div class="muted">{{ $day->date->locale('de')->isoFormat('dddd, D. MMMM YYYY') }} · {{ Shift::clock($day->starts_minute) }} bis {{ Shift::clock($day->ends_minute) }} · Stand {{ now()->format('d.m.Y H:i') }}</div>
        @if ($shifts->isEmpty())
            <p>An diesem Tag gibt es keine Schichten.</p>
        @else
            <table class="grid">
                <thead>
                    <tr>
                        <th class="time">Zeit</th>
                        @foreach ($keys as $key)
                            <th>{{ $key === $floaterColumn ? 'Springer' : $key }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($day->slots($plan->slot_minutes) as $slot)
                        <tr>
                            <td class="time">{{ Shift::clock($slot['start']) }}</td>
                            @foreach ($keys as $key)
                                @php
                                    $inColumn = $shifts->filter(fn (Shift $shift) => $columnOf($shift) === $key);
                                    $starting = $inColumn->filter(fn (Shift $shift) => $shift->starts_minute >= $slot['start'] && $shift->starts_minute < $slot['end']);
                                    $running = $inColumn->contains(fn (Shift $shift) => $shift->starts_minute < $slot['end'] && $shift->ends_minute > $slot['start']);
                                @endphp
                                <td class="{{ $running ? 'busy' : '' }}">
                                    @foreach ($starting as $shift)
                                        <div class="shift">{{ $shift->is_floater ? $shift->name.' ' : '' }}{{ $shift->timeLabel() }}
                                            <span class="meta">· {{ $shift->capacity }} {{ $shift->capacity === 1 ? 'Person' : 'Personen' }}@if ($shift->optional_capacity) + {{ $shift->optional_capacity }} Verstärkung @endif @if ($shift->place) · {{ $shift->place }} @endif</span>
                                        </div>
                                    @endforeach
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endforeach
</body>
</html>
