<template>
  <Head :title="portal" />
  <UiCard>
    <UiEmptyState
      icon="power-off"
      :title="`${portal} ist gerade nicht erreichbar`"
      description="Schau später noch einmal vorbei oder schreib uns direkt."
    >
      <UiButton href="/" variant="secondary" icon="house"
        >Zur Startseite</UiButton
      >
    </UiEmptyState>
  </UiCard>
</template>

<script setup lang="ts">
import { Head } from "@inertiajs/vue3";
import PublicLayout from "@/layouts/PublicLayout.vue";

/**
 * A portal that is switched off.
 */
defineOptions({ layout: PublicLayout });
defineProps<{ portal: string }>();
</script>
