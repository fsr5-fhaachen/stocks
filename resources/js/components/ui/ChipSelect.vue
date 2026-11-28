<template>
  <fieldset>
    <legend :class="hideLabel ? 'sr-only' : 'mb-2 text-sm font-medium'">
      {{ label }}
    </legend>
    <div class="flex flex-wrap gap-2">
      <button
        v-for="option in options"
        :key="String(option.value)"
        type="button"
        :aria-pressed="isOn(option.value)"
        :class="[
          'inline-flex min-h-[44px] select-none items-center gap-1.5 rounded-full px-3.5 text-sm ring-1 ring-inset transition-colors touch-manipulation focus:outline-none focus-visible:ring-2 focus-visible:ring-accent [@media(pointer:fine)]:min-h-[34px]',
          isOn(option.value)
            ? 'bg-accent/10 font-medium text-accent ring-accent/50'
            : 'bg-surface text-ink ring-line hover:bg-surface-muted',
        ]"
        @click="toggle(option.value)"
      >
        <FontAwesomeIcon
          v-if="isOn(option.value)"
          :icon="['fas', 'check']"
          class="text-xs"
          aria-hidden="true"
        />
        {{ option.label }}
      </button>
    </div>
  </fieldset>
</template>

<script setup lang="ts">
type Value = string | number;

/**
 * Choice as chips, like the filters of shops: "multiple" keeps a list of values, otherwise one
 * value (tapping the chosen one again takes it back). Chips are big enough for fingers.
 */
const props = withDefaults(
  defineProps<{
    label: string;
    options: { value: Value; label: string }[];
    multiple?: boolean;
    // heading only for screen readers (e.g. inside UiFilterMenu, which names the filter)
    hideLabel?: boolean;
  }>(),
  { multiple: false, hideLabel: false },
);
const model = defineModel<Value | Value[] | null>({ default: null });

const isOn = (value: Value) =>
  Array.isArray(model.value)
    ? model.value.map(String).includes(String(value))
    : model.value !== null && String(model.value) === String(value);

const toggle = (value: Value) => {
  if (props.multiple) {
    const list = Array.isArray(model.value) ? model.value : [];
    model.value = isOn(value)
      ? list.filter((entry) => String(entry) !== String(value))
      : [...list, value];
  } else {
    model.value = isOn(value) ? null : value;
  }
};
</script>
