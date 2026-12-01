<template>
  <UiPageHeader
    title="Mengenartikel"
    description="Was im Eingang liegt und eingeräumt werden muss, und was unter Mindest- oder Sollmenge ist."
  >
    <UiButton
      variant="secondary"
      icon="cubes"
      :href="url('/inventory/items?kind=bulk')"
    >
      Alle Mengenartikel
    </UiButton>
    <UiButton
      v-if="can('inventory.edit')"
      icon="truck-ramp-box"
      :href="url('/inventory/capture?mode=stock')"
    >
      Nachbuchen
    </UiButton>
  </UiPageHeader>

  <div class="grid gap-6 lg:grid-cols-2">
    <UiCard
      title="Im Eingang"
      :description="
        incoming.length
          ? `${incoming.reduce((sum, row) => sum + row.quantity, 0)} Stück in ${incoming.length} Artikeln, zum Einräumen oder Einpacken`
          : undefined
      "
      flush
    >
      <ul v-if="incoming.length" class="divide-y divide-line">
        <li
          v-for="row in incoming"
          :key="row.id"
          class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6"
        >
          <div class="min-w-0 flex-1 space-y-1">
            <p class="break-words">
              <UiLink :href="url(`/inventory/items/${row.id}`)">{{
                row.name
              }}</UiLink>
              <span class="ml-2 font-mono text-xs text-ink-muted">{{
                row.number
              }}</span>
            </p>
            <p class="text-sm text-ink-muted">
              <span class="font-medium text-ink"
                >{{ row.quantity }} {{ row.unit }}</span
              >
              <template v-if="row.since">
                · seit <UiDateTime :value="row.since" />
              </template>
              <template v-if="row.home">
                · Stammplatz
                <span class="font-mono">{{ row.home.code }}</span>
              </template>
            </p>
          </div>
          <UiButton
            v-if="can('inventory.move')"
            variant="secondary"
            icon="box-open"
            @click="packing = row"
          >
            Einräumen
          </UiButton>
        </li>
      </ul>
      <UiEmptyState
        v-else
        icon="truck-ramp-box"
        title="Im Eingang liegt nichts"
      />
    </UiCard>

    <UiCard
      title="Unter Mindest- oder Sollmenge"
      :description="
        short.length
          ? 'Nachkaufen, wenn der ganze Bestand zu klein ist; auffüllen, wenn eine Stelle zu wenig hat und im Eingang genug liegt.'
          : undefined
      "
      flush
    >
      <ul v-if="short.length" class="divide-y divide-line">
        <li
          v-for="row in short"
          :key="row.id"
          class="space-y-2 px-4 py-3 sm:px-6"
        >
          <p class="break-words">
            <UiLink :href="url(`/inventory/items/${row.id}`)">{{
              row.name
            }}</UiLink>
            <span class="ml-2 font-mono text-xs text-ink-muted">{{
              row.number
            }}</span>
          </p>
          <UiNote v-if="row.below_minimum" tone="danger" size="xs">
            {{ row.quantity }} von mindestens {{ row.min_quantity }}
            {{ row.unit }}: nachkaufen
          </UiNote>
          <ul v-if="row.places.length" class="space-y-1.5">
            <li
              v-for="place in row.places"
              :key="place.key"
              class="flex flex-wrap items-center justify-between gap-2 text-sm"
            >
              <span class="min-w-0">
                <InventoryPlaceLink :place="place.place" empty="Eingang" />
                <span class="ml-2 text-red-700 dark:text-red-400"
                  >{{ place.quantity }} von {{ place.target_quantity }}
                  {{ row.unit }}</span
                >
              </span>
              <UiButton
                v-if="can('inventory.move') && place.place"
                variant="secondary"
                size="sm"
                icon="fill-drip"
                :disabled="!row.incoming || filling === place.place.code"
                :title="
                  row.incoming
                    ? `Bis zur Sollmenge aus dem Eingang (${row.incoming} ${row.unit} da)`
                    : 'Im Eingang liegt nichts davon'
                "
                @click="fill(place.place.code)"
              >
                Auffüllen
              </UiButton>
            </li>
          </ul>
        </li>
      </ul>
      <UiEmptyState
        v-else
        icon="circle-check"
        title="Alles über Mindest- und Sollmenge"
      />
    </UiCard>
  </div>

  <!-- from "Eingang" into a box or to a location; the home is suggested -->
  <InventoryPackModal
    v-if="packing"
    :item="packing"
    from="IN"
    title="Einräumen"
    @close="packing = null"
    @done="packing = null"
  />
</template>

<script setup lang="ts">
import { ref } from "vue";
import { router } from "@inertiajs/vue3";

const { url } = useSurface();

type IncomingRow = {
  id: number;
  number: string;
  name: string;
  unit: string | null;
  quantity: number;
  since: string | null;
  home: Place | null;
  stocks: StockEntry[];
};

type ShortRow = {
  id: number;
  number: string;
  name: string;
  unit: string | null;
  quantity: number;
  min_quantity: number | null;
  below_minimum: boolean;
  // pieces in "Eingang", what "Auffüllen" can bring
  incoming: number;
  places: StockEntry[];
};

/**
 * "Mengenartikel" (documentation/INVENTORY.md#mengenartikel): what lies in "Eingang" to be put away
 * or packed, and what is below its minimum stock (buy more) or a place below its target (fill up
 * from "Eingang"). New pieces are booked at "Erfassen" › "Mengenartikel nachbuchen".
 */
defineProps<{ incoming: IncomingRow[]; short: ShortRow[] }>();

const { can } = usePermissions();
const packing = ref<IncomingRow | null>(null);

// "Auffüllen" of one place: all its bulk items below target, out of "Eingang"
const filling = ref<string | null>(null);
const fill = (code: string) =>
  router.post(
    url("/inventory/stocks/fill"),
    { code },
    {
      preserveScroll: true,
      onStart: () => (filling.value = code),
      onFinish: () => (filling.value = null),
    },
  );
</script>
