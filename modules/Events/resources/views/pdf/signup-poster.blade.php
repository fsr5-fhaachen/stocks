{{--
    Poster of the signup link of a shift plan (Modules\Events\Http\HelperController::poster): one A4 page
    with name and time of the event, the welcome text and the code of the link.
--}}
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <title>Aushang {{ $event->name }}</title>
    <style>
        @page { margin: 20mm; }
        body { margin: 0; font-family: DejaVu Sans, sans-serif; color: #111; text-align: center; }
        h1 { font-size: 26pt; margin: 18mm 0 4mm 0; }
        .when { font-size: 13pt; color: #444; }
        .intro { font-size: 13pt; margin: 10mm 10mm 0 10mm; white-space: pre-line; }
        .qr { width: 110mm; height: 110mm; margin-top: 12mm; }
        .url { font-family: DejaVu Sans Mono, monospace; font-size: 8pt; color: #555; margin-top: 4mm; word-break: break-all; }
        .call { font-size: 16pt; font-weight: bold; margin-top: 8mm; }
        .logo { height: 16mm; }
    </style>
</head>
<body>
    @if ($logo)<img class="logo" src="{{ $logo }}" alt="">@endif
    <h1>{{ $event->name }}</h1>
    <div class="when">{{ $event->starts_at->format('d.m.Y') }}@if (! $event->starts_at->isSameDay($event->ends_at)) bis {{ $event->ends_at->format('d.m.Y') }}@endif{{ $event->place ? ' · '.$event->place : '' }}</div>
    <div class="call">Hilf mit! Trag dich für Schichten ein.</div>
    @if ($plan->intro)<div class="intro">{{ $plan->intro }}</div>@endif
    <img class="qr" src="{{ $qr }}" alt="">
    <div class="url">{{ $url }}</div>
</body>
</html>
