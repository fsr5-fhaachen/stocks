<template>
  <div class="space-y-1">
    <UiSelect
      v-if="group.type === 'select'"
      :model-value="value as string | number | null"
      :label="group.label"
      :options="group.options"
      :placeholder="group.placeholder ?? 'Alle'"
      @update:model-value="$emit('update', $event)"
    />
    <UiChipSelect
      v-else
      :model-value="value"
      :label="group.label"
      :hide-label="hideLabel"
      :options="group.options"
      :multiple="group.multiple"
      @update:model-value="$emit('update', $event)"
    />
    <p v-if="group.hint" class="text-xs text-ink-muted">{{ group.hint }}</p>
  </div>
</template>

<script setup lang="ts">
export type FilterValue = string | number | null | (string | number)[];
export type FilterGroup = {
  // query parameter
  key: string;
  label: string;
  // chips (one or several values) or a select for long lists (categories, places)
  type: "chips" | "select";
  multiple?: boolean;
  options: { value: string | number; label: string }[];
  placeholder?: string;
  hint?: string;
  // shown under "Mehr" on wider screens
  more?: boolean;
  // text before the value in the chip of an active filter, e.g. "Ort: R01"
  prefix?: string;
};

/**
 * One filter group of a list, described by a FilterGroup: chips or a select. Lists describe their
 * filters once and show them in UiFilterMenu (one button each, or all in the sheet on phones).
 */
withDefaults(
  defineProps<{
    group: FilterGroup;
    value: FilterValue;
    hideLabel?: boolean;
  }>(),
  { hideLabel: false },
);
defineEmits<{ update: [value: FilterValue] }>();
</script>
