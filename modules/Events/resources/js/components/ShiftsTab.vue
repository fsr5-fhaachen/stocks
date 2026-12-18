<template>
  <div v-if="!data" class="space-y-3" aria-busy="true">
    <div class="h-12 animate-pulse rounded-lg bg-surface-muted"></div>
    <div class="h-96 animate-pulse rounded-lg bg-surface-muted"></div>
  </div>

  <UiCard v-else-if="!plan">
    <UiEmptyState
      icon="clock"
      title="Noch kein Schichtplan"
      :description="
        data.can_manage
          ? 'Wähle die Tage, ihre Zeitfenster und das Raster. Danach legst du die Schichten im Kalender an.'
          : 'Für diese Veranstaltung gibt es noch keinen Schichtplan.'
      "
    />
    <div v-if="data.can_manage" class="mt-4 flex justify-center">
      <UiButton icon="plus" @click="settings = true"
        >Schichtplan anlegen</UiButton
      >
    </div>
  </UiCard>

  <div v-else class="space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <UiDayTabs
        v-model="dayKey"
        :days="dayTabs"
        label="Tage des Schichtplans"
        :drop-key="data.can_manage ? dropKey : null"
      />
      <div
        v-if="data.can_manage && mode === 'assign'"
        class="flex flex-wrap gap-2"
      >
        <UiButton
          icon="dice"
          :disabled="!assignment || !!assignment.published_at"
          @click="drawing = true"
          >Auslosen</UiButton
        >
        <UiButton
          v-if="assignment?.published_at"
          variant="secondary"
          icon="rotate-left"
          @click="withdrawing = true"
          >Zurückziehen</UiButton
        >
        <UiButton
          v-else
          variant="secondary"
          icon="globe"
          :disabled="!assignment?.assignments"
          @click="publishing = true"
          >Veröffentlichen</UiButton
        >
        <UiButton
          variant="secondary"
          icon="file-pdf"
          :href="`/events/${event.id}/plan/pdf`"
          external
          >Schichtplan (PDF)</UiButton
        >
      </div>
      <div v-else-if="data.can_manage" class="flex flex-wrap gap-2">
        <UiButton icon="plus" @click="createAt(null, null, null)"
          >Schicht anlegen</UiButton
        >
        <UiButton variant="secondary" icon="layer-group" @click="series = true"
          >Mehrere anlegen</UiButton
        >
        <UiButton variant="secondary" icon="gear" @click="settings = true"
          >Plan einstellen</UiButton
        >
        <UiButton
          variant="secondary"
          icon="file-pdf"
          :href="`/events/${event.id}/plan/pdf`"
          external
          >Schichtplan (PDF)</UiButton
        >
      </div>
    </div>

    <UiSegmented
      v-if="data.can_manage && plan.stats.shifts"
      v-model="mode"
      label="Ansicht des Schichtplans"
      :options="[
        { value: 'edit', label: 'Schichten', icon: 'pen' },
        { value: 'assign', label: 'Einteilen', icon: 'users' },
      ]"
      class="max-w-md"
    />

    <p v-if="mode === 'assign'" class="text-sm text-ink-muted">
      <template v-if="assignment">
        <UiBadge
          v-if="assignment.published_at"
          variant="success"
          class="mr-1 align-middle"
          >Veröffentlicht {{ formatDateTime(assignment.published_at) }}</UiBadge
        >
        {{ assignment.places - assignment.missing }} von
        {{ assignment.places }} Plätzen besetzt ·
        {{ assignment.helpers }} Helfende,
        {{ assignment.complete }} fertig<template v-if="assignment.seed">
          · Losnummer {{ assignment.seed }}</template
        >
      </template>
      <template v-else>Einteilung wird geladen …</template>
    </p>
    <p v-else class="text-sm text-ink-muted">
      {{ plan.stats.shifts }}
      {{ plan.stats.shifts === 1 ? "Schicht" : "Schichten" }} ·
      {{ plan.stats.places }} benötigte Plätze<template
        v-if="plan.stats.optional_places"
        >, {{ plan.stats.optional_places }} zur Verstärkung</template
      >
      · Raster {{ plan.slot_minutes }} Minuten
    </p>

    <UiAlert v-if="problem" type="error" :message="problem" />
    <UiAlert v-if="notice" type="info" :message="notice" />

    <!-- undo of the last move in the calendar -->
    <div
      v-if="undo && mode === 'edit'"
      class="flex items-center justify-between gap-3 rounded-md bg-surface-muted px-4 py-2 text-sm ring-1 ring-line"
      role="status"
    >
      <span>{{ undo.text }}</span>
      <UiButton size="sm" variant="secondary" icon="rotate-left" @click="revert"
        >Rückgängig</UiButton
      >
    </div>

    <template v-if="day">
      <!-- PC and tablet: the calendar of the day -->
      <div class="hidden md:block">
        <p
          v-if="!dayShifts.length && data.can_manage"
          class="mb-2 text-sm text-ink-muted"
        >
          Klick in eine Spalte oder auf „Schicht anlegen“.
        </p>
        <UiTimeGrid
          :columns="gridColumns"
          :items="gridItems"
          :window-start="day.starts_minute"
          :window-end="day.ends_minute"
          :slot-minutes="plan.slot_minutes"
          :mode="
            !data.can_manage
              ? 'readonly'
              : mode === 'assign'
                ? 'select'
                : 'edit'
          "
          :now-minute="nowMinute"
          :drop-key="dropKey"
          @create="(value) => createAt(value.column, value.start, value.end)"
          @move="(value) => move(Number(value.id), value.start, value.end)"
          @resize="(value) => move(Number(value.id), value.start, value.end)"
          @drop="(value) => moveToDay(Number(value.id), value.target)"
          @open="(id) => openShift(Number(id))"
          @remove="(id) => (removing = shiftById(Number(id)) ?? null)"
          @busy="(value) => (busy = value)"
        >
          <template #column-header="{ column }">
            <div class="flex min-w-0 items-center gap-1.5">
              <FontAwesomeIcon
                v-if="column.key === FLOATER_COLUMN"
                :icon="['fas', 'person-running']"
                class="text-ink-muted"
              />
              <span
                class="truncate text-sm font-semibold"
                :title="column.title"
                >{{ column.title }}</span
              >
            </div>
            <div class="flex min-h-9 items-center justify-between gap-1">
              <span class="truncate text-xs text-ink-muted">{{
                column.meta
              }}</span>
              <span
                v-if="
                  data.can_manage &&
                  mode === 'edit' &&
                  column.key !== FLOATER_COLUMN
                "
                class="-mr-1 flex shrink-0"
              >
                <button
                  type="button"
                  class="grid h-9 w-7 place-items-center rounded text-ink-muted hover:bg-surface hover:text-ink disabled:opacity-30"
                  :disabled="plan.columns[0] === column.key"
                  :aria-label="`${column.title} nach links`"
                  @click="shiftColumn(column.key, -1)"
                >
                  <FontAwesomeIcon :icon="['fas', 'chevron-left']" />
                </button>
                <button
                  type="button"
                  class="grid h-9 w-7 place-items-center rounded text-ink-muted hover:bg-surface hover:text-ink disabled:opacity-30"
                  :disabled="plan.columns.at(-1) === column.key"
                  :aria-label="`${column.title} nach rechts`"
                  @click="shiftColumn(column.key, 1)"
                >
                  <FontAwesomeIcon :icon="['fas', 'chevron-right']" />
                </button>
                <button
                  type="button"
                  class="grid h-9 w-9 place-items-center rounded text-ink-muted hover:bg-surface hover:text-ink"
                  :aria-label="`Spalte ${column.title} umbenennen`"
                  @click="renaming = { from: column.key, to: column.key }"
                >
                  <FontAwesomeIcon :icon="['fas', 'pen']" />
                </button>
              </span>
            </div>
          </template>
          <template #item="{ item, start, end, lines }">
            <span v-if="lines === 1" class="truncate"
              ><span class="font-semibold">{{ item.label }}</span
              >{{ ` ${minuteLabel(start)}–${minuteLabel(end)}` }}</span
            >
            <template v-else>
              <span class="truncate font-semibold">{{ item.label }}</span>
              <span class="tabular-nums"
                >{{ minuteLabel(start) }}–{{ minuteLabel(end) }}</span
              >
              <template v-if="mode === 'assign'">
                <span
                  v-for="person in namesFor(Number(item.id), lines - 2)"
                  :key="person.id"
                  class="flex min-w-0 items-center gap-1"
                >
                  <span class="truncate">{{ person.name }}</span>
                  <EventsAssignmentFlag :flag="person.flag" compact />
                </span>
              </template>
              <span v-else-if="lines >= 3" class="truncate text-ink-muted">
                <FontAwesomeIcon :icon="['fas', 'users']" />
                {{ placesLabel(shiftById(Number(item.id))) }}
              </span>
              <span
                v-if="
                  mode !== 'assign' &&
                  lines >= 4 &&
                  shiftById(Number(item.id))?.place
                "
                class="truncate text-ink-muted"
              >
                <FontAwesomeIcon :icon="['fas', 'location-dot']" />
                {{ shiftById(Number(item.id))?.place }}
              </span>
            </template>
          </template>
        </UiTimeGrid>
      </div>

      <!-- phone: a list of the day, tap to change -->
      <UiCard class="md:hidden" flush>
        <ul v-if="dayShifts.length" class="divide-y divide-line">
          <li v-for="shift in dayShifts" :key="shift.id">
            <button
              type="button"
              class="flex w-full items-start justify-between gap-3 px-4 py-3 text-left disabled:cursor-default"
              :disabled="!data.can_manage"
              @click="openShift(shift.id)"
            >
              <span class="min-w-0">
                <span class="block font-medium">
                  <FontAwesomeIcon
                    v-if="shift.is_floater"
                    :icon="['fas', 'person-running']"
                    class="text-ink-muted"
                  />
                  {{ shift.name }}
                </span>
                <span class="block text-sm text-ink-muted">
                  <span class="tabular-nums">{{ shift.time }}</span>
                  <template v-if="shift.place"> · {{ shift.place }}</template>
                </span>
                <span
                  v-if="mode === 'assign' && assignedIn(shift.id).length"
                  class="mt-0.5 block text-sm"
                  >{{
                    assignedIn(shift.id)
                      .map((person) => person.name)
                      .join(", ")
                  }}</span
                >
              </span>
              <UiBadge
                v-if="mode === 'assign'"
                class="shrink-0"
                :variant="fillTone(shift)"
                >{{ fillLabel(shift) }}</UiBadge
              >
              <UiBadge v-else class="shrink-0">{{
                placesLabel(shift)
              }}</UiBadge>
            </button>
          </li>
        </ul>
        <UiEmptyState
          v-else
          icon="clock"
          title="An diesem Tag gibt es noch keine Schichten"
        />
      </UiCard>
    </template>

    <EventsAssignmentOverview
      v-if="mode === 'assign' && assignment"
      :state="assignment"
      @open="openAssignFromList"
    />
  </div>

  <EventsPlanSettingsModal
    v-if="settings && data"
    :event-id="event.id"
    :plan="plan"
    :event-days="data.event_days"
    :earlier-plans="data.earlier_plans"
    :defaults="data.defaults"
    @close="settings = false"
    @saved="apply"
  />
  <EventsShiftModal
    v-if="editing && plan"
    :key="editing.id ?? 'new'"
    :event-id="event.id"
    :shift="editing"
    :days="plan.days"
    :columns="plan.columns"
    @close="editing = null"
    @saved="apply"
  />
  <EventsShiftSeriesModal
    v-if="series && plan && day"
    :event-id="event.id"
    :days="plan.days"
    :day-id="day.id"
    :columns="plan.columns"
    :slot-minutes="plan.slot_minutes"
    @close="series = false"
    @saved="apply"
  />
  <UiModal v-if="renaming" title="Spalte umbenennen" @close="renaming = null">
    <form class="space-y-4" @submit.prevent="rename">
      <UiInput
        v-model="renaming.to"
        label="Name"
        required
        hint="Gilt für alle Schichten dieser Spalte an allen Tagen. Ein Name, den es schon gibt, legt beide Spalten zusammen."
        :error="renameError"
      />
      <div class="flex justify-end gap-2">
        <UiButton variant="secondary" @click="renaming = null"
          >Abbrechen</UiButton
        >
        <UiButton type="submit" icon="check">Speichern</UiButton>
      </div>
    </form>
  </UiModal>
  <EventsAssignShiftModal
    v-if="assigning && plan"
    :key="assigning.id"
    :event-id="event.id"
    :shift="assigning"
    :day-label="
      plan.days.find((entry) => entry.id === assigning?.shift_plan_day_id)
        ?.label ?? ''
    "
    :assigned="assignedIn(assigning.id)"
    @close="assigning = null"
    @saved="applyAssignment"
  />
  <EventsDrawModal
    v-if="drawing && assignment"
    :event-id="event.id"
    :state="assignment"
    @close="drawing = false"
    @saved="applyAssignment"
  />
  <UiConfirmModal
    v-if="publishing && assignment"
    title="Schichtplan veröffentlichen?"
    :message="publishMessage"
    confirm-label="Veröffentlichen"
    variant="primary"
    :processing="sendingPublish"
    @close="publishing = false"
    @confirm="publish"
  />
  <UiConfirmModal
    v-if="withdrawing"
    title="Veröffentlichung zurückziehen?"
    message="Die Helfenden sehen ihre Schichten nicht mehr, bis du wieder veröffentlichst. Danach kannst du neu auslosen. Schon verschickte Mails bleiben verschickt."
    confirm-label="Zurückziehen"
    :processing="sendingPublish"
    @close="withdrawing = false"
    @confirm="withdraw"
  />
  <UiConfirmModal
    v-if="removing"
    title="Schicht löschen?"
    :message="`${removing.name} ${removing.time} wird gelöscht.`"
    @close="removing = null"
    @confirm="remove"
  />
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue";
import {
  FLOATER_COLUMN,
  formatDateTime,
  minuteLabel,
  sendJson,
  type AssignmentState,
  type PlanData,
  type PlanShift,
} from "../http";
import EventsAssignmentFlag from "./AssignmentFlag.vue";
import EventsAssignmentOverview from "./AssignmentOverview.vue";
import EventsAssignShiftModal from "./AssignShiftModal.vue";
import EventsDrawModal from "./DrawModal.vue";
import EventsPlanSettingsModal from "./PlanSettingsModal.vue";
import EventsShiftModal, { type ShiftDraft } from "./ShiftModal.vue";
import EventsShiftSeriesModal from "./ShiftSeriesModal.vue";

/**
 * Tab "Schichtplan" of an event: the days as tabs, the calendar of a day with a column per name of
 * the shifts and the floaters on the right (UiTimeGrid). Who may change the plan drags, stretches
 * and creates shifts there; every change is saved at once and can be undone. On a phone the day is
 * a list. The data come as json and are reloaded every 20 seconds (not while dragging or editing).
 *
 * Mode "Einteilen" (documentation/EVENTS.md#einteilen): the blocks show who is in them and open
 * the window to assign by hand; "Auslosen", "Veröffentlichen" and the open places below.
 */
const props = defineProps<{
  event: { id: number; name: string; starts_at: string; ends_at: string };
}>();

const data = ref<PlanData | null>(null);
const plan = computed(() => data.value?.plan ?? null);
const dayKey = ref("");
const busy = ref(false);
const settings = ref(false);
const series = ref(false);
const editing = ref<ShiftDraft | null>(null);
const renaming = ref<{ from: string; to: string } | null>(null);
const renameError = ref<string | null>(null);
const removing = ref<PlanShift | null>(null);
const mode = ref<"edit" | "assign">("edit");
const assignment = ref<AssignmentState | null>(null);
const assigning = ref<PlanShift | null>(null);
const drawing = ref(false);
const publishing = ref(false);
const withdrawing = ref(false);
const sendingPublish = ref(false);
const problem = ref<string | null>(null);
const notice = ref<string | null>(null);
const undo = ref<{
  text: string;
  id: number;
  start: number;
  end: number;
  dayId: number;
} | null>(null);
let undoTimer: ReturnType<typeof setTimeout> | null = null;
const dropKey = `shift-days-${props.event.id}`;
const base = `/events/${props.event.id}/plan`;

const apply = (next: PlanData) => {
  data.value = next;
  notice.value = next.message ?? null;
};

const load = async () => {
  const result = await sendJson<PlanData>("GET", `${base}/data`);
  if (result.ok) {
    data.value = result.data;
  } else {
    problem.value = Object.values(result.errors)[0];
  }
};
const applyAssignment = (next: AssignmentState) => {
  assignment.value = next;
  if (next.message) {
    notice.value = next.message;
  }
};

const loadAssignment = async () => {
  const result = await sendJson<AssignmentState>("GET", `${base}/assignments`);
  if (result.ok) {
    assignment.value = result.data;
  } else {
    problem.value = Object.values(result.errors)[0];
  }
};

onMounted(load);
watch(mode, (current) => {
  notice.value = null;
  if (current === "assign") {
    loadAssignment();
  }
});
usePolling(async () => {
  if (
    !busy.value &&
    !settings.value &&
    !series.value &&
    !editing.value &&
    !renaming.value &&
    !removing.value &&
    !assigning.value &&
    !drawing.value &&
    !publishing.value &&
    !withdrawing.value
  ) {
    await load();
    if (mode.value === "assign") {
      await loadAssignment();
    }
  }
}, 20000);

// the chosen day stays when the data are reloaded; otherwise today or the first day
watch(plan, (current) => {
  if (!current?.days.length) {
    return;
  }
  if (!current.days.some((day) => String(day.id) === dayKey.value)) {
    const today = new Date().toLocaleDateString("sv-SE");
    dayKey.value = String(
      (current.days.find((day) => day.date === today) ?? current.days[0]).id,
    );
  }
});

const day = computed(
  () =>
    plan.value?.days.find((entry) => String(entry.id) === dayKey.value) ?? null,
);
const dayTabs = computed(() =>
  (plan.value?.days ?? []).map((entry) => ({
    key: String(entry.id),
    label: entry.label,
    sub: `${minuteLabel(entry.starts_minute)}–${minuteLabel(entry.ends_minute)}`,
    count: entry.shifts_count,
  })),
);
const dayShifts = computed(() =>
  (plan.value?.shifts ?? []).filter(
    (shift) => shift.shift_plan_day_id === day.value?.id,
  ),
);
const shiftById = (id: number) =>
  plan.value?.shifts.find((shift) => shift.id === id);

const gridColumns = computed(() => {
  const places = (name: string) => [
    ...new Set(
      dayShifts.value
        .filter((shift) => !shift.is_floater && shift.name === name)
        .map((shift) => shift.place),
    ),
  ];
  return [
    ...(plan.value?.columns ?? []).map((name) => {
      const list = places(name);
      return {
        key: name,
        title: name,
        meta: list.length === 1 && list[0] ? list[0] : null,
      };
    }),
    { key: FLOATER_COLUMN, title: "Springer", meta: "kein fester Ort" },
  ];
});
const gridItems = computed(() =>
  dayShifts.value.map((shift) => ({
    id: shift.id,
    column: shift.is_floater ? FLOATER_COLUMN : shift.name,
    start: shift.starts_minute,
    end: shift.ends_minute,
    label:
      mode.value === "assign"
        ? `${shift.name} ${fillLabel(shift)}`
        : shift.name,
    tone: mode.value === "assign" ? fillTone(shift) : undefined,
  })),
);

/* ---------- mode "Einteilen" ---------- */

const assignedIn = (id: number) => assignment.value?.shifts[id]?.assigned ?? [];

// "2/3", reinforcement as "+1"
const fillLabel = (shift: PlanShift) => {
  const count = assignedIn(shift.id).length;
  const extra = Math.max(0, count - shift.capacity);
  return `${Math.min(count, shift.capacity)}/${shift.capacity}${extra ? ` +${extra}` : ""}`;
};
const fillTone = (shift: PlanShift) => {
  const count = assignedIn(shift.id).length;
  if (count > shift.capacity + shift.optional_capacity) {
    return "danger" as const;
  }
  return count >= shift.capacity ? ("success" as const) : ("warning" as const);
};

// names in a block as far as there are lines; the last line says how many more
const namesFor = (id: number, lines: number) => {
  const people = assignedIn(id);
  if (lines <= 0) {
    return [];
  }
  if (people.length <= lines) {
    return people;
  }
  return [
    ...people.slice(0, lines - 1),
    {
      id: -1,
      helper_id: -1,
      name: `+ ${people.length - lines + 1} weitere`,
      manual: false,
      flag: null,
    },
  ];
};

const openAssignFromList = (id: number) => {
  const shift = shiftById(id);
  if (shift) {
    dayKey.value = String(shift.shift_plan_day_id);
    assigning.value = shift;
  }
};

const publishMessage = computed(() => {
  const count = assignment.value?.mail_receivers ?? 0;
  const missing = assignment.value?.missing ?? 0;
  return [
    !assignment.value?.mail_ready
      ? "Es geht keine Mail raus, weil kein Mailserver eingerichtet ist."
      : count
        ? `${count} ${count === 1 ? "Eingeteilte bekommt" : "Eingeteilte bekommen"} eine Mail mit ihren Schichten und einer Kalenderdatei.`
        : "Es geht keine Mail raus: alle Eingeteilten haben ihre Mail schon.",
    "Der Anmeldelink bleibt offen: wer sich später anmeldet, wird eingeteilt, wenn es passt.",
    missing
      ? `Noch ${missing} ${missing === 1 ? "Platz ist" : "Plätze sind"} offen.`
      : "",
  ]
    .filter(Boolean)
    .join(" ");
});

const publish = async () => {
  sendingPublish.value = true;
  const result = await sendJson<AssignmentState>("PUT", `${base}/publish`);
  sendingPublish.value = false;
  publishing.value = false;
  if (result.ok) {
    problem.value = null;
    applyAssignment(result.data);
  } else {
    problem.value = Object.values(result.errors)[0];
  }
};

const withdraw = async () => {
  sendingPublish.value = true;
  const result = await sendJson<AssignmentState>("DELETE", `${base}/publish`);
  sendingPublish.value = false;
  withdrawing.value = false;
  if (result.ok) {
    problem.value = null;
    applyAssignment(result.data);
  } else {
    problem.value = Object.values(result.errors)[0];
  }
};

const placesLabel = (shift: PlanShift | undefined) =>
  shift
    ? `${shift.capacity} ${shift.capacity === 1 ? "Person" : "Personen"}${shift.optional_capacity ? ` + ${shift.optional_capacity} Verstärkung` : ""}`
    : "";

// the red line of now, on the day of today (also after midnight on the day before)
const nowMinute = computed(() => {
  if (!day.value) {
    return null;
  }
  const midnight = new Date(`${day.value.date}T00:00:00`);
  const minutes = Math.floor((Date.now() - midnight.getTime()) / 60000);
  return minutes >= 0 && minutes <= day.value.ends_minute ? minutes : null;
});

/* ---------- changes ---------- */

const createAt = (
  column: string | null,
  start: number | null,
  end: number | null,
) => {
  if (!day.value || !plan.value) {
    return;
  }
  const from = start ?? day.value.starts_minute;
  editing.value = {
    id: null,
    shift_plan_day_id: day.value.id,
    name: column === FLOATER_COLUMN ? "Springer" : (column ?? ""),
    description: null,
    place: null,
    starts_minute: from,
    ends_minute:
      end ?? Math.min(from + plan.value.slot_minutes, day.value.ends_minute),
    capacity: 1,
    optional_capacity: 0,
    is_floater: column === FLOATER_COLUMN,
  };
};

const openShift = (id: number) => {
  const shift = shiftById(id);
  if (!shift || !data.value?.can_manage) {
    return;
  }
  if (mode.value === "assign") {
    assigning.value = shift;
  } else {
    editing.value = { ...shift };
  }
};

const send = async (
  method: "PUT" | "PATCH" | "DELETE",
  url: string,
  body?: Record<string, unknown>,
) => {
  const result = await sendJson<PlanData>(method, url, body);
  if (result.ok) {
    problem.value = null;
    apply(result.data);
    return true;
  }
  problem.value = Object.values(result.errors)[0];
  // the calendar shows again what the server has
  await load();
  return false;
};

const offerUndo = (shift: PlanShift, text: string) => {
  if (undoTimer) {
    clearTimeout(undoTimer);
  }
  undo.value = {
    text,
    id: shift.id,
    start: shift.starts_minute,
    end: shift.ends_minute,
    dayId: shift.shift_plan_day_id,
  };
  undoTimer = setTimeout(() => (undo.value = null), 6000);
};

const move = async (
  id: number,
  start: number,
  end: number,
  dayId: number | null = null,
) => {
  const shift = shiftById(id);
  if (!shift) {
    return;
  }
  const before = { ...shift };
  const saved = await send("PATCH", `${base}/shifts/${id}/move`, {
    starts_minute: start,
    ends_minute: end,
    shift_plan_day_id: dayId ?? shift.shift_plan_day_id,
  });
  if (saved) {
    offerUndo(
      before,
      `${before.name} jetzt ${minuteLabel(start)}–${minuteLabel(end)}${dayId ? ` am ${plan.value?.days.find((entry) => entry.id === dayId)?.label}` : ""}.`,
    );
  }
};

const moveToDay = (id: number, target: string) => {
  const shift = shiftById(id);
  if (shift && Number(target) !== shift.shift_plan_day_id) {
    move(id, shift.starts_minute, shift.ends_minute, Number(target));
  }
};

const revert = async () => {
  const last = undo.value;
  undo.value = null;
  if (last) {
    await send("PATCH", `${base}/shifts/${last.id}/move`, {
      starts_minute: last.start,
      ends_minute: last.end,
      shift_plan_day_id: last.dayId,
    });
  }
};

const remove = async () => {
  const shift = removing.value;
  removing.value = null;
  if (shift) {
    await send("DELETE", `${base}/shifts/${shift.id}`);
  }
};

const rename = async () => {
  if (!renaming.value) {
    return;
  }
  const result = await sendJson<PlanData>("PUT", `${base}/columns`, {
    from: renaming.value.from,
    to: renaming.value.to,
  });
  if (result.ok) {
    apply(result.data);
    renaming.value = null;
    renameError.value = null;
  } else {
    renameError.value = Object.values(result.errors)[0];
  }
};

const shiftColumn = (name: string, direction: -1 | 1) => {
  const order = [...(plan.value?.columns ?? [])];
  const index = order.indexOf(name);
  const target = index + direction;
  if (index < 0 || target < 0 || target >= order.length) {
    return;
  }
  [order[index], order[target]] = [order[target], order[index]];
  send("PUT", `${base}/columns`, { order });
};
</script>
