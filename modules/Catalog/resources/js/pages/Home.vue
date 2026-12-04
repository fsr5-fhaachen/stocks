<template>
  <Head title="Verleih" />
  <div class="space-y-6">
    <div class="space-y-2 text-center">
      <h1 class="text-2xl font-bold tracking-tight">{{ organization.name }}</h1>
      <p v-if="intro" class="whitespace-pre-line text-ink-muted">{{ intro }}</p>
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
      <UiCard v-for="portal in portals" :key="portal.key" :title="portal.label">
        <div class="space-y-3">
          <p class="text-sm text-ink-muted">
            {{
              portal.key === "public"
                ? "Für Studierende und alle anderen: Stöbern, freie Zeiten sehen und anfragen."
                : "Für Fachschaftsräte, mit dem Passwort, das ihr von uns bekommen habt."
            }}
          </p>
          <UiButton
            v-if="portal.open"
            :href="portal.path"
            :icon="portal.key === 'councils' ? 'lock' : 'basket-shopping'"
            class="w-full"
            >Zum Verleih</UiButton
          >
          <UiBadge v-else>Gerade nicht erreichbar</UiBadge>
        </div>
      </UiCard>
    </div>

    <div class="flex flex-wrap justify-center gap-3">
      <UiButton href="/login" variant="secondary" icon="right-to-bracket"
        >Anmelden</UiButton
      >
      <UiButton
        v-if="website"
        :href="website"
        variant="ghost"
        icon="arrow-up-right-from-square"
        external
        >Zur Webseite</UiButton
      >
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed } from "vue";
import { Head, usePage } from "@inertiajs/vue3";
import PublicLayout from "@/layouts/PublicLayout.vue";

/**
 * Start page of guests on "/": the two portals (or that they are offline), the login and the web
 * page of the organization.
 */
defineOptions({ layout: PublicLayout });
defineProps<{
  intro: string | null;
  website: string | null;
  portals: { key: string; label: string; path: string; open: boolean }[];
}>();

const page = usePage<SharedProps>();
const organization = computed(() => page.props.organization);
</script>
