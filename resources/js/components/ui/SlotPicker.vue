<template>
  <div>
    <!-- phone: one day at a time -->
    <div
      v-if="days.length > 1"
      class="mb-3 flex gap-2 overflow-x-auto sm:hidden"
      role="tablist"
      aria-label="Tage"
    >
      <button
        v-for="(day, index) in days"
        :key="day.key"
        type="button"
        role="tab"
        :aria-selected="index === current"
        :class="[
          'shrink-0 rounded-full px-3 py-1.5 text-sm font-medium ring-1 ring-inset',
          index === current
            ? 'bg-accent text-white ring-accent'
            : 'bg-surface text-ink ring-line',
        ]"
        @click="current = index"
      >
        {{ day.label }}
      </button>
    </div>

    <div
      class="grid gap-4"
      :style="{
        gridTemplateColumns: `repeat(${Math.min(days.length, 7)}, minmax(0, 1fr))`,
      }"
      :class="days.length > 1 ? 'max-sm:!grid-cols-1' : ''"
      @pointerup="stopPainting"
      @pointerleave="stopPainting"
    >
      <section
        v-for="(day, dayIndex) in days"
        :key="day.key"
        :class="dayIndex === current ? '' : 'max-sm:hidden'"
        :aria-label="day.label"
      >
        <div class="mb-2 flex items-baseline justify-between gap-2">
          <h3 class="text-sm font-semibold">{{ day.label }}</h3>
          <div v-if="!readonly" class="flex gap-2 text-xs">
            <button
              type="button"
              class="text-accent hover:underline"
              @click="setDay(day, [[day.windowStart, day.windowEnd]])"
            >
              Ganzer Tag
            </button>
            <button
              type="button"
              class="text-ink-muted hover:underline"
              @click="setDay(day, [])"
            >
              Leeren
            </button>
          </div>
        </div>
        <div class="flex flex-col gap-1" style="touch-action: pan-y">
          <button
            v-for="(slot, slotIndex) in slotsOf(day)"
            :key="slot.start"
            :ref="(element) => register(dayIndex, slotIndex, element)"
            type="button"
            :aria-pressed="stateOf(day, slot) === 'on'"
            :disabled="readonly"
            :class="[
              'flex min-h-[36px] items-center justify-between rounded-md px-3 text-left text-sm ring-1 ring-inset transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-accent',
              stateOf(day, slot) === 'on'
                ? 'bg-accent text-white ring-accent'
                : stateOf(day, slot) === 'partial'
                  ? 'bg-accent/20 text-ink ring-accent/40 [background-image:repeating-linear-gradient(45deg,transparent,transparent_4px,rgb(var(--color-accent,34_148_140)/0.25)_4px,rgb(var(--color-accent,34_148_140)/0.25)_8px)]'
                  : 'bg-surface text-ink ring-line hover:bg-surface-muted',
              readonly ? 'cursor-default' : '',
            ]"
            @pointerdown="startPainting($event, day, slot)"
            @pointerenter="paint(day, slot)"
            @click="onClick($event, day, slot)"
            @keydown="onKey($event, dayIndex, slotIndex)"
          >
            <span>{{ clock(slot.start) }}–{{ clock(slot.end) }}</span>
            <FontAwesomeIcon
              v-if="stateOf(day, slot) === 'on'"
              :icon="['fas', 'check']"
              aria-hidden="true"
            />
            <span v-else-if="stateOf(day, slot) === 'partial'" class="text-xs"
              >teilweise</span
            >
          </button>
        </div>
      </section>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, type ComponentPublicInstance } from "vue";

export type SlotPickerDay = {
  key: string | number;
  label: string;
  windowStart: number;
  windowEnd: number;
};
type Interval = [number, number];
type Slot = { start: number; end: number };

/**
 * Mark free times on days ("Wann hast du Zeit?"): a column of slots per day. Click, tap, Enter or
 * Space switch a slot; dragging with the mouse paints; arrow keys move, Shift + arrow paints.
 * Times are wall clock minutes of their day (1560 = 02:00 of the next day); times that do not
 * fit the grid are kept and shown as "teilweise".
 */
const props = withDefaults(
  defineProps<{
    days: SlotPickerDay[];
    slotMinutes: number;
    readonly?: boolean;
  }>(),
  { readonly: false },
);
const model = defineModel<Record<string, Interval[]>>({ required: true });

const current = ref(0);

const clock = (minute: number) => {
  const inDay = minute % 1440;
  return `${String(Math.floor(inDay / 60)).padStart(2, "0")}:${String(inDay % 60).padStart(2, "0")}`;
};

const slotsOf = (day: SlotPickerDay): Slot[] => {
  const slots: Slot[] = [];
  for (
    let start = day.windowStart;
    start < day.windowEnd;
    start += props.slotMinutes
  ) {
    slots.push({
      start,
      end: Math.min(start + props.slotMinutes, day.windowEnd),
    });
  }
  return slots;
};

const intervalsOf = (day: SlotPickerDay): Interval[] =>
  model.value[String(day.key)] ?? [];

const covered = (intervals: Interval[], slot: Slot) =>
  intervals.reduce(
    (sum, [start, end]) =>
      sum + Math.max(0, Math.min(end, slot.end) - Math.max(start, slot.start)),
    0,
  );

const stateOf = (day: SlotPickerDay, slot: Slot): "on" | "partial" | "off" => {
  const minutes = covered(intervalsOf(day), slot);
  return minutes >= slot.end - slot.start
    ? "on"
    : minutes > 0
      ? "partial"
      : "off";
};

const merge = (intervals: Interval[]): Interval[] => {
  const sorted = [...intervals].sort((a, b) => a[0] - b[0]);
  const merged: Interval[] = [];
  for (const [start, end] of sorted) {
    const last = merged[merged.length - 1];
    if (last && start <= last[1]) {
      last[1] = Math.max(last[1], end);
    } else {
      merged.push([start, end]);
    }
  }
  return merged;
};

const without = (intervals: Interval[], slot: Slot): Interval[] =>
  intervals.flatMap(([start, end]): Interval[] => {
    if (end <= slot.start || start >= slot.end) {
      return [[start, end]];
    }
    return [
      ...(start < slot.start ? [[start, slot.start] as Interval] : []),
      ...(end > slot.end ? [[slot.end, end] as Interval] : []),
    ];
  });

const setDay = (day: SlotPickerDay, intervals: Interval[]) => {
  model.value = { ...model.value, [String(day.key)]: intervals };
};

const setSlot = (day: SlotPickerDay, slot: Slot, on: boolean) => {
  const intervals = intervalsOf(day);
  setDay(
    day,
    on
      ? merge([...intervals, [slot.start, slot.end]])
      : without(intervals, slot),
  );
};

// painting with the mouse: the first slot decides between marking and clearing
const painting = ref<boolean | null>(null);
const paintedByPointer = ref(false);

const startPainting = (event: PointerEvent, day: SlotPickerDay, slot: Slot) => {
  if (props.readonly || event.pointerType !== "mouse" || event.button !== 0) {
    return;
  }
  painting.value = stateOf(day, slot) !== "on";
  paintedByPointer.value = true;
  setSlot(day, slot, painting.value);
};

const paint = (day: SlotPickerDay, slot: Slot) => {
  if (painting.value !== null) {
    setSlot(day, slot, painting.value);
  }
};

const stopPainting = () => {
  painting.value = null;
};

const onClick = (event: MouseEvent, day: SlotPickerDay, slot: Slot) => {
  // the mouse already switched the slot on pointerdown
  if (paintedByPointer.value && event.detail > 0) {
    paintedByPointer.value = false;
    return;
  }
  paintedByPointer.value = false;
  setSlot(day, slot, stateOf(day, slot) !== "on");
};

// keyboard: arrows move the focus, with Shift they paint like the focused slot
const cells = new Map<string, HTMLElement>();
const register = (
  dayIndex: number,
  slotIndex: number,
  element: Element | ComponentPublicInstance | null,
) => {
  if (element instanceof HTMLElement) {
    cells.set(`${dayIndex}:${slotIndex}`, element);
  }
};

const onKey = (event: KeyboardEvent, dayIndex: number, slotIndex: number) => {
  const moves: Record<string, [number, number]> = {
    ArrowUp: [0, -1],
    ArrowDown: [0, 1],
    ArrowLeft: [-1, 0],
    ArrowRight: [1, 0],
  };
  const move = moves[event.key];
  if (!move) {
    return;
  }
  event.preventDefault();
  const nextDay = Math.max(
    0,
    Math.min(props.days.length - 1, dayIndex + move[0]),
  );
  const nextSlots = slotsOf(props.days[nextDay]);
  const nextSlot = Math.max(
    0,
    Math.min(nextSlots.length - 1, slotIndex + move[1]),
  );
  if (event.shiftKey && !props.readonly && nextDay === dayIndex) {
    const day = props.days[dayIndex];
    setSlot(
      day,
      nextSlots[nextSlot],
      stateOf(day, slotsOf(day)[slotIndex]) === "on",
    );
  }
  if (nextDay !== dayIndex) {
    current.value = nextDay;
  }
  cells.get(`${nextDay}:${nextSlot}`)?.focus();
};
</script>
