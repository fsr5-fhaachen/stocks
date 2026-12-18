<?php

namespace Modules\Events\Http;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Modules\Events\Actions\AssignHelper;
use Modules\Events\Actions\AssignShifts;
use Modules\Events\Actions\PublishPlan;
use Modules\Events\Actions\UnassignHelper;
use Modules\Events\Models\Event;
use Modules\Events\Models\Shift;
use Modules\Events\Models\ShiftAssignment;
use Modules\Events\Models\ShiftPlan;
use Modules\Events\Support\AssignmentData;

/**
 * Mode "Einteilen" of the tab "Schichtplan": draw, assign by hand, take out, publish and withdraw.
 * Every change answers with the whole state again (AssignmentData).
 */
class AssignmentController extends Controller
{
    public function __construct(private readonly AssignmentData $data) {}

    public function show(Event $event): JsonResponse
    {
        return response()->json($this->data->for($this->plan($event)));
    }

    /**
     * "Auslosen".
     */
    public function draw(Request $request, Event $event, AssignShifts $assign): JsonResponse
    {
        $plan = $this->plan($event);
        $validated = $request->validate([
            'replace_auto' => ['required', 'boolean'],
            'only_complete' => ['required', 'boolean'],
            'max_shifts_per_day' => ['required', 'integer', 'min:1', 'max:20'],
            'seed' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
        ], attributes: ['max_shifts_per_day' => 'Höchstens je Tag']);
        $result = $assign->handle($plan, [
            'replace_auto' => $request->boolean('replace_auto'),
            'only_complete' => $request->boolean('only_complete'),
            'max_shifts_per_day' => (int) $validated['max_shifts_per_day'],
            'seed' => isset($validated['seed']) ? (int) $validated['seed'] : null,
        ]);

        return response()->json([
            ...$this->data->for($plan->fresh()),
            'message' => "Ausgelost: {$result['filled']} von {$result['total']} Plätzen besetzt. Von Hand Eingeteilte sind geblieben.",
        ]);
    }

    /**
     * People to choose for a free place of a shift.
     */
    public function candidates(Event $event, Shift $shift): JsonResponse
    {
        $plan = $this->plan($event, $shift);

        return response()->json($this->data->candidates($plan, $shift));
    }

    public function assign(Request $request, Event $event, Shift $shift, AssignHelper $assign): JsonResponse
    {
        $plan = $this->plan($event, $shift);
        $validated = $request->validate(['helper_id' => ['required', 'integer'], 'confirm' => ['boolean']]);
        $helper = $plan->helpers()->findOrFail($validated['helper_id']);
        $assign->handle($shift, $helper, $request->user(), $request->boolean('confirm'));

        return response()->json($this->data->for($plan->fresh()));
    }

    public function unassign(Event $event, ShiftAssignment $assignment, UnassignHelper $unassign): JsonResponse
    {
        $plan = $this->plan($event, $assignment->shift);
        $unassign->handle($assignment);

        return response()->json($this->data->for($plan->fresh()));
    }

    public function publish(Request $request, Event $event, PublishPlan $publish): JsonResponse
    {
        $plan = $this->plan($event);
        $sent = $publish->publish($plan, $request->user());

        return response()->json([
            ...$this->data->for($plan->fresh()),
            'message' => 'Veröffentlicht.'.($sent ? " {$sent} ".($sent === 1 ? 'Mail ist' : 'Mails sind').' unterwegs.' : ''),
        ]);
    }

    public function withdraw(Event $event, PublishPlan $publish): JsonResponse
    {
        $plan = $this->plan($event);
        $publish->withdraw($plan);

        return response()->json([...$this->data->for($plan->fresh()), 'message' => 'Zurückgezogen. Die Helfenden sehen ihre Schichten nicht mehr.']);
    }

    /**
     * The plan of the event; a shift must belong to it.
     */
    private function plan(Event $event, ?Shift $shift = null): ShiftPlan
    {
        Gate::authorize('manageShifts', $event);
        $plan = $event->shiftPlan;
        abort_if($plan === null || ($shift !== null && $shift->shift_plan_id !== $plan->id), 404);

        return $plan;
    }
}
