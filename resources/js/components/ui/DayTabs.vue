<template>
  <div
    role="tablist"
    :aria-label="label"
    class="flex gap-1 overflow-x-auto rounded-lg bg-surface-muted p-1 ring-1 ring-inset ring-line"
  >
    <button
      v-for="day in days"
      :key="day.key"
      :ref="(element) => setTarget(day.key, element as HTMLElement | null)"
      type="button"
      role="tab"
      :aria-selected="day.key === model"
      :tabindex="day.key === model ? 0 : -1"
      :class="[
        'flex min-h-11 shrink-0 flex-col items-start rounded-md px-3 py-1.5 text-left text-sm data-[drop-over]:ring-2 data-[drop-over]:ring-accent',
        day.key === model
          ? 'bg-surface font-semibold text-ink shadow-sm ring-1 ring-line'
          : 'text-ink-muted hover:text-ink',
      ]"
      @click="model = day.key"
      @keydown="onKeydown($event, day.key)"
    >
      <span class="flex items-center gap-2">
        {{ day.label }}
        <span
          v-if="day.count !== undefined && day.count !== null"
          class="rounded-full bg-surface-muted px-1.5 text-xs font-normal text-ink-muted ring-1 ring-line"
          >{{ day.count }}</span
        >
      </span>
      <span v-if="day.sub" class="text-xs font-normal text-ink-muted">{{
        day.sub
      }}</span>
    </button>
  </div>
</template>

<script setup lang="ts">
import { nextTick, onBeforeUnmount } from "vue";
import { registerDropTarget } from "../../composables/useDropTargets";

export type UiDay = {
  key: string;
  label: string;
  // second line, e.g. the time window "08:00–24:00"
  sub?: string | null;
  count?: number | null;
};

/**
 * Days as tabs (one is chosen), e.g. the days of a shift plan. With "dropKey" every day is a
 * target for blocks dragged out of UiTimeGrid with the same key (move a shift to another day).
 */
const props = withDefaults(
  defineProps<{
    days: UiDay[];
    label?: string;
    dropKey?: string | null;
  }>(),
  { label: "Tage", dropKey: null },
);
const model = defineModel<string>({ required: true });

const unregister = new Map<string, () => void>();
const setTarget = (key: string, element: HTMLElement | null) => {
  unregister.get(key)?.();
  unregister.delete(key);
  if (element && props.dropKey) {
    unregister.set(key, registerDropTarget(props.dropKey, key, element));
  }
};
onBeforeUnmount(() => unregister.forEach((stop) => stop()));

// arrow keys move between the days, as with tabs
const onKeydown = async (event: KeyboardEvent, key: string) => {
  const index = props.days.findIndex((day) => day.key === key);
  const next =
    event.key === "ArrowRight"
      ? index + 1
      : event.key === "ArrowLeft"
        ? index - 1
        : null;
  if (next === null || next < 0 || next >= props.days.length) {
    return;
  }
  event.preventDefault();
  const list = (event.currentTarget as HTMLElement).parentElement;
  model.value = props.days[next].key;
  await nextTick();
  (list?.children[next] as HTMLElement | undefined)?.focus();
};
</script>
