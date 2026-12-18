<?php

namespace Modules\Events\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Events\Models\Event;
use Modules\Events\Support\EventExtensions;

/**
 * Events: list, page with tabs (the overview of this module and tabs of other modules), create,
 * change and delete.
 */
class EventController extends Controller
{
    public function __construct(private readonly EventExtensions $extensions) {}

    /**
     * Display the events, coming ones first.
     */
    public function index(Request $request): Response
    {
        $past = $request->boolean('past');
        $events = Event::with('responsibleUser')
            ->when($past, fn ($query) => $query->where('ends_at', '<', now())->orderByDesc('starts_at'), fn ($query) => $query->where('ends_at', '>=', now())->orderBy('starts_at'))
            ->limit(200)->get();
        $badges = $this->extensions->badges($events, $request->user());

        return Inertia::render('Events::Events/Index', [
            'events' => $events->map(fn (Event $event) => [...$this->summary($event), 'badges' => $badges[$event->id] ?? []]),
            'past' => $past,
            'members' => $this->members(),
        ]);
    }

    /**
     * Display an event with one of its tabs; every tab has its own address, only the overview is
     * drawn here, the tabs of other modules load their data themselves.
     */
    public function show(Request $request, Event $event, string $tab = 'overview'): Response
    {
        $user = $request->user();
        $tabs = $this->extensions->tabsFor($user);
        abort_unless($tab === 'overview' || in_array($tab, array_column($tabs, 'key'), true), 404);
        $event->load('responsibleUser', 'organizers', 'creator');
        $canUpdate = $user->can('update', $event);

        return Inertia::render('Events::Events/Show', [
            'event' => [
                ...$this->summary($event),
                'notes' => $event->notes,
                'responsible_user_id' => $event->responsible_user_id,
                'organizer_ids' => $event->organizers->pluck('id')->all(),
                'organizers' => $event->organizers->map(fn (User $member) => ['id' => $member->id, 'name' => $member->name])->values(),
                'creator' => $event->creator?->name,
                'can_update' => $canUpdate,
                'delete_blocked' => $canUpdate ? $this->extensions->blocksDeletion($event) : null,
            ],
            'tabs' => $tabs,
            'tab' => $tab,
            'facts' => $tab === 'overview' ? $this->extensions->facts($event, $user) : [],
            'members' => $canUpdate ? $this->members() : [],
        ]);
    }

    /**
     * Create an event. Asked for JSON (the form of a loan creates events on the fly), the answer
     * is the event as an option of a select field.
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $this->validated($request);
        $event = DB::transaction(function () use ($request, $validated) {
            $event = new Event(collect($validated)->except('organizer_ids')->all());
            $event->responsible_user_id ??= $request->user()->id;
            $event->created_by = $request->user()->id;
            $event->save();
            $event->organizers()->sync($validated['organizer_ids'] ?? []);

            return $event;
        });

        if ($request->wantsJson()) {
            return response()->json($event->option(), 201);
        }

        return to_route('events.show', $event)->with('success', "{$event->name} wurde angelegt.");
    }

    /**
     * Change an event.
     */
    public function update(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('update', $event);
        $validated = $this->validated($request);
        DB::transaction(function () use ($event, $validated, $request) {
            $event->update(collect($validated)->except('organizer_ids')->all());
            // only a form that sends the team changes it
            if ($request->has('organizer_ids')) {
                $event->organizers()->sync($validated['organizer_ids'] ?? []);
            }
        });

        return back()->with('success', "{$event->name} wurde gespeichert.");
    }

    /**
     * Delete an event nothing hangs on.
     */
    public function destroy(Event $event): RedirectResponse
    {
        Gate::authorize('delete', $event);
        if ($reason = $this->extensions->blocksDeletion($event)) {
            throw ValidationException::withMessages(['event' => $reason]);
        }
        $event->delete();

        return to_route('events.index')->with('success', "{$event->name} wurde gelöscht.");
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Event $event): array
    {
        return [
            ...$event->only(['id', 'name', 'place']),
            'starts_at' => $event->starts_at->toIso8601String(),
            'ends_at' => $event->ends_at->toIso8601String(),
            'responsible' => $event->responsibleUser?->name,
        ];
    }

    /**
     * Active members for the fields "Verantwortlich" and "Orga-Team".
     *
     * @return list<array{value: int, label: string}>
     */
    private function members(): array
    {
        return User::where('is_disabled', false)->orderBy('firstname')->orderBy('lastname')->get()
            ->map(fn (User $user) => ['value' => $user->id, 'label' => $user->name])->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $member = Rule::exists('users', 'id')->where('is_disabled', false);

        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'place' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'responsible_user_id' => ['nullable', 'integer', $member],
            'organizer_ids' => ['nullable', 'array', 'max:30'],
            'organizer_ids.*' => ['integer', 'distinct', $member],
        ]);
    }
}
