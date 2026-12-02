<template>
  <Head :title="entry.name" />
  <!-- from "lg" the cart stands on the right; on the phone the bar at the bottom opens it -->
  <div
    class="lg:grid lg:grid-cols-[minmax(0,1fr)_20rem] lg:items-start lg:gap-6"
  >
    <div class="space-y-4 pb-24 lg:pb-0">
      <UiLink :href="backHref" variant="muted" class="text-sm">
        <FontAwesomeIcon icon="arrow-left" class="mr-1" />Zum Katalog
      </UiLink>

      <div class="grid gap-6 md:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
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
          <div
            v-if="entry.photos.length > 1"
            class="flex gap-2 overflow-x-auto"
          >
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
            <template v-if="entry.contents.length">
              <div
                class="mb-3 grid grid-cols-2 gap-2"
                role="group"
                aria-label="Was du aus der Box brauchst"
              >
                <UiButton
                  class="min-h-[44px] [@media(pointer:fine)]:min-h-[36px]"
                  :variant="choosingParts ? 'secondary' : 'primary'"
                  :aria-pressed="!choosingParts"
                  @click="choosingParts = false"
                  >Ganze Box</UiButton
                >
                <UiButton
                  class="min-h-[44px] [@media(pointer:fine)]:min-h-[36px]"
                  :variant="choosingParts ? 'primary' : 'secondary'"
                  :aria-pressed="choosingParts"
                  @click="startParts"
                  >Einzelne Teile</UiButton
                >
              </div>
              <CatalogBoxContents
                :contents="entry.contents"
                :picked="choosingParts ? picked : undefined"
                @pick="pick"
              />
              <div v-if="choosingParts" class="mt-3 space-y-2">
                <p class="text-xs text-ink-muted">
                  Bestandteile eines Teils kommen immer komplett mit.
                </p>
                <UiButton
                  icon="basket-shopping"
                  class="min-h-[44px] [@media(pointer:fine)]:min-h-[36px] w-full"
                  :disabled="!partsChanged"
                  @click="saveParts"
                  >{{
                    pickedCount
                      ? `${pickedCount} ${pickedCount === 1 ? "Teil" : "Teile"} in den Warenkorb`
                      : "Teile aus dem Warenkorb nehmen"
                  }}</UiButton
                >
              </div>
            </template>
            <p v-else class="text-sm text-ink-muted">
              Die Kiste ist gerade leer.
            </p>
          </UiCard>

          <div v-if="!choosingParts" class="flex items-end gap-3">
            <UiStepper
              v-model="quantity"
              label="Menge"
              :min="1"
              :max="max"
              :unit="entry.kind === 'bulk' ? unit : null"
              :disabled="max < 1"
            />
            <UiButton
              class="min-h-[44px] [@media(pointer:fine)]:min-h-[36px]"
              icon="plus"
              :disabled="max < 1"
              @click="add"
              >{{ chosen ? "Ändern" : "In den Warenkorb" }}</UiButton
            >
          </div>
          <p v-if="chosen && !choosingParts" class="text-sm text-accent">
            {{ chosen }} {{ unit }} im Warenkorb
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

    <aside
      class="hidden rounded-lg bg-surface p-4 ring-1 ring-line lg:sticky lg:top-4 lg:flex lg:max-h-[calc(100vh-2rem)] lg:flex-col"
    >
      <CatalogCart :cart="cart">
        <UiButton
          :href="`${portal.path}/anfrage`"
          icon="basket-shopping"
          class="min-h-[44px] [@media(pointer:fine)]:min-h-[36px] w-full"
          >Zur Anfrage</UiButton
        >
      </CatalogCart>
    </aside>
  </div>

  <div
    class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-surface/95 px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur lg:hidden"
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
        class="min-h-[44px] [@media(pointer:fine)]:min-h-[36px]"
        icon="basket-shopping"
        @click="cartOpen = true"
        >Warenkorb</UiButton
      >
    </div>
  </div>

  <UiModal
    v-if="cartOpen"
    title="Warenkorb"
    dismissible
    @close="cartOpen = false"
  >
    <CatalogCart :cart="cart" hide-title>
      <UiButton
        :href="`${portal.path}/anfrage`"
        icon="basket-shopping"
        class="min-h-[44px] [@media(pointer:fine)]:min-h-[36px] w-full"
        >Zur Anfrage</UiButton
      >
    </CatalogCart>
  </UiModal>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue";
import { Head, router } from "@inertiajs/vue3";
import PublicLayout from "@/layouts/PublicLayout.vue";
import CatalogAvailabilityBar from "../components/AvailabilityBar.vue";
import CatalogCart from "../components/Cart.vue";
import CatalogBoxContents, {
  type BoxContent,
} from "../components/BoxContents.vue";
import type { CatalogEntry, PortalInfo } from "../http";
import { useCart } from "../cart";

/**
 * Page of a catalog entry: photos, description, how much there is and is free in the chosen time,
 * contents of a box (with boxes inside it; the whole box or single parts can be chosen), the free
 * times of the next weeks and the cart (on the right from "lg", on the phone in a window).
 */
defineOptions({ layout: [PublicLayout, { wide: true, bottomBar: true }] });
const props = defineProps<{
  portal: PortalInfo;
  entry: CatalogEntry & { photos: string[]; contents: BoxContent[] | null };
  filters: { from: string | null; to: string | null };
}>();

const cart = useCart(props.portal);
const selection = cart.selection;
const cartOpen = ref(false);
const shown = ref(0);
const unit = computed(() => props.entry.unit ?? "Stück");
const max = computed(() => props.entry.free ?? props.entry.total);
const chosen = computed(
  () =>
    selection.value.items.find(
      (item) => item.id === props.entry.id && !item.box,
    )?.quantity ?? 0,
);
const quantity = ref(Math.max(1, Math.min(chosen.value || 1, max.value)));
// the time of the catalog arrives after the first render and can lower the maximum
watch(max, (value) => {
  quantity.value = Math.max(1, Math.min(quantity.value, value));
});

const add = () => {
  if (chosen.value) {
    cart.set(props.entry.id, null, quantity.value);
  } else {
    cart.add(props.entry, quantity.value);
  }
};

// single parts of a box: quantity by item id, taken from the cart and saved back into it
const choosingParts = ref(
  selection.value.items.some((item) => item.box === props.entry.id),
);
const partsInCart = () =>
  Object.fromEntries(
    selection.value.items
      .filter((item) => item.box === props.entry.id)
      .map((item) => [item.id, item.quantity]),
  ) as Record<number, number>;
const picked = ref<Record<number, number>>(partsInCart());
const startParts = () => {
  picked.value = partsInCart();
  choosingParts.value = true;
};
const pick = (id: number, value: number) => {
  picked.value = { ...picked.value, [id]: value };
};
const pickedCount = computed(
  () => Object.values(picked.value).filter((value) => value > 0).length,
);
const partsChanged = computed(() => {
  const inCart = partsInCart();
  const ids = new Set([...Object.keys(inCart), ...Object.keys(picked.value)]);
  return [...ids].some(
    (id) => (inCart[Number(id)] ?? 0) !== (picked.value[Number(id)] ?? 0),
  );
});
const namesOf = (contents: BoxContent[]): [number, string][] =>
  contents.flatMap((content) => [
    [content.id, content.name] as [number, string],
    ...namesOf(content.contents),
  ]);
const saveParts = () => {
  const names = new Map(namesOf(props.entry.contents ?? []));
  for (const [id, value] of Object.entries(picked.value)) {
    const itemId = Number(id);
    if (cart.quantityOf(itemId, props.entry.id)) {
      cart.set(itemId, props.entry.id, value);
    } else if (value > 0) {
      cart.add(
        { id: itemId, name: names.get(itemId) ?? "", box: props.entry.id },
        value,
      );
    }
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
