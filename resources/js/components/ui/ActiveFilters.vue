<template>
  <div v-if="chips.length" class="flex flex-wrap items-center gap-2">
    <button
      v-for="chip in chips"
      :key="chip.id"
      type="button"
      class="inline-flex min-h-[36px] items-center gap-2 rounded-full bg-accent/10 py-1 pl-3 pr-2 text-sm text-accent ring-1 ring-inset ring-accent/40 transition-colors touch-manipulation hover:bg-accent/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent"
      :aria-label="`Filter ${chip.label} entfernen`"
      @click="$emit('remove', chip)"
    >
      <span>{{ chip.label }}</span>
      <FontAwesomeIcon :icon="['fas', 'xmark']" aria-hidden="true" />
    </button>
    <button
      type="button"
      class="min-h-[36px] px-2 text-sm font-medium text-ink-muted underline hover:text-ink"
      @click="$emit('reset')"
    >
      Alle zurücksetzen
    </button>
  </div>
</template>

<script setup lang="ts">
export type FilterChip = {
  // unique per chip, e.g. "condition:3"
  id: string;
  // what the page needs to take it back, e.g. the filter key and the value
  key: string;
  value?: string | number;
  label: string;
};

/**
 * The active filters as chips with "×", like on shops, and "Alle zurücksetzen". The page decides
 * what a chip means; "remove" gives the chip back.
 */
defineProps<{ chips: FilterChip[] }>();
defineEmits<{ remove: [chip: FilterChip]; reset: [] }>();
</script>
