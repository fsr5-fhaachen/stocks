<template>
  <div
    role="radiogroup"
    :aria-label="label"
    class="grid auto-cols-fr grid-flow-col gap-1 rounded-lg bg-surface-muted p-1 ring-1 ring-inset ring-line"
  >
    <button
      v-for="option in options"
      :key="option.value"
      type="button"
      role="radio"
      :aria-checked="model === option.value"
      :disabled="disabled || option.disabled"
      :class="[
        'flex min-h-[44px] items-center justify-center gap-2 rounded-md px-3 py-1 text-center text-sm font-medium leading-tight transition-colors touch-manipulation focus:outline-none focus-visible:ring-2 focus-visible:ring-accent disabled:cursor-not-allowed disabled:opacity-50 [@media(pointer:fine)]:min-h-[36px]',
        model === option.value
          ? selectedTone(option.tone)
          : 'text-ink-muted hover:text-ink',
      ]"
      @click="model = option.value"
    >
      <FontAwesomeIcon
        v-if="option.icon"
        :icon="['fas', option.icon]"
        aria-hidden="true"
      />
      {{ option.label }}
    </button>
  </div>
</template>

<script setup lang="ts">
/**
 * Switch between a few ways of a page (segmented control), e.g. "Neu anlegen" and "Mengenartikel
 * nachbuchen" at "Erfassen". Equal parts across the width, big enough for fingers.
 */
defineProps<{
  label: string;
  options: {
    value: string;
    label: string;
    icon?: string;
    // colour of the chosen option, e.g. "Will gar nicht" red, "Will ich haben" accent
    tone?: "danger" | "accent";
    disabled?: boolean;
  }[];
  disabled?: boolean;
}>();
const model = defineModel<string>({ required: true });

const selectedTone = (tone?: "danger" | "accent") =>
  tone === "danger"
    ? "bg-red-600 text-white shadow dark:bg-red-700"
    : tone === "accent"
      ? "bg-accent text-white shadow"
      : "bg-surface text-ink shadow ring-1 ring-line";
</script>
