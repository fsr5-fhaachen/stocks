<template>
  <UiModal title="Mehrere anlegen" size="lg" @close="$emit('close')">
    <form class="space-y-4" @submit.prevent="save">
      <UiInput
        v-model="form.name"
        label="Name"
        required
        :error="errors.name"
        list="series-columns"
      />
      <datalist id="series-columns">
        <option v-for="column in columns" :key="column" :value="column" />
      </datalist>
      <UiInput v-model="form.description" label="Kurzbeschreibung" />
      <UiCheckbox
        v-model="form.is_floater"
        label="Springer"
        description="Kein fester Ort: springt ein, wo jemand fehlt."
      />
      <UiInput
        v-if="!form.is_floater"
        v-model="form.place"
        label="Ort"
        :error="errors.place"
      />
      <UiChipSelect
        v-model="dayIds"
        label="Tage"
        :options="days.map((day) => ({ value: day.id, label: day.label }))"
        multiple
      />
      <p v-if="errors.day_ids" class="text-sm text-red-600">
        {{ errors.day_ids }}
      </p>
      <div class="grid gap-4 sm:grid-cols-3">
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
        <UiStepper
          v-model="length"
          label="Länge je Schicht"
          unit="Min."
          :min="5"
          :max="1440"
          :step="5"
          :error="errors.length"
        />
      </div>
      <div class="grid gap-4 sm:grid-cols-2">
        <UiStepper
          v-model="form.capacity"
          label="Personen"
          :min="1"
          :max="50"
        />
        <UiStepper
          v-model="form.optional_capacity"
          label="Verstärkung"
          :min="0"
          :max="50"
        />
      </div>

      <div class="rounded-md bg-surface-muted p-3 text-sm ring-1 ring-line">
        <p class="font-medium">Vorschau je Tag</p>
        <p v-if="!blocks.length" class="text-ink-muted">
          In diese Zeit passt keine Schicht.
        </p>
        <ul v-else class="mt-1 flex flex-wrap gap-1.5">
          <li
            v-for="block in blocks"
            :key="block.start"
            :class="[
              'rounded px-2 py-0.5 tabular-nums ring-1',
              block.short ? 'ring-yellow-500' : 'ring-line',
            ]"
          >
            {{ minuteLabel(block.start) }}–{{ minuteLabel(block.end) }}
            <span v-if="block.short" class="text-xs">(kürzer)</span>
          </li>
        </ul>
        <UiCheckbox
          v-if="hasShort"
          v-model="dropShort"
          class="mt-2"
          label="Letzte kürzere weglassen"
        />
      </div>

      <UiAlert v-if="errors.message" type="error" :message="errors.message" />

      <div class="flex justify-end gap-2">
        <UiButton variant="secondary" @click="$emit('close')"
          >Abbrechen</UiButton
        >
        <UiButton
          type="submit"
          icon="layer-group"
          :disabled="saving || !blocks.length || !dayIds.length"
          >{{ blocks.length * dayIds.length }} Schichten anlegen</UiButton
        >
      </div>
    </form>
  </UiModal>
</template>

<script setup lang="ts">
import { computed, reactive, ref } from "vue";
import {
  minuteLabel,
  parseTime,
  sendJson,
  timeValue,
  type PlanData,
  type PlanDay,
} from "../http";

/**
 * "Mehrere anlegen": shifts of one kind one after the other on one or more days. The preview shows
 * the times per day; the last shift may be shorter or left out. The server builds the same list
 * (CreateShiftSeries::blocks).
 */
const props = defineProps<{
  eventId: number;
  days: PlanDay[];
  dayId: number;
  columns: string[];
  slotMinutes: number;
}>();
const emit = defineEmits<{ close: []; saved: [data: PlanData] }>();

const day =
  props.days.find((entry) => entry.id === props.dayId) ?? props.days[0];
const form = reactive({
  name: "",
  description: "",
  place: "",
  is_floater: false,
  capacity: 2 as number | null,
  optional_capacity: 0 as number | null,
});
const dayIds = ref<(string | number)[]>([props.dayId]);
const start = ref(timeValue(day.starts_minute));
const end = ref(
  timeValue(
    Math.min(day.starts_minute + 4 * props.slotMinutes, day.ends_minute),
  ),
);
const endNextDay = ref(
  Math.min(day.starts_minute + 4 * props.slotMinutes, day.ends_minute) >= 1440,
);
const length = ref<number | null>(props.slotMinutes);
const dropShort = ref(false);
const errors = ref<Record<string, string>>({});
const saving = ref(false);

const range = computed(() => {
  const from = parseTime(start.value);
  let to = parseTime(end.value, endNextDay.value);
  if (to === 0) {
    to = 1440;
  }
  return { from, to };
});

const allBlocks = computed(() => {
  const list: { start: number; end: number; short: boolean }[] = [];
  const size = Number(length.value);
  if (!size || size < 5) {
    return list;
  }
  for (
    let from = range.value.from;
    from < range.value.to && list.length < 300;
    from += size
  ) {
    const to = Math.min(from + size, range.value.to);
    list.push({ start: from, end: to, short: to - from < size });
  }
  return list;
});
const hasShort = computed(() => allBlocks.value.some((block) => block.short));
const blocks = computed(() =>
  dropShort.value
    ? allBlocks.value.filter((block) => !block.short)
    : allBlocks.value,
);

const save = async () => {
  saving.value = true;
  const result = await sendJson<PlanData>(
    "POST",
    `/events/${props.eventId}/plan/series`,
    {
      name: form.name,
      description: form.description || null,
      place: form.is_floater ? null : form.place || null,
      is_floater: form.is_floater,
      capacity: Number(form.capacity),
      optional_capacity: Number(form.optional_capacity),
      day_ids: dayIds.value.map(Number),
      starts_minute: range.value.from,
      ends_minute: range.value.to,
      length: Number(length.value),
      drop_short: dropShort.value,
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
