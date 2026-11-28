<template>
  <label
    :class="['relative flex items-center gap-2 text-sm', block ? 'w-full' : '']"
  >
    <span class="sr-only">Sortieren</span>
    <FontAwesomeIcon
      :icon="['fas', 'arrow-down-short-wide']"
      class="pointer-events-none absolute left-3 text-ink-muted"
      aria-hidden="true"
    />
    <select
      :value="model"
      :class="[
        'min-h-[44px] rounded-full border-0 bg-surface py-1.5 pl-9 pr-9 text-sm text-ink ring-1 ring-inset ring-line focus:ring-2 focus:ring-inset focus:ring-accent [@media(pointer:fine)]:min-h-[36px]',
        block ? 'w-full' : '',
      ]"
      @change="model = ($event.target as HTMLSelectElement).value"
    >
      <option
        v-for="option in options"
        :key="option.value"
        :value="option.value"
      >
        {{ option.label }}
      </option>
    </select>
  </label>
</template>

<script setup lang="ts">
export type SortOption = {
  // "<sort key>:<asc|desc>", e.g. "created:desc"; "" for the default order of the list
  value: string;
  label: string;
};

/**
 * "Sortieren nach" like on shops: one list of sensible orders (e.g. "Neueste zuerst") instead of
 * column heads, which phones do not show. Looks like the filter buttons (UiFilterMenu); "block"
 * for a full width button on phones. The page turns the value into sort and direction.
 */
withDefaults(defineProps<{ options: SortOption[]; block?: boolean }>(), {
  block: false,
});
const model = defineModel<string>({ default: "" });
</script>
