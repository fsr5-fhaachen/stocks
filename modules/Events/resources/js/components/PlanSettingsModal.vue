<template>
  <UiModal
    :title="plan ? 'Plan einstellen' : 'Schichtplan anlegen'"
    size="lg"
    @close="$emit('close')"
  >
    <form class="space-y-5" @submit.prevent="save(false)">
      <UiChipSelect
        v-model="chosen"
        label="Tage"
        :options="dayOptions"
        multiple
      />
      <p v-if="errors.days" class="text-sm text-red-600">{{ errors.days }}</p>

      <fieldset v-if="windows.length" class="space-y-2">
        <legend class="text-sm font-medium">Zeitfenster je Tag</legend>
        <div class="divide-y divide-line rounded-md ring-1 ring-line">
          <div
            v-for="(window, index) in windows"
            :key="window.date"
            class="space-y-2 p-3"
          >
            <div class="flex flex-wrap items-center justify-between gap-x-3">
              <span class="text-sm font-medium">{{
                labelOf(window.date)
              }}</span>
              <label class="flex items-center gap-1.5 text-xs text-ink-muted">
                <input
                  v-model="window.endNextDay"
                  type="checkbox"
                  class="rounded border-line"
                />
                Ende am Folgetag
              </label>
            </div>
            <div class="grid grid-cols-2 gap-2">
              <UiInput
                v-model="window.start"
                label="Von"
                type="time"
                step="300"
              />
              <UiInput
                v-model="window.end"
                label="Bis"
                type="time"
                step="300"
              />
            </div>
            <p
              v-if="errors[`days.${index}.starts_minute`]"
              class="text-sm text-red-600"
            >
              {{ errors[`days.${index}.starts_minute`] }}
            </p>
          </div>
        </div>
        <UiButton
          v-if="windows.length > 1"
          variant="ghost"
          size="sm"
          icon="copy"
          @click="sameForAll"
          >Für alle Tage gleich</UiButton
        >
      </fieldset>

      <div class="grid gap-4 sm:grid-cols-2">
        <UiSelect
          v-model="slotChoice"
          label="Raster"
          :options="slotOptions"
          :placeholder="null"
          hint="Nur die Linien im Kalender. Schichten dürfen mitten im Raster enden."
        />
        <UiInput
          v-if="slotChoice === 'other'"
          v-model="otherSlot"
          label="Minuten"
          type="number"
          step="5"
          :error="errors.slot_minutes"
        />
      </div>

      <UiSearchSelect
        v-if="!plan && earlierPlans.length"
        v-model="copyFrom"
        label="Wie letztes Mal"
        :options="earlierPlans"
        :search="searchEarlier"
        placeholder="Leer anfangen"
        empty-text="Kein früherer Plan mit Schichten gefunden."
        hint="Übernimmt die Schichten eines früheren Plans: erster alter Tag auf den ersten neuen Tag, Uhrzeiten bleiben."
      />

      <UiAlert v-if="errors.message" type="error" :message="errors.message" />
      <UiAlert
        v-if="errors.confirm_delete"
        type="warning"
        :message="errors.confirm_delete"
      />

      <div class="flex flex-wrap justify-end gap-2">
        <UiButton variant="secondary" @click="$emit('close')"
          >Abbrechen</UiButton
        >
        <UiButton
          v-if="errors.confirm_delete"
          variant="danger"
          icon="trash"
          :disabled="saving"
          @click="save(true)"
          >Tage und Schichten löschen</UiButton
        >
        <UiButton v-else type="submit" icon="check" :disabled="saving"
          >Speichern</UiButton
        >
      </div>
    </form>
  </UiModal>
</template>

<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { parseTime, sendJson, timeValue, type PlanData } from "../http";

/**
 * Create the shift plan of an event or change its settings: days (all days of the event, chosen
 * ones), the window per day (end up to 06:00 of the next day), the grid and, for a new plan, the
 * shifts of an earlier one ("Wie letztes Mal").
 */
const props = defineProps<{
  eventId: number;
  plan: NonNullable<PlanData["plan"]> | null;
  eventDays: PlanData["event_days"];
  earlierPlans: Option[];
  defaults: PlanData["defaults"];
}>();
const emit = defineEmits<{ close: []; saved: [data: PlanData] }>();

type Window = {
  date: string;
  start: string;
  end: string;
  endNextDay: boolean;
};

const toWindow = (date: string, start: number, end: number): Window => ({
  date,
  start: timeValue(start),
  end: timeValue(end),
  endNextDay: end >= 1440,
});

const known = new Map<string, Window>(
  (props.plan?.days ?? []).map((day) => [
    day.date,
    toWindow(day.date, day.starts_minute, day.ends_minute),
  ]),
);
const chosen = ref<string[]>(
  props.plan
    ? props.plan.days.map((day) => day.date)
    : props.eventDays.map((day) => day.date),
);
const windows = ref<Window[]>([]);
watch(
  chosen,
  (dates) => {
    windows.value = [...(dates as string[])]
      .sort()
      .map(
        (date) =>
          windows.value.find((window) => window.date === date) ??
          known.get(date) ??
          toWindow(
            date,
            props.defaults.starts_minute,
            props.defaults.ends_minute,
          ),
      );
  },
  { immediate: true },
);

// days of the plan outside the (moved) event stay choosable, so they can be taken away
const dayOptions = computed(() => [
  ...props.eventDays.map((day) => ({ value: day.date, label: day.label })),
  ...(props.plan?.days ?? [])
    .filter((day) => !props.eventDays.some((entry) => entry.date === day.date))
    .map((day) => ({
      value: day.date,
      label: `${day.label} (außerhalb der Veranstaltung)`,
    })),
]);
const labelOf = (date: string) =>
  dayOptions.value.find((day) => day.value === date)?.label ?? date;

const sameForAll = () => {
  const [first] = windows.value;
  windows.value = windows.value.map((window) => ({
    ...first,
    date: window.date,
  }));
};

const presets = [15, 20, 30, 45, 60, 90, 120];
const slotOptions = [
  ...presets.map((minutes) => ({
    value: String(minutes),
    label: `${minutes} Minuten`,
  })),
  { value: "other", label: "Andere" },
];
const current = props.plan?.slot_minutes ?? props.defaults.slot_minutes;
const slotChoice = ref<string | number | null>(
  presets.includes(current) ? String(current) : "other",
);
const otherSlot = ref<string | number | null>(current);
const slotMinutes = computed(() =>
  slotChoice.value === "other"
    ? Number(otherSlot.value)
    : Number(slotChoice.value),
);

const copyFrom = ref<string | number | null>(null);

// all earlier plans, found by the name of their event ("Wie letztes Mal")
const searchEarlier = async (query: string): Promise<Option[]> => {
  const result = await sendJson<Option[]>(
    "GET",
    `/events/${props.eventId}/plan/earlier?q=${encodeURIComponent(query)}`,
  );
  return result.ok ? result.data : [];
};
const errors = ref<Record<string, string>>({});
const saving = ref(false);

const save = async (confirmDelete: boolean) => {
  saving.value = true;
  const result = await sendJson<PlanData>(
    "PUT",
    `/events/${props.eventId}/plan`,
    {
      slot_minutes: slotMinutes.value,
      days: windows.value.map((window) => {
        const start = parseTime(window.start);
        let end = parseTime(window.end, window.endNextDay);
        // "00:00" without the next day means the end of the day
        if (end === 0) {
          end = 1440;
        }
        return { date: window.date, starts_minute: start, ends_minute: end };
      }),
      confirm_delete: confirmDelete,
      copy_from: copyFrom.value ? Number(copyFrom.value) : null,
    },
  );
  saving.value = false;
  if (result.ok) {
    emit("saved", result.data);
    emit("close");
  } else {
    errors.value = result.errors;
  }
};
</script>
