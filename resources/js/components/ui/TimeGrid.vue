<template>
  <div class="overflow-x-auto rounded-lg bg-surface ring-1 ring-line">
    <div
      class="grid min-w-full"
      :style="{
        gridTemplateColumns: `4rem repeat(${columns.length}, minmax(10rem, 1fr))`,
      }"
    >
      <!-- head: empty corner, then a head per column -->
      <div
        class="sticky left-0 z-20 border-b border-line bg-surface-muted"
      ></div>
      <div
        v-for="column in columns"
        :key="`head-${column.key}`"
        class="min-w-0 border-b border-l border-line bg-surface-muted px-2 py-1.5"
      >
        <slot name="column-header" :column="column">
          <div class="truncate text-sm font-semibold">{{ column.title }}</div>
          <div v-if="column.meta" class="truncate text-xs text-ink-muted">
            {{ column.meta }}
          </div>
        </slot>
      </div>

      <!-- time axis: a label at the start of every slot -->
      <div
        class="sticky left-0 z-10 bg-surface"
        :style="{ height: `${height}px` }"
        aria-hidden="true"
      >
        <div
          v-for="slot in slots"
          :key="slot"
          class="absolute right-3 -translate-y-1/2 text-[11px] tabular-nums text-ink-muted first:translate-y-0 first:pt-1.5"
          :style="{ top: `${(slot - windowStart) * pixelsPerMinute}px` }"
        >
          {{ clock(slot) }}
        </div>
      </div>

      <!-- columns -->
      <div
        v-for="column in columns"
        :key="`body-${column.key}`"
        :data-column="column.key"
        :class="[
          'relative border-l border-line',
          mode === 'edit' ? 'cursor-cell' : '',
        ]"
        :style="{
          height: `${height}px`,
          touchAction: 'pan-y',
          backgroundImage: `repeating-linear-gradient(to bottom, transparent 0, transparent ${slotHeight - 1}px, rgb(var(--color-line, 226 232 240) / 0.9) ${slotHeight - 1}px, rgb(var(--color-line, 226 232 240) / 0.9) ${slotHeight}px)`,
        }"
        @pointerdown="onColumnDown($event, column.key)"
      >
        <!-- rest of a slot that a block does not fill: shows that it ends (or starts) inside the slot -->
        <div
          v-for="cut in cutsOf(column.key)"
          :key="cut.key"
          class="pointer-events-none absolute rounded-sm bg-[repeating-linear-gradient(135deg,transparent_0,transparent_4px,rgb(148_163_184/0.35)_4px,rgb(148_163_184/0.35)_6px)]"
          :style="cut.style"
          aria-hidden="true"
        ></div>

        <div
          v-for="entry in blocksOf(column.key)"
          :key="entry.item.id"
          role="button"
          :tabindex="mode === 'readonly' ? -1 : 0"
          :aria-label="`${entry.item.label}, ${clock(entry.start)} bis ${clock(entry.end)}`"
          :data-item="entry.item.id"
          :class="[
            'absolute flex flex-col overflow-hidden rounded-md px-2 text-left text-xs shadow-sm ring-1 ring-inset focus:outline-none focus-visible:ring-2 focus-visible:ring-accent',
            tones[entry.item.tone ?? 'neutral'],
            entry.lines === 1 ? 'justify-center py-0' : 'py-1',
            mode === 'edit' ? 'cursor-grab select-none' : '',
            mode === 'select' ? 'cursor-pointer' : '',
            entry.active ? 'z-10 opacity-90 shadow-lg ring-2 ring-accent' : '',
            selected === entry.item.id ? 'ring-2 ring-accent' : '',
          ]"
          :style="entry.style"
          @pointerdown.stop="onItemDown($event, entry.item)"
          @keydown="onItemKey($event, entry.item)"
        >
          <slot
            name="item"
            :item="entry.item"
            :start="entry.start"
            :end="entry.end"
            :lines="entry.lines"
          >
            <span v-if="entry.lines === 1" class="truncate"
              ><span class="font-semibold">{{ entry.item.label }}</span
              >{{ ` ${clock(entry.start)}–${clock(entry.end)}` }}</span
            >
            <template v-else>
              <span class="truncate font-semibold">{{ entry.item.label }}</span>
              <span class="tabular-nums"
                >{{ clock(entry.start) }}–{{ clock(entry.end) }}</span
              >
            </template>
          </slot>
          <!-- handles to change start and end: always with a mouse, on touch once the block is chosen -->
          <template v-if="mode === 'edit'">
            <span
              data-handle="top"
              :class="[
                'absolute inset-x-0 top-0 cursor-ns-resize',
                selected === entry.item.id
                  ? 'h-6 bg-accent/20'
                  : 'h-2 [@media(pointer:coarse)]:hidden',
              ]"
              aria-hidden="true"
            ></span>
            <span
              data-handle="bottom"
              :class="[
                'absolute inset-x-0 bottom-0 cursor-ns-resize',
                selected === entry.item.id
                  ? 'h-6 bg-accent/20'
                  : 'h-2 [@media(pointer:coarse)]:hidden',
              ]"
              aria-hidden="true"
            ></span>
          </template>
        </div>

        <!-- new block while dragging in an empty area -->
        <div
          v-if="creating && creating.column === column.key"
          class="pointer-events-none absolute inset-x-1 z-10 rounded-md border-2 border-dashed border-accent bg-accent/10 px-2 py-1 text-xs font-semibold text-accent"
          :style="{
            top: `${(creating.start - windowStart) * pixelsPerMinute}px`,
            height: `${(creating.end - creating.start) * pixelsPerMinute - 2}px`,
          }"
        >
          {{ clock(creating.start) }}–{{ clock(creating.end) }}
        </div>

        <!-- now -->
        <div
          v-if="
            nowMinute !== null &&
            nowMinute >= windowStart &&
            nowMinute <= windowEnd
          "
          class="pointer-events-none absolute inset-x-0 z-20 h-0.5 bg-red-500"
          :style="{ top: `${(nowMinute - windowStart) * pixelsPerMinute}px` }"
          aria-hidden="true"
        ></div>
      </div>
    </div>
    <p class="sr-only" aria-live="polite">{{ spoken }}</p>
  </div>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from "vue";
import { clock, layoutLanes, snap } from "./timeGrid/layout";
import {
  findDropTarget,
  highlightDropTarget,
} from "../../composables/useDropTargets";

export type TimeGridColumn = {
  key: string;
  title: string;
  meta?: string | null;
};

export type TimeGridItem = {
  id: number | string;
  column: string;
  // wall clock minutes of the day (1560 = 02:00 of the next day)
  start: number;
  end: number;
  label: string;
  tone?: "neutral" | "accent" | "success" | "warning" | "danger";
};

type Id = TimeGridItem["id"];

/**
 * Calendar of one day: columns side by side, a time axis on the left, blocks placed by their time
 * (proportional, so a block may end inside a slot; the rest of that slot is hatched). Overlapping
 * blocks of a column share it in lanes.
 *
 * "edit": drag a block (moves, length stays), drag its top or bottom edge, drag or click into an
 * empty area to create, keys on a focused block (arrows move by a slot, with Shift the end, with
 * Alt by 5 minutes; Enter opens, Delete removes). Snaps to the slots, with Alt to 5 minutes. On
 * touch a long press (350 ms) lifts a block or starts a new one, a tap chooses a block and shows
 * its handles, a second tap opens it; swiping always scrolls. With "dropKey" a block can be dropped
 * onto the tabs of UiDayTabs with the same key. "select": blocks only open. "readonly": nothing.
 *
 * The grid only says what was asked (events); the page saves and passes new items.
 */
const props = withDefaults(
  defineProps<{
    columns: TimeGridColumn[];
    items: TimeGridItem[];
    windowStart: number;
    windowEnd: number;
    slotMinutes: number;
    mode?: "edit" | "select" | "readonly";
    snapMinutes?: number;
    nowMinute?: number | null;
    dropKey?: string | null;
  }>(),
  { mode: "edit", snapMinutes: 5, nowMinute: null, dropKey: null },
);

const emit = defineEmits<{
  create: [value: { column: string; start: number; end: number }];
  move: [value: { id: Id; start: number; end: number }];
  resize: [value: { id: Id; start: number; end: number }];
  drop: [value: { id: Id; target: string }];
  open: [id: Id];
  remove: [id: Id];
  // true while dragging, so the page does not reload the items meanwhile
  busy: [value: boolean];
}>();

const tones = {
  neutral: "bg-surface text-ink ring-line",
  accent: "bg-accent/10 text-ink ring-accent/40",
  success:
    "bg-green-50 text-green-900 ring-green-600/30 dark:bg-green-950 dark:text-green-100",
  warning:
    "bg-yellow-50 text-yellow-900 ring-yellow-600/30 dark:bg-yellow-950 dark:text-yellow-100",
  danger:
    "bg-red-50 text-red-900 ring-red-600/40 dark:bg-red-950 dark:text-red-100",
};

const slotHeight = computed(() => (props.slotMinutes < 30 ? 32 : 48));
const pixelsPerMinute = computed(() => slotHeight.value / props.slotMinutes);
const height = computed(
  () => (props.windowEnd - props.windowStart) * pixelsPerMinute.value,
);
const slots = computed(() => {
  const list: number[] = [];
  for (
    let minute = props.windowStart;
    minute < props.windowEnd;
    minute += props.slotMinutes
  ) {
    list.push(minute);
  }
  return list;
});

// a block while it is dragged: its new times, until the page passes new items
const preview = ref<{ id: Id; start: number; end: number } | null>(null);
const creating = ref<{ column: string; start: number; end: number } | null>(
  null,
);
const selected = ref<Id | null>(null);
const spoken = ref("");

watch(
  () => props.items,
  () => {
    preview.value = null;
  },
);

const timesOf = (item: TimeGridItem) =>
  preview.value?.id === item.id
    ? { start: preview.value.start, end: preview.value.end }
    : { start: item.start, end: item.end };

const blocksOf = (column: string) => {
  const items = props.items.filter((item) => item.column === column);
  const lanes = layoutLanes(items);
  return items.map((item) => {
    const { start, end } = timesOf(item);
    const place = lanes.get(item.id) ?? { lane: 0, lanes: 1 };
    const width = 100 / place.lanes;
    const height = Math.max((end - start) * pixelsPerMinute.value - 2, 14);
    return {
      item,
      start,
      end,
      // lines of small text (16 px) that fit into the block beside its padding
      lines: Math.max(1, Math.floor((height - 8) / 16)),
      active: preview.value?.id === item.id,
      style: {
        top: `${(start - props.windowStart) * pixelsPerMinute.value}px`,
        height: `${height}px`,
        left: `calc(${place.lane * width}% + 2px)`,
        width: `calc(${width}% - 4px)`,
      },
    };
  });
};

// hatched rest of the slot before the start and after the end of a block, if they are off the grid
const cutsOf = (column: string) =>
  blocksOf(column).flatMap((entry) => {
    const cuts = [];
    const offset = (minute: number) =>
      (minute - props.windowStart) % props.slotMinutes;
    const box = (from: number, to: number, key: string) => ({
      key,
      style: {
        top: `${(from - props.windowStart) * pixelsPerMinute.value}px`,
        height: `${(to - from) * pixelsPerMinute.value}px`,
        left: entry.style.left,
        width: entry.style.width,
      },
    });
    if (offset(entry.start) !== 0) {
      cuts.push(
        box(
          entry.start - offset(entry.start),
          entry.start,
          `${entry.item.id}-a`,
        ),
      );
    }
    if (offset(entry.end) !== 0) {
      const next = Math.min(
        entry.end - offset(entry.end) + props.slotMinutes,
        props.windowEnd,
      );
      cuts.push(box(entry.end, next, `${entry.item.id}-b`));
    }
    return cuts;
  });

/* ---------- pointer ---------- */

type Drag = {
  kind: "move" | "top" | "bottom" | "create";
  pointerId: number;
  id: Id | null;
  column: string;
  y0: number;
  start: number;
  end: number;
  // for "create": top of the column on the screen
  top: number;
  // a drag of the mouse starts only after a few pixels; on touch after the long press
  started: boolean;
  target: string | null;
};

let drag: Drag | null = null;
let pressTimer: ReturnType<typeof setTimeout> | null = null;

const step = (event: { altKey: boolean }) =>
  event.altKey ? props.snapMinutes : props.slotMinutes;
const clamp = (value: number, min: number, max: number) =>
  Math.min(max, Math.max(min, value));

// once lifted on touch, the page must not scroll under the finger
const blockScroll = (event: TouchEvent) => event.preventDefault();

const startDrag = () => {
  if (!drag) {
    return;
  }
  drag.started = true;
  emit("busy", true);
  document.addEventListener("touchmove", blockScroll, { passive: false });
  if (drag.kind === "create") {
    creating.value = { column: drag.column, start: drag.start, end: drag.end };
  } else if (drag.id !== null) {
    preview.value = { id: drag.id, start: drag.start, end: drag.end };
  }
};

const listen = () => {
  window.addEventListener("pointermove", onMove);
  window.addEventListener("pointerup", onUp);
  window.addEventListener("pointercancel", onCancel);
};

const stopListening = () => {
  window.removeEventListener("pointermove", onMove);
  window.removeEventListener("pointerup", onUp);
  window.removeEventListener("pointercancel", onCancel);
  document.removeEventListener("touchmove", blockScroll);
  if (pressTimer) {
    clearTimeout(pressTimer);
    pressTimer = null;
  }
};

const onItemDown = (event: PointerEvent, item: TimeGridItem) => {
  if (props.mode !== "edit" || event.button > 0) {
    return;
  }
  const handle = (event.target as HTMLElement).dataset.handle as
    "top" | "bottom" | undefined;
  drag = {
    kind: handle ?? "move",
    pointerId: event.pointerId,
    id: item.id,
    column: item.column,
    y0: event.clientY,
    start: item.start,
    end: item.end,
    top: 0,
    started: false,
    target: null,
  };
  if (event.pointerType !== "mouse" && !handle) {
    pressTimer = setTimeout(startDrag, 350);
  } else if (handle) {
    startDrag();
  }
  listen();
};

const onColumnDown = (event: PointerEvent, column: string) => {
  if (props.mode !== "edit" || event.button > 0) {
    return;
  }
  selected.value = null;
  const top = (event.currentTarget as HTMLElement).getBoundingClientRect().top;
  const minute =
    props.windowStart + (event.clientY - top) / pixelsPerMinute.value;
  const start = clamp(
    props.windowStart +
      Math.floor((minute - props.windowStart) / props.slotMinutes) *
        props.slotMinutes,
    props.windowStart,
    props.windowEnd - props.snapMinutes,
  );
  drag = {
    kind: "create",
    pointerId: event.pointerId,
    id: null,
    column,
    y0: event.clientY,
    start,
    end: Math.min(start + props.slotMinutes, props.windowEnd),
    top,
    started: false,
    target: null,
  };
  if (event.pointerType === "mouse") {
    startDrag();
  } else {
    pressTimer = setTimeout(startDrag, 350);
  }
  listen();
};

const onMove = (event: PointerEvent) => {
  if (!drag || event.pointerId !== drag.pointerId) {
    return;
  }
  const distance = event.clientY - drag.y0;
  if (!drag.started) {
    // touch: moving before the long press is a swipe; mouse: start after a few pixels
    if (event.pointerType !== "mouse") {
      if (Math.abs(distance) > 8) {
        drag = null;
        stopListening();
      }
      return;
    }
    if (Math.abs(distance) < 4) {
      return;
    }
    startDrag();
  }
  const minutes = distance / pixelsPerMinute.value;
  const size = step(event);
  const { windowStart, windowEnd } = props;

  if (drag.kind === "create") {
    const at = windowStart + (event.clientY - drag.top) / pixelsPerMinute.value;
    const end = clamp(
      snap(at, windowStart, size),
      drag.start + size,
      windowEnd,
    );
    creating.value = { column: drag.column, start: drag.start, end };
    return;
  }
  const length = drag.end - drag.start;
  let start = drag.start;
  let end = drag.end;
  if (drag.kind === "move") {
    // the distance snaps, so a block that ends inside a slot keeps doing so
    start = clamp(
      drag.start + Math.round(minutes / size) * size,
      windowStart,
      windowEnd - length,
    );
    end = start + length;
  } else if (drag.kind === "bottom") {
    end = clamp(
      snap(drag.end + minutes, windowStart, size),
      drag.start + props.snapMinutes,
      windowEnd,
    );
  } else {
    start = clamp(
      snap(drag.start + minutes, windowStart, size),
      windowStart,
      drag.end - props.snapMinutes,
    );
  }
  preview.value = { id: drag.id!, start, end };

  if (drag.kind === "move" && props.dropKey) {
    drag.target = findDropTarget(props.dropKey, event.clientX, event.clientY);
    highlightDropTarget(props.dropKey, drag.target);
  }
};

const finish = () => {
  if (props.dropKey) {
    highlightDropTarget(props.dropKey, null);
  }
  emit("busy", false);
};

const onUp = (event: PointerEvent) => {
  if (!drag || event.pointerId !== drag.pointerId) {
    return;
  }
  const current = drag;
  drag = null;
  stopListening();

  if (!current.started) {
    // a click or tap without dragging
    if (current.kind === "move" && current.id !== null) {
      if (event.pointerType === "mouse" || selected.value === current.id) {
        selected.value = null;
        emit("open", current.id);
      } else {
        selected.value = current.id;
      }
    } else if (current.kind === "create" && event.pointerType === "mouse") {
      emit("create", {
        column: current.column,
        start: current.start,
        end: current.end,
      });
    }
    return;
  }

  if (current.kind === "create") {
    const created = creating.value;
    creating.value = null;
    finish();
    if (created) {
      emit("create", created);
    }
    return;
  }
  const moved = preview.value;
  finish();
  if (current.target && current.id !== null) {
    emit("drop", { id: current.id, target: current.target });
    return;
  }
  if (!moved || (moved.start === current.start && moved.end === current.end)) {
    preview.value = null;
    return;
  }
  emit(current.kind === "move" ? "move" : "resize", {
    id: moved.id,
    start: moved.start,
    end: moved.end,
  });
  // if the page keeps the items (e.g. it refused), the block goes back
  setTimeout(() => {
    if (preview.value?.id === moved.id) {
      preview.value = null;
    }
  }, 5000);
};

const onCancel = () => {
  drag = null;
  preview.value = null;
  creating.value = null;
  stopListening();
  finish();
};

onBeforeUnmount(stopListening);

/* ---------- keys ---------- */

const onItemKey = (event: KeyboardEvent, item: TimeGridItem) => {
  if (props.mode === "readonly") {
    return;
  }
  if (event.key === "Enter" || event.key === " ") {
    event.preventDefault();
    emit("open", item.id);
    return;
  }
  if (props.mode !== "edit") {
    return;
  }
  if (event.key === "Delete" || event.key === "Backspace") {
    event.preventDefault();
    emit("remove", item.id);
    return;
  }
  if (event.key !== "ArrowUp" && event.key !== "ArrowDown") {
    return;
  }
  event.preventDefault();
  const size = (event.key === "ArrowUp" ? -1 : 1) * step(event);
  if (event.shiftKey) {
    const end = clamp(
      item.end + size,
      item.start + props.snapMinutes,
      props.windowEnd,
    );
    if (end !== item.end) {
      spoken.value = `${item.label} endet jetzt um ${clock(end)}.`;
      emit("resize", { id: item.id, start: item.start, end });
    }
    return;
  }
  const start = clamp(
    item.start + size,
    props.windowStart,
    props.windowEnd - (item.end - item.start),
  );
  if (start !== item.start) {
    const end = start + item.end - item.start;
    spoken.value = `${item.label} jetzt ${clock(start)} bis ${clock(end)}.`;
    emit("move", { id: item.id, start, end });
  }
};

defineExpose({ clock });
</script>
