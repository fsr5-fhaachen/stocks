<template>
  <nav
    class="-mx-4 mb-6 flex gap-1 overflow-y-hidden overflow-x-auto border-b border-line px-4 [scrollbar-width:thin] sm:mx-0 sm:px-0"
    :aria-label="label"
  >
    <InertiaLink
      v-for="tab in tabs"
      :key="tab.key"
      :href="tab.href"
      preserve-scroll
      :aria-current="tab.key === current ? 'page' : undefined"
      :class="[
        '-mb-px flex min-h-11 shrink-0 items-center gap-2 border-b-2 px-3 py-2 text-sm font-medium',
        tab.key === current
          ? 'border-accent text-accent'
          : 'border-transparent text-ink-muted hover:text-ink',
      ]"
    >
      <FontAwesomeIcon v-if="tab.icon" :icon="['fas', tab.icon]" />
      {{ tab.title }}
      <span
        v-if="tab.count !== undefined && tab.count !== null"
        class="rounded-full bg-surface-muted px-2 text-xs text-ink-muted ring-1 ring-line"
        >{{ tab.count }}</span
      >
      <span
        v-if="tab.module"
        class="text-xs font-normal text-ink-muted"
        :title="`Reiter kommt vom Modul ${tab.module}`"
        >· {{ tab.module }}</span
      >
    </InertiaLink>
  </nav>
</template>

<script setup lang="ts">
import { Link as InertiaLink } from "@inertiajs/vue3";

export type UiTab = {
  key: string;
  title: string;
  href: string;
  icon?: string | null;
  count?: number | null;
  // name of the module the tab comes from, shown small beside the title
  module?: string | null;
};

/**
 * Tabs of a page as links: every tab has its own address, so it can be bookmarked and the
 * browser's back button works. The page renders the content of the current tab.
 */
defineProps<{
  tabs: UiTab[];
  current: string;
  label?: string;
}>();
</script>
