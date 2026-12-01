<template>
  <Head :title="entry.name" />
  <div class="space-y-4 pb-24">
    <UiLink :href="backHref" variant="muted" class="text-sm">
      <FontAwesomeIcon icon="arrow-left" class="mr-1" />Zum Katalog
    </UiLink>

    <div class="grid gap-6 md:grid-cols-2">
      <div class="space-y-2">
        <div
          class="aspect-[4/3] overflow-hidden rounded-lg bg-surface-muted ring-1 ring-line"
        >
          <img
            v-if="entry.photos.length"
            :src="entry.photos[shown]"
            :alt="entry.name"
            class="h-full w-full object-contain"
          />
          <div
            v-else
            class="flex h-full items-center justify-center text-ink-muted"
          >
            <FontAwesomeIcon
              :icon="entry.kind === 'box' ? 'box' : 'cubes'"
              size="3x"
            />
          </div>
        </div>
        <div v-if="entry.photos.length > 1" class="flex gap-2 overflow-x-auto">
          <button
            v-for="(photo, index) in entry.photos"
            :key="photo"
            type="button"
            :class="[
              'h-16 w-16 shrink-0 overflow-hidden rounded ring-2',
              index === shown ? 'ring-accent' : 'ring-transparent',
            ]"
            :aria-label="`Foto ${index + 1}`"
            @click="shown = index"
          >
            <img :src="photo" alt="" class="h-full w-full object-cover" />
          </button>
        </div>
      </div>

      <div class="space-y-4">
        <div>
          <p v-if="entry.category" class="text-sm text-ink-muted">
            {{ entry.category }}
          </p>
          <h1 class="text-2xl font-bold tracking-tight">{{ entry.name }}</h1>
        </div>
        <div class="flex flex-wrap gap-2">
          <UiBadge>{{ entry.total }} {{ unit }} insgesamt</UiBadge>
          <UiBadge
            v-if="entry.free !== null"
            :variant="entry.free === 0 ? 'danger' : 'success'"
            >{{
              entry.free === 0
                ? "Im Zeitraum belegt"
                : `${entry.free} ${unit} frei im Zeitraum`
            }}</UiBadge
          >
        </div>
        <p v-if="entry.description" class="whitespace-pre-line">
          {{ entry.description }}
        </p>

        <UiCard v-if="entry.contents" title="Inhalt">
          <CatalogBoxContents
            v-if="entry.contents.length"
            :contents="entry.contents"
          />
          <p v-else class="text-sm text-ink-muted">
            Die Kiste ist gerade leer.
          </p>
        </UiCard>

        <div class="flex items-end gap-3">
          <UiStepper
            v-model="quantity"
            label="Menge"
            :min="1"
            :max="max"
            :unit="entry.kind === 'bulk' ? unit : null"
            :disabled="max < 1"
          />
          <UiButton icon="plus" size="lg" :disabled="max < 1" @click="add">{{
            chosen ? "Ändern" : "Zur Anfrage"
          }}</UiButton>
        </div>
        <p v-if="chosen" class="text-sm text-accent">
          {{ chosen }} {{ unit }} in deiner Anfrage
        </p>
      </div>
    </div>

    <UiCard title="Wann ist es frei?">
      <CatalogAvailabilityBar
        :portal-path="portal.path"
        :entry="entry.id"
        :unit="unit"
      />
    </UiCard>
  </div>

  <div
    class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-surface/95 px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur"
  >
    <div class="mx-auto flex max-w-6xl items-center justify-between gap-3">
      <p class="text-sm">
        <template v-if="selection.items.length">
          <strong>{{ selection.items.length }}</strong>
          {{ selection.items.length === 1 ? "Position" : "Positionen" }} gewählt
        </template>
        <span v-else class="text-ink-muted">Noch nichts gewählt</span>
      </p>
      <UiButton
        :href="`${portal.path}/anfrage`"
        icon="basket-shopping"
        size="lg"
        >Warenkorb</UiButton
      >
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue";
import { Head, router } from "@inertiajs/vue3";
import PublicLayout from "@/layouts/PublicLayout.vue";
import CatalogAvailabilityBar from "../components/AvailabilityBar.vue";
import CatalogBoxContents, {
  type BoxContent,
} from "../components/BoxContents.vue";
import type { CatalogEntry, PortalInfo } from "../http";
import { useSelection } from "../selection";

/**
 * Page of a catalog entry: photos, description, how much there is and is free in the chosen time,
 * contents of a box (with boxes inside it) and the free times of the next weeks.
 */
defineOptions({ layout: [PublicLayout, { wide: true, bottomBar: true }] });
const props = defineProps<{
  portal: PortalInfo;
  entry: CatalogEntry & { photos: string[]; contents: BoxContent[] | null };
  filters: { from: string | null; to: string | null };
}>();

const selection = useSelection(props.portal.key);
const shown = ref(0);
const unit = computed(() => props.entry.unit ?? "Stück");
const max = computed(() => props.entry.free ?? props.entry.total);
const chosen = computed(
  () =>
    selection.value.items.find((item) => item.id === props.entry.id)
      ?.quantity ?? 0,
);
const quantity = ref(Math.max(1, Math.min(chosen.value || 1, max.value)));
// the time of the catalog arrives after the first render and can lower the maximum
watch(max, (value) => {
  quantity.value = Math.max(1, Math.min(quantity.value, value));
});

const add = () => {
  const item = selection.value.items.find(
    (entry) => entry.id === props.entry.id,
  );
  if (item) {
    item.quantity = quantity.value;
    item.max = max.value;
  } else {
    selection.value.items.push({
      id: props.entry.id,
      name: props.entry.name,
      quantity: quantity.value,
      max: max.value,
    });
  }
};

// the time chosen in the catalog counts when the link has none
onMounted(() => {
  if (!props.filters.from && selection.value.from && selection.value.to) {
    router.get(
      `${props.portal.path}/g/${props.entry.id}`,
      { from: selection.value.from, to: selection.value.to },
      { preserveState: true, replace: true },
    );
  }
});

const backHref = computed(() =>
  props.filters.from && props.filters.to
    ? `${props.portal.path}?${new URLSearchParams({ from: props.filters.from, to: props.filters.to })}`
    : props.portal.path,
);
</script>
