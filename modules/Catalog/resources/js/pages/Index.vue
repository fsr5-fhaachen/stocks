<template>
  <Head :title="portal.label" />
  <!-- from "lg" the cart stands on the right; on the phone the bar at the bottom opens it -->
  <div
    class="lg:grid lg:grid-cols-[minmax(0,1fr)_20rem] lg:items-start lg:gap-6"
  >
    <div class="space-y-4 pb-24 lg:pb-0">
      <div
        class="sticky top-0 z-10 -mx-4 space-y-3 border-b border-line bg-surface-muted/95 px-4 py-3 backdrop-blur"
      >
        <div class="flex items-center justify-between gap-3">
          <h1 class="text-xl font-bold tracking-tight">{{ portal.label }}</h1>
          <UiLink href="/" variant="muted" class="text-sm">Startseite</UiLink>
        </div>
        <div class="flex gap-2">
          <form
            class="min-w-0 flex-1"
            role="search"
            @submit.prevent="visit({ page: 1 })"
          >
            <UiInput
              v-model="search"
              label="Suche"
              type="search"
              placeholder="Was suchst du?"
              hide-label
            />
          </form>
          <UiButton
            class="min-h-[44px] [@media(pointer:fine)]:min-h-[36px]"
            variant="secondary"
            icon="calendar-days"
            :aria-label="timeLabel"
            @click="openTime"
            ><span class="hidden sm:inline">{{ timeLabel }}</span></UiButton
          >
        </div>
        <p
          v-if="filters.from && filters.to"
          class="text-sm text-ink-muted sm:hidden"
        >
          {{ timeLabel }}
        </p>
        <div v-if="categories.length" class="-mx-4 overflow-x-auto px-4">
          <div class="flex w-max gap-2">
            <button
              v-for="chip in chips"
              :key="chip.value ?? 'all'"
              type="button"
              :class="[
                'min-h-[36px] whitespace-nowrap rounded-full px-3 text-sm ring-1 ring-inset',
                chip.value === (filters.category ?? null)
                  ? 'bg-accent/10 font-medium text-accent ring-accent/40'
                  : 'bg-surface text-ink ring-line hover:bg-surface-muted',
              ]"
              @click="visit({ category: chip.value, page: 1 })"
            >
              {{ chip.label }}
            </button>
          </div>
        </div>
      </div>

      <UiAlert
        v-if="!filters.from || !filters.to"
        message="Wähle oben deinen Zeitraum, dann siehst du, was in der Zeit frei ist."
      />

      <div
        v-if="entries.length"
        class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4"
      >
        <CatalogEntryCard
          v-for="entry in entries"
          :key="entry.id"
          :entry="entry"
          :href="entryHref(entry.id)"
          :chosen="chosenOf(entry.id)"
          @add="add(entry)"
        />
      </div>
      <UiCard v-else>
        <UiEmptyState
          icon="magnifying-glass"
          title="Nichts gefunden"
          description="Vielleicht haben wir es trotzdem. Schreib es einfach in deine Anfrage."
        >
          <UiButton
            class="min-h-[44px] [@media(pointer:fine)]:min-h-[36px]"
            :href="`${portal.path}/anfrage`"
            variant="secondary"
            >Freie Anfrage stellen</UiButton
          >
        </UiEmptyState>
      </UiCard>

      <nav
        v-if="pagination.last > 1"
        class="flex items-center justify-center gap-3"
        aria-label="Seiten"
      >
        <UiButton
          class="min-h-[44px] [@media(pointer:fine)]:min-h-[36px]"
          variant="secondary"
          icon="chevron-left"
          :disabled="pagination.page <= 1"
          aria-label="Vorherige Seite"
          @click="visit({ page: pagination.page - 1 })"
        />
        <span class="text-sm text-ink-muted"
          >Seite {{ pagination.page }} von {{ pagination.last }}</span
        >
        <UiButton
          class="min-h-[44px] [@media(pointer:fine)]:min-h-[36px]"
          variant="secondary"
          icon="chevron-right"
          :disabled="pagination.page >= pagination.last"
          aria-label="Nächste Seite"
          @click="visit({ page: pagination.page + 1 })"
        />
      </nav>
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
        <template v-if="count">
          <strong>{{ count }}</strong>
          {{ count === 1 ? "Position" : "Positionen" }} gewählt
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

  <UiModal v-if="choosingTime" title="Zeitraum" @close="choosingTime = false">
    <form class="space-y-4" @submit.prevent="applyTime">
      <UiInput
        v-model="timeFrom"
        label="Abholung"
        type="datetime-local"
        required
      />
      <UiInput
        v-model="timeTo"
        label="Rückgabe"
        type="datetime-local"
        required
        :error="timeError"
      />
      <div class="flex gap-2">
        <UiButton
          v-if="filters.from"
          variant="secondary"
          class="min-h-[44px] [@media(pointer:fine)]:min-h-[36px] flex-1"
          @click="clearTime"
          >Zurücksetzen</UiButton
        >
        <UiButton
          type="submit"
          class="min-h-[44px] [@media(pointer:fine)]:min-h-[36px] flex-1"
          >Übernehmen</UiButton
        >
      </div>
    </form>
  </UiModal>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import { Head, router } from "@inertiajs/vue3";
import PublicLayout from "@/layouts/PublicLayout.vue";
import CatalogCart from "../components/Cart.vue";
import CatalogEntryCard from "../components/EntryCard.vue";
import { useCart } from "../cart";
import type { CatalogEntry, PortalInfo } from "../http";
import { formatSpan, fromLocalInput, toLocalInput } from "../selection";

/**
 * Catalog of a portal: search, time, categories, cards with what is free and the cart (on the
 * right from "lg", on the phone a bar at the bottom that opens it). The choice stays in the
 * browser (sessionStorage).
 */
defineOptions({ layout: [PublicLayout, { wide: true, bottomBar: true }] });
const props = defineProps<{
  portal: PortalInfo;
  entries: CatalogEntry[];
  pagination: { page: number; last: number; total: number };
  categories: {
    id: number;
    name: string;
    children: { id: number; name: string }[];
  }[];
  filters: {
    search: string | null;
    category: number | null;
    from: string | null;
    to: string | null;
  };
}>();

const cart = useCart(props.portal);
const selection = cart.selection;
const cartOpen = ref(false);
const search = ref(props.filters.search ?? "");

type Query = { page?: number; category?: number | null };
const visit = (changes: Query) => {
  const query: Record<string, string | number> = {};
  const category =
    "category" in changes ? changes.category : props.filters.category;
  if (search.value) query.search = search.value;
  if (category) query.category = category;
  if (selection.value.from && selection.value.to) {
    query.from = selection.value.from;
    query.to = selection.value.to;
  }
  if ((changes.page ?? props.pagination.page) > 1) {
    query.page = changes.page ?? props.pagination.page;
  }
  router.get(props.portal.path, query, { preserveState: true, replace: true });
};

// main categories, and the sub categories of the chosen main category
const chips = computed(() => {
  const chosen = props.filters.category;
  const parent = props.categories.find(
    (category) =>
      category.id === chosen ||
      category.children.some((child) => child.id === chosen),
  );
  return [
    { value: null as number | null, label: "Alles" },
    ...props.categories.map((category) => ({
      value: category.id as number | null,
      label: category.name,
    })),
    ...(parent?.children ?? []).map((child) => ({
      value: child.id as number | null,
      label: `${parent!.name} › ${child.name}`,
    })),
  ];
});

const timeLabel = computed(() =>
  props.filters.from && props.filters.to
    ? formatSpan(props.filters.from, props.filters.to)
    : "Zeitraum wählen",
);

const choosingTime = ref(false);
const timeFrom = ref("");
const timeTo = ref("");
const timeError = ref<string | null>(null);
const openTime = () => {
  timeFrom.value = toLocalInput(selection.value.from);
  timeTo.value = toLocalInput(selection.value.to);
  timeError.value = null;
  choosingTime.value = true;
};
const applyTime = () => {
  const from = fromLocalInput(timeFrom.value);
  const to = fromLocalInput(timeTo.value);
  if (!from || !to || new Date(to) <= new Date(from)) {
    timeError.value = "Die Rückgabe muss nach der Abholung liegen.";
    return;
  }
  selection.value.from = from;
  selection.value.to = to;
  choosingTime.value = false;
  visit({ page: 1 });
};
const clearTime = () => {
  selection.value.from = null;
  selection.value.to = null;
  choosingTime.value = false;
  visit({ page: 1 });
};

const entryHref = (id: number) => {
  const time =
    props.filters.from && props.filters.to
      ? `?${new URLSearchParams({ from: props.filters.from, to: props.filters.to })}`
      : "";
  return `${props.portal.path}/g/${id}${time}`;
};

const chosenOf = (id: number) => cart.quantityOf(id);
const count = cart.count;
const add = (entry: CatalogEntry) =>
  cart.add(entry, 1, entry.free ?? entry.total);

// the time of the browser counts when the link has none (back from the request form)
onMounted(() => {
  if (props.filters.from && props.filters.to) {
    selection.value.from = props.filters.from;
    selection.value.to = props.filters.to;
  } else if (selection.value.from && selection.value.to) {
    visit({});
  }
});
</script>
