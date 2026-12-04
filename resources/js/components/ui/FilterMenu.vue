<template>
  <Popover
    v-slot="{ open, close }"
    :class="['relative', block ? 'w-full' : 'shrink-0']"
  >
    <PopoverButton
      ref="button"
      :class="[
        'inline-flex min-h-[44px] items-center gap-1.5 whitespace-nowrap rounded-full px-4 text-sm ring-1 ring-inset transition-colors touch-manipulation focus:outline-none focus-visible:ring-2 focus-visible:ring-accent [@media(pointer:fine)]:min-h-[36px]',
        block ? 'w-full justify-center' : '',
        count > 0
          ? 'bg-accent/10 font-medium text-accent ring-accent/50'
          : 'bg-surface text-ink ring-line hover:bg-surface-muted',
      ]"
      @click="place"
    >
      <FontAwesomeIcon v-if="icon" :icon="['fas', icon]" aria-hidden="true" />
      {{ label }}<template v-if="count > 0"> ({{ count }})</template>
      <FontAwesomeIcon
        :icon="['fas', 'chevron-down']"
        :class="['text-xs transition-transform', open ? 'rotate-180' : '']"
        aria-hidden="true"
      />
    </PopoverButton>

    <!-- phones: a sheet from below over a dark background; wider screens: a panel below the button -->
    <PopoverOverlay class="fixed inset-0 z-30 bg-black/40 sm:hidden" />
    <transition
      enter-active-class="transition duration-150 ease-out"
      enter-from-class="translate-y-4 opacity-0 sm:translate-y-1"
      enter-to-class="translate-y-0 opacity-100"
      leave-active-class="transition duration-100 ease-in"
      leave-from-class="opacity-100"
      leave-to-class="opacity-0"
    >
      <PopoverPanel
        class="fixed inset-x-0 bottom-0 z-40 flex max-h-[85vh] flex-col rounded-t-2xl bg-surface shadow-xl ring-1 ring-line sm:absolute sm:inset-x-auto sm:bottom-auto sm:left-[var(--panel-left)] sm:top-full sm:mt-2 sm:max-h-[70vh] sm:rounded-lg"
        :style="{ '--panel-width': `${width}px`, '--panel-left': `${left}px` }"
      >
        <div class="sm:w-[var(--panel-width)]">
          <!-- handle and title on phones -->
          <div
            class="flex items-center justify-between border-b border-line px-4 py-3 sm:hidden"
          >
            <p class="text-base font-semibold">{{ label }}</p>
            <button
              type="button"
              class="flex h-11 w-11 items-center justify-center rounded-full text-ink-muted hover:bg-surface-muted"
              aria-label="Schließen"
              @click="close()"
            >
              <FontAwesomeIcon :icon="['fas', 'xmark']" />
            </button>
          </div>
          <div
            class="max-h-[60vh] space-y-5 overflow-y-auto p-4 sm:max-h-[55vh]"
          >
            <slot />
          </div>
          <div
            class="flex items-center justify-between gap-2 border-t border-line px-4 py-3"
          >
            <UiButton v-if="count > 0" variant="ghost" @click="$emit('reset')">
              Zurücksetzen
            </UiButton>
            <span v-else />
            <UiButton @click="close()">{{ doneLabel }}</UiButton>
          </div>
        </div>
      </PopoverPanel>
    </transition>
  </Popover>
</template>

<script setup lang="ts">
import { ref } from "vue";
import {
  Popover,
  PopoverButton,
  PopoverOverlay,
  PopoverPanel,
} from "@headlessui/vue";

/**
 * One filter as a button that opens its choice, like the filter bar of shops: a panel below the
 * button on wider screens (it opens towards the side with room and never wider than the window),
 * a sheet from below on phones. The button shows how many values are chosen and is coloured then;
 * "Zurücksetzen" clears this filter (event "reset"), the button at the bottom closes. Changes
 * inside apply at once, the page decides.
 */
const props = withDefaults(
  defineProps<{
    label: string;
    // chosen values of this filter, 0 for none
    count?: number;
    icon?: string | null;
    // wider panel, e.g. several groups
    wide?: boolean;
    // full width button, e.g. "Filter" on phones
    block?: boolean;
    doneLabel?: string;
  }>(),
  { count: 0, icon: null, wide: false, block: false, doneLabel: "Fertig" },
);
defineEmits<{ reset: [] }>();

// width and side of the panel, measured when it opens
const button = ref<{ $el: HTMLElement } | null>(null);
const width = ref(props.wide ? 448 : 320);
// offset of the panel from the left edge of the button, so it stays inside the window
const left = ref(0);
const place = () => {
  const element = button.value?.$el;
  if (!element) {
    return;
  }
  const margin = 16;
  const rect = element.getBoundingClientRect();
  width.value = Math.min(
    props.wide ? 448 : 320,
    window.innerWidth - 2 * margin,
  );
  // shifted to the left as far as needed to end inside the window, never past its left edge
  const overflow = rect.left + width.value - (window.innerWidth - margin);
  left.value = -Math.min(Math.max(0, overflow), rect.left - margin);
};
</script>
