<template>
  <div class="space-y-3">
    <div class="flex items-center justify-between gap-2">
      <UiButton
        variant="secondary"
        size="sm"
        icon="chevron-left"
        aria-label="Woche davor"
        :disabled="offset <= 0"
        @click="move(-1)"
      />
      <p class="text-sm font-medium">{{ rangeLabel }}</p>
      <UiButton
        variant="secondary"
        size="sm"
        icon="chevron-right"
        aria-label="Woche danach"
        @click="move(1)"
      />
    </div>

    <UiAlert
      v-if="failed"
      type="warning"
      message="Die freien Zeiten lassen sich gerade nicht laden. Versuch es gleich noch einmal."
    />
    <div v-else-if="days" class="space-y-1">
      <div
        v-for="day in days"
        :key="day.key"
        class="grid grid-cols-[4.5rem_1fr] items-start gap-2 text-sm"
      >
        <span
          :class="day.today ? 'font-semibold text-accent' : 'text-ink-muted'"
          >{{ day.label }}</span
        >
        <div>
          <div
            class="relative h-5 overflow-hidden rounded bg-green-100 dark:bg-green-950"
          >
            <div
              v-for="(piece, index) in day.pieces"
              :key="index"
              :class="[
                'absolute inset-y-0',
                piece.taken >= piece.total
                  ? 'bg-red-500 dark:bg-red-700'
                  : 'bg-yellow-400 dark:bg-yellow-600',
              ]"
              :style="{ left: `${piece.left}%`, width: `${piece.width}%` }"
              :title="piece.text"
            />
          </div>
          <ul v-if="day.pieces.length" class="mt-0.5 text-xs text-ink-muted">
            <li v-for="(piece, index) in day.pieces" :key="index">
              {{ piece.text }}
            </li>
          </ul>
        </div>
      </div>
      <p class="flex flex-wrap gap-3 pt-2 text-xs text-ink-muted">
        <span class="flex items-center gap-1"
          ><span class="h-3 w-3 rounded bg-green-100 dark:bg-green-950" />
          frei</span
        >
        <span class="flex items-center gap-1"
          ><span class="h-3 w-3 rounded bg-yellow-400 dark:bg-yellow-600" />
          teils belegt</span
        >
        <span class="flex items-center gap-1"
          ><span class="h-3 w-3 rounded bg-red-500 dark:bg-red-700" />
          belegt</span
        >
      </p>
    </div>
    <div v-else class="h-40 animate-pulse rounded bg-surface-muted" />
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import { getJson } from "../http";

/**
 * Taken times of an entry for one week, a bar per day from 0 to 24 o'clock with the times as
 * text below it (also for screen readers). The server sends times and quantities only.
 */
const props = defineProps<{
  portalPath: string;
  entry: number;
  unit: string;
}>();

type Bar = { from: string; to: string; taken: number; total: number };

const offset = ref(0);
const bars = ref<Bar[] | null>(null);

const start = computed(() => {
  const date = new Date();
  date.setHours(0, 0, 0, 0);
  date.setDate(date.getDate() + offset.value * 7);
  return date;
});
// by calendar days, not by milliseconds: a week with a clock change has 167 or 169 hours
const end = computed(() => {
  const date = new Date(start.value);
  date.setDate(date.getDate() + 7);
  return date;
});
const failed = ref(false);
let loading = 0;

const dayFormat = new Intl.DateTimeFormat("de-DE", {
  weekday: "short",
  day: "2-digit",
  month: "2-digit",
});
const timeFormat = new Intl.DateTimeFormat("de-DE", {
  hour: "2-digit",
  minute: "2-digit",
});

const rangeLabel = computed(
  () =>
    `${dayFormat.format(start.value)} – ${dayFormat.format(new Date(end.value.getTime() - 1))}`,
);

const days = computed(() => {
  if (bars.value === null) {
    return null;
  }
  const today = new Date();
  today.setHours(0, 0, 0, 0);
  return Array.from({ length: 7 }, (_, index) => {
    const dayStart = new Date(start.value);
    dayStart.setDate(dayStart.getDate() + index);
    const dayEnd = new Date(dayStart);
    dayEnd.setDate(dayEnd.getDate() + 1);
    const length = dayEnd.getTime() - dayStart.getTime();
    const pieces = bars
      .value!.map((bar) => ({
        bar,
        from: Math.max(new Date(bar.from).getTime(), dayStart.getTime()),
        to: Math.min(new Date(bar.to).getTime(), dayEnd.getTime()),
      }))
      .filter((piece) => piece.to > piece.from)
      .map(({ bar, from, to }) => ({
        left: ((from - dayStart.getTime()) / length) * 100,
        width: ((to - from) / length) * 100,
        taken: bar.taken,
        total: bar.total,
        text: `${timeFormat.format(from)}–${to === dayEnd.getTime() ? "24:00" : timeFormat.format(to)}: ${
          bar.taken >= bar.total
            ? "belegt"
            : `${bar.total - bar.taken} von ${bar.total} ${props.unit} frei`
        }`,
      }));
    return {
      key: dayStart.toISOString(),
      label: dayFormat.format(dayStart),
      today: dayStart.getTime() === today.getTime(),
      pieces,
    };
  });
});

const load = async () => {
  const current = ++loading;
  bars.value = null;
  failed.value = false;
  const query = new URLSearchParams({
    entry: String(props.entry),
    from: start.value.toISOString(),
    to: end.value.toISOString(),
  });
  let result: { total: number; bars: Bar[] } | null = null;
  try {
    result = await getJson<{ total: number; bars: Bar[] }>(
      `${props.portalPath}/frei?${query}`,
    );
  } catch {
    result = null;
  }
  // an older week that answers late must not replace the shown one
  if (current !== loading) {
    return;
  }
  if (result === null) {
    failed.value = true;
    return;
  }
  bars.value = result.bars;
};

const move = (weeks: number) => {
  offset.value = Math.max(0, offset.value + weeks);
  load();
};

onMounted(load);
</script>
