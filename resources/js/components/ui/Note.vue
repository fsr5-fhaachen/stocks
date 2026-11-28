<template>
  <p
    :class="[
      'flex items-start gap-1.5',
      size === 'xs' ? 'text-xs' : 'text-sm',
      tones[tone],
    ]"
  >
    <FontAwesomeIcon
      :icon="['fas', icon ?? icons[tone]]"
      :class="['shrink-0', size === 'xs' ? 'mt-px' : 'mt-0.5']"
      aria-hidden="true"
    />
    <span class="min-w-0 break-words"><slot /></span>
  </p>
</template>

<script setup lang="ts">
/**
 * State line with icon, one meaning per colour everywhere (documentation/DECISIONS.md):
 * "danger" a defect, damage or loss (also one noted at the issue), "warning" a hint without damage
 * (unchecked, stays here, rest, pack pin check, missing already when it left), "success" done,
 * "info" neutral. Form errors stay with the fields (UiInput).
 */
withDefaults(
  defineProps<{
    tone?: "danger" | "warning" | "success" | "info";
    icon?: string | null;
    size?: "xs" | "sm";
  }>(),
  { tone: "warning", icon: null, size: "sm" },
);

const tones = {
  danger: "text-red-700 dark:text-red-400",
  warning: "text-yellow-800 dark:text-yellow-300",
  success: "text-green-700 dark:text-green-400",
  info: "text-ink-muted",
};
const icons = {
  danger: "triangle-exclamation",
  warning: "circle-info",
  success: "circle-check",
  info: "circle-info",
};
</script>
