<template>
  <UiCard title="Öffentliche Seite">
    <div v-if="data" class="space-y-3">
      <ul class="divide-y divide-line">
        <li
          v-for="portal in data.portals"
          :key="portal.key"
          class="flex items-center justify-between gap-3 py-2"
        >
          <div class="min-w-0">
            <!-- a normal link: the public pages have their own layout -->
            <a
              v-if="portal.open"
              :href="portal.path"
              class="block truncate text-sm font-medium text-accent hover:underline"
              >{{ portal.label }}</a
            >
            <p v-else class="truncate text-sm font-medium">
              {{ portal.label }}
            </p>
            <UiBadge :variant="portal.open ? 'success' : 'neutral'">{{
              portal.open ? "Online" : "Offline"
            }}</UiBadge>
          </div>
          <UiButton
            v-if="can('catalog.manage')"
            variant="secondary"
            size="sm"
            icon="power-off"
            :disabled="
              busy ||
              (!portal.open && portal.key === 'councils' && !data.has_password)
            "
            @click="toggle(portal)"
            >{{ portal.open ? "Ausschalten" : "Einschalten" }}</UiButton
          >
        </li>
      </ul>
      <p
        v-if="can('catalog.manage') && !data.has_password"
        class="text-sm text-ink-muted"
      >
        Für den Verleih für Fachschaftsräte fehlt noch ein Passwort:
        <UiLink href="/catalog/settings">Einstellungen</UiLink>
      </p>
      <p v-if="data.open_requests !== null" class="text-sm">
        <UiLink href="/catalog/requests?status=open"
          >{{ data.open_requests }}
          {{
            data.open_requests === 1 ? "offene Anfrage" : "offene Anfragen"
          }}</UiLink
        >
      </p>
    </div>
    <div v-else class="h-16 animate-pulse rounded bg-surface-muted" />
  </UiCard>
</template>

<script setup lang="ts">
import { onMounted, ref } from "vue";
import { router } from "@inertiajs/vue3";
import { getJson } from "../http";

/**
 * Dashboard tile of the public page: whether the two portals are online (for everybody), a switch
 * for members with "catalog.manage" and the number of open requests.
 */
type Portal = { key: string; label: string; open: boolean; path: string };
type Data = {
  portals: Portal[];
  has_password: boolean;
  open_requests: number | null;
};

const { can } = usePermissions();
const data = ref<Data | null>(null);
const busy = ref(false);

const load = async () => {
  data.value = await getJson<Data>("/catalog/dashboard");
};

const toggle = (portal: Portal) =>
  router.put(
    "/catalog/portals",
    { portal: portal.key, enabled: !portal.open },
    {
      preserveScroll: true,
      onStart: () => (busy.value = true),
      onFinish: () => {
        busy.value = false;
        load();
      },
    },
  );

onMounted(load);
</script>
