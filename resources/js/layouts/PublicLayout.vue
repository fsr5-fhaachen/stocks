<template>
  <div class="min-h-screen">
    <header
      class="flex h-14 items-center justify-between border-b border-line bg-surface px-4"
    >
      <span class="font-bold tracking-tight"><LayoutBrand /></span>
      <UiColorModeButton />
    </header>
    <main :class="['mx-auto px-4 py-6', wide ? 'max-w-6xl' : 'max-w-2xl']">
      <UiFlash />
      <slot />
    </main>
    <!-- pages with a fixed bar at the bottom (catalog) keep the legal links above it -->
    <footer
      :class="[
        'flex justify-center gap-4 text-sm',
        bottomBar ? 'pb-28 lg:pb-8' : 'pb-8',
      ]"
    >
      <UiLink
        v-if="organization.imprint_url"
        :href="organization.imprint_url"
        variant="muted"
      >
        Impressum
      </UiLink>
      <UiLink
        v-if="organization.privacy_url"
        :href="organization.privacy_url"
        variant="muted"
      >
        Datenschutz
      </UiLink>
    </footer>
  </div>
</template>

<script setup lang="ts">
import { computed } from "vue";
import { usePage } from "@inertiajs/vue3";

/**
 * Layout of the public pages (scanned labels, borrower page, public loan page): brand on top, no
 * menu. "wide" for the catalog, e.g. defineOptions({ layout: [PublicLayout, { wide: true }] });
 * "bottomBar" when the page has a fixed bar at the bottom.
 */
defineProps<{ wide?: boolean; bottomBar?: boolean }>();
const page = usePage<SharedProps>();
const organization = computed(() => page.props.organization);
</script>
