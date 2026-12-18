{{--
    Shift plan of an event as pdf (Modules\Events\Http\ShiftPlanController::pdf), laid out like the
    calendar of the tab by Modules\Events\Support\ShiftPlanPrint: one landscape page per day, the
    window scaled to the height of the page, blocks placed by their time. Columns that do not fit
    side by side go on further pages ("Teil 1 von 2"), each with the time axis again.
--}}
@php
    use Modules\Events\Models\Shift;
    use Modules\Events\Support\ShiftPlanPrint;
    $gridHeight = ShiftPlanPrint::GRID_HEIGHT;
@endphp
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <title>Schichtplan {{ $event->name }}</title>
    <style>
        @page { margin: 10mm 12mm 10mm 12mm; }
        body { margin: 0; font-family: DejaVu Sans, sans-serif; font-size: 6.5pt; color: #111; }
        h1 { font-size: 13pt; margin: 0 0 1mm 0; }
        .muted { color: #555; font-size: 7.5pt; }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }
        .logo { height: 10mm; float: right; }
        .heads { position: relative; height: 6mm; margin-top: 3mm; border-bottom: 0.8pt solid #555; }
        .head { position: absolute; top: 0; height: 6mm; padding: 1.4mm 1mm 0 1mm; font-size: 7.5pt; font-weight: bold; overflow: hidden; white-space: nowrap; }
        .grid { position: relative; }
        .line { position: absolute; left: 0; right: 0; height: 0; border-top: 0.3pt solid #ddd; }
        .label { position: absolute; left: 0; width: 11mm; text-align: right; color: #555; font-size: 6.5pt; }
        .col { position: absolute; top: 0; border-left: 0.5pt solid #bbb; }
        .block { position: absolute; overflow: hidden; background: #f3f4f6; border: 0.4pt solid #9ca3af; border-radius: 0.8mm; padding: 0.3mm 0.8mm; line-height: {{ ShiftPlanPrint::LINE_HEIGHT }}mm; }
        .block b { font-weight: bold; }
        .meta { color: #444; white-space: nowrap; }
    </style>
</head>
<body>
@foreach ($pages as $page)
    @php($day = $page['day'])
    <div class="page">
        @if ($logo)<img class="logo" src="{{ $logo }}" alt="">@endif
        <h1>Schichtplan {{ $event->name }}</h1>
        <div class="muted">{{ $day->date->locale('de')->isoFormat('dddd, D. MMMM YYYY') }} · {{ Shift::clock($day->starts_minute) }} bis {{ Shift::clock($day->ends_minute) }}@if ($page['parts'] > 1) · Teil {{ $page['part'] }} von {{ $page['parts'] }}@endif · Stand {{ now()->format('d.m.Y H:i') }}</div>
        @if ($page['columns'] === [])
            <p>An diesem Tag gibt es keine Schichten.</p>
        @else
            <div class="heads">
                @foreach ($page['columns'] as $index => $column)
                    <div class="head" style="left: {{ 14 + $index * $page['columnWidth'] }}mm; width: {{ $page['columnWidth'] - 2 }}mm;">{{ $column['title'] }}</div>
                @endforeach
            </div>
            <div class="grid" style="height: {{ $gridHeight }}mm;">
                @foreach ($page['lines'] as $top)
                    <div class="line" style="top: {{ $top }}mm;"></div>
                @endforeach
                @foreach ($page['labels'] as $label)
                    <div class="label" style="top: {{ max(0, $label['top'] - 1.2) }}mm;">{{ $label['text'] }}</div>
                @endforeach
                @foreach ($page['columns'] as $index => $column)
                    <div class="col" style="left: {{ 14 + $index * $page['columnWidth'] }}mm; width: {{ $page['columnWidth'] }}mm; height: {{ $gridHeight }}mm;">
                        @foreach ($column['blocks'] as $block)
                            @php($shift = $block['shift'])
                            @php($people = $shift->capacity.' '.($shift->capacity === 1 ? 'Person' : 'Personen').($shift->optional_capacity ? ' + '.$shift->optional_capacity.' Verst.' : ''))
                            <div class="block" style="top: {{ $block['top'] }}mm; left: {{ $block['left'] }}mm; width: {{ $block['width'] - 1.6 }}mm; height: {{ $block['height'] - 0.6 }}mm;">
                                @if ($block['lines'] === 1)
                                    <div class="meta"><b>{{ $shift->name }}</b> {{ $shift->timeLabel() }}</div>
                                @else
                                    <div><b>{{ $shift->name }}</b></div>
                                    <div class="meta">{{ $shift->timeLabel() }}</div>
                                    @if ($block['lines'] >= 3)<div class="meta">{{ $people }}</div>@endif
                                    @if ($block['lines'] >= 4 && $shift->place)<div class="meta">{{ $shift->place }}</div>@endif
                                    @if ($block['lines'] >= 5 && $shift->description)<div class="meta">{{ $shift->description }}</div>@endif
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endforeach
            </div>
        @endif
    </div>
@endforeach
</body>
</html>
