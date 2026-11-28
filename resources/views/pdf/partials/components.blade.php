{{--
    Components ("Bestandteile") of an item below its name, to tick (needs the styles .parts and .check).
    At a set (bulk item) the list is one set, it is only shown, not ticked.
--}}
@if ($item->components->isNotEmpty())
    <ul class="parts">
        @foreach ($item->components as $component)
            <li>@unless ($item->kind->value === 'bulk')<span class="check"></span>@endunless{{ $component->quantity }} × {{ $component->name }}</li>
        @endforeach
        @if ($item->kind->value === 'bulk')
            <li class="muted">je Set</li>
        @endif
    </ul>
@endif
