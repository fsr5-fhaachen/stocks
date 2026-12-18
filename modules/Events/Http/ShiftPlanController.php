<?php

namespace Modules\Events\Http;

use App\Http\Controllers\Controller;
use App\Support\Branding;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Events\Actions\CreateShiftSeries;
use Modules\Events\Actions\RenameShiftColumn;
use Modules\Events\Actions\SaveShift;
use Modules\Events\Actions\SaveShiftPlan;
use Modules\Events\Models\Event;
use Modules\Events\Models\Shift;
use Modules\Events\Models\ShiftPlan;
use Modules\Events\Models\ShiftPlanDay;
use Modules\Events\Support\ShiftPlanData;
use Modules\Events\Support\ShiftPlanPrint;

/**
 * Tab "Schichtplan" of an event: the plan as json for the calendar, its settings, shifts, series,
 * columns and the plan as pdf. Every change answers with the whole plan again, so the calendar
 * always shows what the server has.
 */
class ShiftPlanController extends Controller
{
    public function __construct(private readonly ShiftPlanData $data) {}

    /**
     * The plan for the calendar.
     */
    public function show(Request $request, Event $event): JsonResponse
    {
        return response()->json($this->data->for($event, $request->user()));
    }

    /**
     * Earlier plans to copy into a new plan, found by the name of their event.
     */
    public function earlier(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('manageShifts', $event);
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:100']]);

        return response()->json($this->data->earlierPlans($event, $validated['q'] ?? null));
    }

    /**
     * Create the plan or change its settings.
     */
    public function save(Request $request, Event $event, SaveShiftPlan $savePlan): JsonResponse
    {
        Gate::authorize('manageShifts', $event);
        $validated = $request->validate([
            'slot_minutes' => ['required', 'integer', 'min:5', 'max:240', 'multiple_of:5'],
            'days' => ['required', 'array', 'min:1', 'max:31'],
            'days.*.date' => ['required', 'date_format:Y-m-d'],
            'days.*.starts_minute' => ['required', 'integer', 'min:0', 'max:1435'],
            'days.*.ends_minute' => ['required', 'integer', 'min:5', 'max:'.ShiftPlanDay::LATEST_MINUTE],
            'confirm_delete' => ['boolean'],
            'copy_from' => ['nullable', 'integer', 'exists:shift_plans,id'],
        ]);
        $result = $savePlan->handle($event, $validated);

        return $this->answer($request, $event, $result['skipped'] > 0
            ? ($result['skipped'] === 1 ? '1 Schicht des alten Plans passte nicht in die Zeitfenster.' : "{$result['skipped']} Schichten des alten Plans passten nicht in die Zeitfenster.")
            : null);
    }

    /**
     * Delete the plan with all its shifts.
     */
    public function destroy(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('manageShifts', $event);
        $event->shiftPlan?->delete();

        return $this->answer($request, $event);
    }

    /**
     * Create a shift.
     */
    public function storeShift(Request $request, Event $event, SaveShift $saveShift): JsonResponse
    {
        $plan = $this->plan($event);
        $saveShift->handle($plan, null, $this->validatedShift($request));

        return $this->answer($request, $event);
    }

    /**
     * Change a shift.
     */
    public function updateShift(Request $request, Event $event, Shift $shift, SaveShift $saveShift): JsonResponse
    {
        $plan = $this->plan($event, $shift);
        $saveShift->handle($plan, $shift, $this->validatedShift($request));

        return $this->answer($request, $event);
    }

    /**
     * Move a shift or change its length in the calendar (also onto another day).
     */
    public function moveShift(Request $request, Event $event, Shift $shift, SaveShift $saveShift): JsonResponse
    {
        $plan = $this->plan($event, $shift);
        $validated = $request->validate([
            'starts_minute' => ['required', 'integer', 'min:0', 'max:1795'],
            'ends_minute' => ['required', 'integer', 'min:5', 'max:'.ShiftPlanDay::LATEST_MINUTE],
            'shift_plan_day_id' => ['nullable', 'integer'],
        ]);
        $saveShift->handle($plan, $shift, [...$validated, 'shift_plan_day_id' => $validated['shift_plan_day_id'] ?? $shift->shift_plan_day_id]);

        return $this->answer($request, $event);
    }

    /**
     * Delete a shift.
     */
    public function destroyShift(Request $request, Event $event, Shift $shift): JsonResponse
    {
        $this->plan($event, $shift);
        $shift->delete();

        return $this->answer($request, $event);
    }

    /**
     * Create shifts one after the other ("Mehrere anlegen").
     */
    public function storeSeries(Request $request, Event $event, CreateShiftSeries $series): JsonResponse
    {
        $plan = $this->plan($event);
        $validated = $request->validate([
            ...$this->shiftRules(),
            'day_ids' => ['required', 'array', 'min:1'],
            'day_ids.*' => ['integer'],
            'length' => ['required', 'integer', 'min:5', 'max:1440', 'multiple_of:5'],
            'drop_short' => ['boolean'],
        ]);
        $count = $series->handle($plan, $validated);

        return $this->answer($request, $event, $count === 1 ? '1 Schicht angelegt.' : "{$count} Schichten angelegt.");
    }

    /**
     * Rename a column, or put the columns in a new order.
     */
    public function columns(Request $request, Event $event, RenameShiftColumn $rename): JsonResponse
    {
        $plan = $this->plan($event);
        $validated = $request->validate([
            'order' => ['array'],
            'order.*' => ['string', 'max:100'],
            'from' => ['nullable', 'string', 'max:100'],
            'to' => ['required_with:from', 'nullable', 'string', 'max:100'],
        ]);
        if (filled($validated['from'] ?? null)) {
            $rename->handle($plan, $validated['from'], trim($validated['to']));
        }
        if (isset($validated['order'])) {
            $plan->update(['column_order' => array_values(array_unique($validated['order']))]);
        }

        return $this->answer($request, $event);
    }

    /**
     * The plan as pdf: one landscape page per day, columns side by side, rows of the grid.
     */
    public function pdf(Event $event, Branding $branding, ShiftPlanPrint $print): Response
    {
        $plan = $this->plan($event);
        $logo = $branding->pngFor($branding->printKind());

        $pdf = Pdf::setPaper('a4', 'landscape')->loadView('events::pdf.shift-plan', [
            'event' => $event,
            'pages' => $print->pages($plan),
            'logo' => $logo !== null ? 'data:image/png;base64,'.base64_encode($logo) : null,
        ])->output();

        return response($pdf, headers: [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.addcslashes("Schichtplan {$event->name}.pdf", '"\\').'"',
        ]);
    }

    /**
     * The plan of the event for a change; a shift must belong to it.
     */
    private function plan(Event $event, ?Shift $shift = null): ShiftPlan
    {
        Gate::authorize('manageShifts', $event);
        $plan = $event->shiftPlan;
        abort_if($plan === null || ($shift !== null && $shift->shift_plan_id !== $plan->id), 404);

        return $plan;
    }

    /**
     * @return array<string, mixed>
     */
    private function shiftRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::notIn([ShiftPlan::FLOATER_COLUMN])],
            'description' => ['nullable', 'string', 'max:300'],
            'place' => ['nullable', 'string', 'max:150'],
            'starts_minute' => ['required', 'integer', 'min:0', 'max:1795'],
            'ends_minute' => ['required', 'integer', 'min:5', 'max:'.ShiftPlanDay::LATEST_MINUTE],
            'capacity' => ['required', 'integer', 'min:1', 'max:50'],
            'optional_capacity' => ['integer', 'min:0', 'max:50'],
            'is_floater' => ['boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedShift(Request $request): array
    {
        return $request->validate([...$this->shiftRules(), 'shift_plan_day_id' => ['required', 'integer']]);
    }

    private function answer(Request $request, Event $event, ?string $message = null): JsonResponse
    {
        return response()->json([...$this->data->for($event->refresh(), $request->user()), 'message' => $message]);
    }
}
