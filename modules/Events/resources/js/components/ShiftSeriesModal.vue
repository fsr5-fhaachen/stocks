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
      <div class="grid grid-cols-2 gap-4">
        <UiInput
          v-model="start"
          label="Von"
          type="time"
          step="300"
          required
          :error="errors.starts_minute"
        />
        <UiInput
          v-model="end"
          label="Bis"
          type="time"
          step="300"
          required
          :error="errors.ends_minute"
        />
      </div>
      <UiCheckbox
        v-model="endNextDay"
        label="Ende am Folgetag"
        description="Für Schichten über Mitternacht, z. B. 22:00 bis 02:00."
      />
      <div class="flex flex-wrap gap-x-6 gap-y-4">
        <UiStepper
          v-model="length"
          label="Länge je Schicht"
          unit="Min."
          :min="5"
          :max="1440"
          :step="5"
          :error="errors.length"
        />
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
        <template v-else>
          <p class="text-ink-muted">{{ summary }}</p>
          <div class="mt-2 max-h-64 space-y-2 overflow-y-auto">
            <div v-for="group in groups" :key="group.key">
              <p
                v-if="groups.length > 1"
                class="mb-1 text-xs font-medium uppercase tracking-wide text-ink-muted"
              >
                {{ group.title }}
              </p>
              <ul
                class="grid grid-cols-[repeat(auto-fill,minmax(6.75rem,1fr))] gap-1.5"
              >
                <li
                  v-for="block in group.blocks"
                  :key="block.start"
                  :class="[
                    'rounded bg-surface px-2 py-1 text-center tabular-nums ring-1',
                    block.short ? 'ring-yellow-500' : 'ring-line',
                  ]"
                  :title="block.short ? 'kürzer als die anderen' : undefined"
                >
                  {{ clock(block.start) }}–{{ clock(block.end) }}
                </li>
              </ul>
            </div>
          </div>
        </template>
        <p
          v-for="outside in outsideDays"
          :key="outside"
          class="mt-2 text-yellow-700 dark:text-yellow-400"
        >
          {{ outside }}
        </p>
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

// "HH:MM" of a wall clock minute, without the next-day mark: the preview groups by day instead
const clock = (minute: number) => minuteLabel(minute % 1440);

const summary = computed(() => {
  const list = blocks.value;
  const first = list[0];
  const last = list[list.length - 1];
  const text = `${list.length} ${list.length === 1 ? "Schicht" : "Schichten"} à ${Number(length.value)} Min., ${clock(first.start)} bis ${clock(last.end)}${last.end > 1440 ? " am Folgetag" : ""}`;
  const short = list.find((block) => block.short);
  return short
    ? `${text}; die letzte dauert ${short.end - short.start} Min.`
    : text;
});

// shifts that start after midnight under their own heading, so no time needs a "(+1)"
const groups = computed(() =>
  [
    {
      key: "day",
      title: "Am Tag",
      blocks: blocks.value.filter((block) => block.start < 1440),
    },
    {
      key: "next",
      title: "Folgetag",
      blocks: blocks.value.filter((block) => block.start >= 1440),
    },
  ].filter((group) => group.blocks.length),
);

// chosen days whose window does not hold the whole time: the server refuses them
const outsideDays = computed(() =>
  props.days
    .filter((entry) => dayIds.value.map(Number).includes(entry.id))
    .filter(
      (entry) =>
        range.value.from < entry.starts_minute ||
        range.value.to > entry.ends_minute,
    )
    .map(
      (entry) =>
        `${entry.label}: Das Zeitfenster geht nur von ${minuteLabel(entry.starts_minute)} bis ${minuteLabel(entry.ends_minute)}.`,
    ),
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
