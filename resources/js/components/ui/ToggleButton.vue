<template>
  <button
    type="button"
    :aria-pressed="model"
    :disabled="disabled"
    :class="[
      'inline-flex min-h-[44px] select-none items-center justify-center gap-2 rounded-md px-3 text-sm font-medium ring-1 ring-inset transition-colors touch-manipulation focus:outline-none focus-visible:ring-2 focus-visible:ring-accent disabled:cursor-not-allowed disabled:opacity-50 [@media(pointer:fine)]:min-h-[36px]',
      model
        ? pressed[variant]
        : 'bg-surface text-ink-muted ring-line hover:bg-surface-muted hover:text-ink',
    ]"
    @click="model = !model"
  >
    <FontAwesomeIcon v-if="icon" :icon="['fas', icon]" />
    <slot>{{ label }}</slot>
  </button>
</template>

<script setup lang="ts">
/**
 * Button that stays pressed (on/off), e.g. "fehlt" at a component. Big enough for fingers, smaller
 * with a mouse. The model is the state; the colour of the pressed state follows "variant".
 */
withDefaults(
  defineProps<{
    label?: string;
    icon?: string | null;
    variant?: "accent" | "warning" | "danger";
    disabled?: boolean;
  }>(),
  { label: "", icon: null, variant: "accent", disabled: false },
);
const model = defineModel<boolean>({ default: false });

const pressed = {
  accent: "bg-accent/10 text-accent ring-accent/40",
  warning:
    "bg-yellow-50 text-yellow-800 ring-yellow-600/40 dark:bg-yellow-950 dark:text-yellow-300",
  danger:
    "bg-red-50 text-red-700 ring-red-600/40 dark:bg-red-950 dark:text-red-300",
};
</script>
