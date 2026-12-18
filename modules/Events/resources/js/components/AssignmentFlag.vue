<template>
  <span
    v-if="flag"
    :class="['inline-flex items-center gap-1 text-xs', styles[flag].class]"
    :title="styles[flag].text"
  >
    <FontAwesomeIcon :icon="['fas', styles[flag].icon]" />
    <span :class="compact ? 'sr-only' : ''">{{ styles[flag].text }}</span>
  </span>
</template>

<script setup lang="ts">
import type { AssignedHelper } from "../http";

/**
 * Mark beside an assigned person: wish (thumbs-up), refuses (thumbs-down), part of or no time
 * (clock). "compact" shows the icon only.
 */
defineProps<{ flag: AssignedHelper["flag"]; compact?: boolean }>();

const styles = {
  want: { icon: "thumbs-up", text: "Wunsch", class: "text-accent" },
  avoid: {
    icon: "thumbs-down",
    text: "Will nicht",
    class: "text-red-600 dark:text-red-400",
  },
  partial: {
    icon: "clock",
    text: "Nur teilweise Zeit",
    class: "text-yellow-700 dark:text-yellow-400",
  },
  no_time: {
    icon: "clock",
    text: "Keine Zeit eingetragen",
    class: "text-red-600 dark:text-red-400",
  },
};
</script>
