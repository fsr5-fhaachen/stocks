<template>
  <Head :title="portal.label" />
  <div class="space-y-4 pb-24">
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
      class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5"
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
        <UiButton :href="`${portal.path}/anfrage`" variant="secondary"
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
        variant="secondary"
        icon="chevron-right"
        :disabled="pagination.page >= pagination.last"
        aria-label="Nächste Seite"
        @click="visit({ page: pagination.page + 1 })"
      />
    </nav>
  </div>

  <div
    class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-surface/95 px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur"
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
        :href="`${portal.path}/anfrage`"
        icon="basket-shopping"
        size="lg"
        >Warenkorb</UiButton
      >
    </div>
  </div>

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
          class="flex-1"
          @click="clearTime"
          >Zurücksetzen</UiButton
        >
        <UiButton type="submit" class="flex-1">Übernehmen</UiButton>
      </div>
    </form>
  </UiModal>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import { Head, router } from "@inertiajs/vue3";
import PublicLayout from "@/layouts/PublicLayout.vue";
import CatalogEntryCard from "../components/EntryCard.vue";
import type { CatalogEntry, PortalInfo } from "../http";
import {
  formatSpan,
  fromLocalInput,
  toLocalInput,
  useSelection,
} from "../selection";

/**
 * Catalog of a portal: search, time, categories, cards with what is free and a bar at the bottom
 * that leads to the request. The choice stays in the browser (sessionStorage).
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

const selection = useSelection(props.portal.key);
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

const chosenOf = (id: number) =>
  selection.value.items.find((item) => item.id === id)?.quantity ?? 0;
const count = computed(() => selection.value.items.length);
const add = (entry: CatalogEntry) => {
  const max = entry.free ?? entry.total;
  const chosen = selection.value.items.find((item) => item.id === entry.id);
  if (chosen) {
    chosen.quantity = Math.min(chosen.quantity + 1, max);
    chosen.max = max;
  } else {
    selection.value.items.push({
      id: entry.id,
      name: entry.name,
      quantity: 1,
      max,
    });
  }
};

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
