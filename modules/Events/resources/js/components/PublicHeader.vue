<template>
  <header class="mb-6">
    <p class="text-sm text-ink-muted">Schichtplan</p>
    <h1 class="text-2xl font-bold tracking-tight">{{ plan.event.name }}</h1>
    <p class="mt-1 text-sm text-ink-muted">
      {{ formatDay(plan.event.starts_at) }}
      <template v-if="!sameDay"
        >bis {{ formatDay(plan.event.ends_at) }}</template
      >
      <template v-if="plan.event.place"> · {{ plan.event.place }}</template>
    </p>
  </header>
</template>

<script setup lang="ts">
import { computed } from "vue";
import type { PublicPlan } from "../http";

/**
 * Head of the public pages of a shift plan: name, days and place of the event.
 */
const props = defineProps<{ plan: PublicPlan }>();

const formatDay = (value: string) =>
  new Date(value).toLocaleDateString("de-DE", {
    weekday: "short",
    day: "2-digit",
    month: "2-digit",
    year: "numeric",
  });

const sameDay = computed(
  () =>
    props.plan.event.starts_at.slice(0, 10) ===
    props.plan.event.ends_at.slice(0, 10),
);
</script>
