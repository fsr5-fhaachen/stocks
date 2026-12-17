<template>
  <Head :title="event ?? 'Schichtplan'" />
  <UiCard>
    <p class="text-sm text-ink-muted">Schichtplan</p>
    <h1 v-if="event" class="text-2xl font-bold tracking-tight">{{ event }}</h1>
    <p class="mt-3">{{ reason }}</p>
    <p v-if="contact" class="mt-3 text-sm text-ink-muted">
      Fragen? Sprich {{ contact }} aus der Orga an. Wer schon angemeldet ist,
      nutzt den persönlichen Link aus der Mail.
    </p>
  </UiCard>
</template>

<script setup lang="ts">
import { Head } from "@inertiajs/vue3";
import PublicLayout from "@/layouts/PublicLayout.vue";

/**
 * The signup is not open (blocked, after the deadline, event over), or the helper signed off.
 */
defineOptions({ layout: PublicLayout });
defineProps<{ event: string | null; contact: string | null; reason: string }>();
</script>
