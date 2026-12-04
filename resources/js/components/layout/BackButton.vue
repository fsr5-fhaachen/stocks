<template>
  <UiButton
    v-if="visible"
    variant="ghost"
    size="sm"
    icon="chevron-left"
    class="-ml-2.5 mb-2"
    @click="back"
  >
    Zurück
  </UiButton>
</template>

<script setup lang="ts">
/**
 * "Zurück" above the title of every page of the logged in area: back in the history of the tab,
 * without one a level up (useBackNavigation). The kiosk has its own in its header.
 */
const { visible, back } = useBackNavigation();
</script>
