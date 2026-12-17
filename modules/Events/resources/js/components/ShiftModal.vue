<template>
  <UiModal
    :title="form.id ? 'Schicht bearbeiten' : 'Schicht anlegen'"
    size="lg"
    @close="$emit('close')"
  >
    <form class="space-y-4" @submit.prevent="save">
      <div>
        <UiInput
          v-model="form.name"
          label="Name"
          required
          :error="errors.name"
          :hint="
            form.is_floater
              ? 'Springer stehen in einer eigenen Spalte ganz rechts.'
              : 'Schichten mit gleichem Namen stehen in einer Spalte.'
          "
          list="shift-columns"
        />
        <datalist id="shift-columns">
          <option v-for="column in columns" :key="column" :value="column" />
        </datalist>
      </div>
      <UiInput
        v-model="form.description"
        label="Kurzbeschreibung"
        :error="errors.description"
      />
      <UiCheckbox
        v-model="form.is_floater"
        label="Springer"
        description="Kein fester Ort: springt ein, wo jemand fehlt."
      />
      <UiInput
        v-if="!form.is_floater"
        v-model="form.place"
        label="Ort"
        hint="Freitext, z. B. „Zelt am Eingang“."
        :error="errors.place"
      />
      <div class="grid gap-4 sm:grid-cols-3">
        <UiSelect
          v-model="form.shift_plan_day_id"
          label="Tag"
          :options="days.map((day) => ({ value: day.id, label: day.label }))"
          :placeholder="null"
          :error="errors.shift_plan_day_id"
        />
        <UiInput
          v-model="start"
          label="Von"
          type="time"
          step="300"
          required
          :error="errors.starts_minute"
        />
        <div>
          <UiInput
            v-model="end"
            label="Bis"
            type="time"
            step="300"
            required
            :error="errors.ends_minute"
          />
          <label class="mt-1 flex items-center gap-1 text-xs text-ink-muted">
            <input
              v-model="endNextDay"
              type="checkbox"
              class="rounded border-line"
            />
            am Folgetag
          </label>
        </div>
      </div>
      <div class="grid gap-4 sm:grid-cols-2">
        <UiStepper
          v-model="form.capacity"
          label="Personen"
          :min="1"
          :max="50"
          :error="errors.capacity"
        />
        <UiStepper
          v-model="form.optional_capacity"
          label="Verstärkung"
          :min="0"
          :max="50"
          hint="Zusätzliche Plätze, falls genug Leute da sind. Fehlen sie, ist das kein Mangel."
          :error="errors.optional_capacity"
        />
      </div>

      <UiAlert v-if="errors.message" type="error" :message="errors.message" />

      <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex gap-2">
          <UiButton
            v-if="form.id"
            variant="ghost"
            icon="trash"
            @click="confirming = true"
            >Löschen</UiButton
          >
          <UiButton
            v-if="form.id"
            variant="secondary"
            icon="copy"
            @click="duplicate"
            >Duplizieren</UiButton
          >
        </div>
        <div class="flex gap-2">
          <UiButton variant="secondary" @click="$emit('close')"
            >Abbrechen</UiButton
          >
          <UiButton type="submit" icon="check" :disabled="saving"
            >Speichern</UiButton
          >
        </div>
      </div>
    </form>
  </UiModal>

  <UiConfirmModal
    v-if="confirming"
    title="Schicht löschen?"
    :message="`${form.name} ${shift.time ?? ''} wird gelöscht.`"
    :processing="saving"
    @close="confirming = false"
    @confirm="destroy"
  />
</template>

<script setup lang="ts">
import { reactive, ref } from "vue";
import {
  parseTime,
  sendJson,
  timeValue,
  type PlanData,
  type PlanDay,
  type PlanShift,
} from "../http";

export type ShiftDraft = Omit<PlanShift, "id" | "time"> & {
  id: number | null;
  time?: string;
};

/**
 * Create or change a shift: name (column), short description, place or floater, day, time in steps
 * of 5 minutes (end up to the next day), people needed and optional reinforcement. "Duplizieren"
 * opens the same shift as a new one.
 */
const props = defineProps<{
  eventId: number;
  shift: ShiftDraft;
  days: PlanDay[];
  columns: string[];
}>();
const emit = defineEmits<{ close: []; saved: [data: PlanData] }>();

const form = reactive({
  ...props.shift,
  description: props.shift.description ?? "",
  place: props.shift.place ?? "",
});
const start = ref(timeValue(props.shift.starts_minute));
const end = ref(timeValue(props.shift.ends_minute));
const endNextDay = ref(props.shift.ends_minute >= 1440);
const errors = ref<Record<string, string>>({});
const saving = ref(false);
const confirming = ref(false);

const answer = (result: Awaited<ReturnType<typeof sendJson<PlanData>>>) => {
  saving.value = false;
  if (result.ok) {
    emit("saved", result.data);
    emit("close");
  } else {
    errors.value = result.errors;
    confirming.value = false;
  }
};

const save = async () => {
  saving.value = true;
  let ends = parseTime(end.value, endNextDay.value);
  if (ends === 0) {
    ends = 1440;
  }
  const data = {
    name: form.name,
    description: form.description || null,
    place: form.is_floater ? null : form.place || null,
    is_floater: form.is_floater,
    shift_plan_day_id: Number(form.shift_plan_day_id),
    starts_minute: parseTime(start.value),
    ends_minute: ends,
    capacity: Number(form.capacity),
    optional_capacity: Number(form.optional_capacity),
  };
  answer(
    await sendJson<PlanData>(
      form.id ? "PUT" : "POST",
      form.id
        ? `/events/${props.eventId}/plan/shifts/${form.id}`
        : `/events/${props.eventId}/plan/shifts`,
      data,
    ),
  );
};

const duplicate = () => {
  form.id = null;
  errors.value = {};
};

const destroy = async () => {
  saving.value = true;
  answer(
    await sendJson<PlanData>(
      "DELETE",
      `/events/${props.eventId}/plan/shifts/${form.id}`,
    ),
  );
};
</script>
