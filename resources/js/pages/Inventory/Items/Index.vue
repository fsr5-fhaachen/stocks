<template>
  <UiPageHeader
    :title="misplaced ? 'Ohne Platz' : 'Gegenstände'"
    :description="
      misplaced
        ? 'Gegenstände ohne aktuellen Ort und solche, die nicht an ihrem Stammplatz liegen.'
        : undefined
    "
  >
    <UiButton
      v-if="can('inventory.edit')"
      href="/inventory/items/create"
      icon="plus"
    >
      Anlegen
    </UiButton>
  </UiPageHeader>

  <UiAlert v-if="found" type="info" class="mb-4">
    {{ found.type === "item" ? "Gegenstand" : "Standort" }}
    {{ found.code }} gefunden:
    <UiLink :href="found.href">{{ found.name ?? found.code }} öffnen</UiLink>
  </UiAlert>

  <InventoryBatchActions
    v-model:selected="selected"
    :categories="categories"
    :conditions="conditions"
    :retire-reasons="retireReasons"
    :can-release="canRelease"
    @release="releasing = true"
  />

  <!-- phones: room below the list for the fixed bar of the selection -->
  <UiCard flush :class="selected.length ? 'mb-40 lg:mb-0' : ''">
    <UiTable
      ref="table"
      data="items"
      :columns="columns"
      :also-reload="['total']"
      searchable
      search-placeholder="Name, Artikelnummer, Kategorie oder Kennziffer"
      stacked
      stacked-until="fit"
      @search="lookup"
    >
      <!-- wider screens: sorting right of the search; phones get it below, beside "Filter" -->
      <template #search-actions>
        <div class="hidden shrink-0 sm:block">
          <UiSortSelect
            v-model="sort"
            :options="sortOptions"
            @update:model-value="applySort"
          />
        </div>
      </template>

      <template #toolbar>
        <div class="space-y-3 border-b border-line px-4 pb-4 sm:px-6">
          <!-- phones: "Filter" and "Sortieren" as two equal buttons, the filters in a sheet -->
          <div class="grid grid-cols-2 gap-2 sm:hidden">
            <UiFilterMenu
              label="Filter"
              icon="sliders"
              :count="chips.length"
              block
              :done-label="`${totalText} anzeigen`"
              @reset="resetFilters"
            >
              <section v-for="group in groups" :key="group.key">
                <UiFilterField
                  :group="group"
                  :value="filter[group.key]"
                  @update="setFilter(group.key, $event)"
                />
              </section>
            </UiFilterMenu>
            <UiSortSelect
              v-model="sort"
              :options="sortOptions"
              block
              @update:model-value="applySort"
            />
          </div>

          <!-- wider screens: one button per filter like the filter bar of shops, rarer ones under "Mehr" -->
          <div class="hidden flex-wrap gap-2 sm:flex">
            <UiFilterMenu
              v-for="group in mainGroups"
              :key="group.key"
              :label="group.label"
              :count="countOf(group.key)"
              :wide="group.type === 'chips' && group.options.length > 4"
              @reset="setFilter(group.key, group.multiple ? [] : null)"
            >
              <UiFilterField
                :group="group"
                :value="filter[group.key]"
                hide-label
                @update="setFilter(group.key, $event)"
              />
            </UiFilterMenu>
            <UiFilterMenu
              label="Mehr"
              icon="sliders"
              :count="
                moreGroups.reduce((sum, group) => sum + countOf(group.key), 0)
              "
              wide
              @reset="
                moreGroups.forEach((group) =>
                  setFilter(group.key, group.multiple ? [] : null),
                )
              "
            >
              <section v-for="group in moreGroups" :key="group.key">
                <UiFilterField
                  :group="group"
                  :value="filter[group.key]"
                  @update="setFilter(group.key, $event)"
                />
              </section>
            </UiFilterMenu>
          </div>

          <!-- hits, the active filters as chips -->
          <p class="text-sm font-medium">{{ totalText }}</p>
          <UiActiveFilters
            :chips="chips"
            @remove="removeChip"
            @reset="resetFilters"
          />
        </div>
      </template>

      <template
        v-for="column in columns"
        :key="column.name"
        #[`cell-${column.name}`]="{ row }"
      >
        <InventoryItemCell
          v-model:selected="selected"
          :row="row"
          :column="column.name"
          expandable
          :open="open.has(row.id)"
          @toggle="toggle(row.id)"
        />
      </template>
      <!-- one card per row as soon as the table no longer fits, opened boxes show their contents inside -->
      <template #stacked-row="{ row, cards }">
        <InventoryItemCell
          v-model:selected="selected"
          :row="row"
          column="card"
          expandable
          :open="open.has(row.id)"
          @toggle="toggle(row.id)"
        />
        <InventoryItemContents
          v-if="cards && open.has(row.id)"
          v-model:selected="selected"
          :box="row"
          :columns="columns"
          cards
        />
      </template>
      <template #after-row="{ row }">
        <InventoryItemContents
          v-if="open.has(row.id)"
          v-model:selected="selected"
          :box="row"
          :columns="columns"
        />
      </template>
    </UiTable>
  </UiCard>

  <UiModal
    v-if="releasing"
    title="Im Verleih zeigen"
    @close="releasing = false"
  >
    <form class="space-y-4" @submit.prevent="saveRelease">
      <p class="text-sm text-ink-muted">
        Gilt für {{ selected.length }}
        {{ selected.length === 1 ? "Gegenstand" : "Gegenstände" }}.
      </p>
      <UiCheckbox
        v-model="release.catalog_public"
        label="Öffentlicher Verleih"
      />
      <UiCheckbox
        v-model="release.catalog_councils"
        label="Verleih für Fachschaftsräte"
      />
      <UiAlert
        v-if="Object.keys(release.errors).length"
        type="error"
        :message="Object.values(release.errors)[0]"
      />
      <UiButton type="submit" class="w-full" :disabled="release.processing"
        >Speichern</UiButton
      >
    </form>
  </UiModal>
</template>

<script setup lang="ts">
import { computed, ref } from "vue";
import { useForm, usePage } from "@inertiajs/vue3";
import type { FilterChip } from "../../../components/ui/ActiveFilters.vue";
import type {
  FilterGroup,
  FilterValue,
} from "../../../components/ui/FilterField.vue";
import type { SortOption } from "../../../components/ui/SortSelect.vue";

type Found = {
  type: "item" | "location";
  name: string | null;
  number?: string;
  full_code?: string;
  code: string;
  href: string;
};

type ModuleFilter = {
  key: string;
  label: string;
  options: { value: string; label: string }[];
};

/**
 * List of all items, or of the items without place ("Ohne Platz"), with filters and sorting like
 * on shops (documentation/INVENTORY.md#liste-filtern-und-sortieren). Phones: the search across
 * the width, below "Filter" (all groups in a sheet from below) and "Sortieren". Wider screens:
 * "Sortieren" beside the search, one button per filter (UiFilterMenu), rarer ones under "Mehr".
 * Below: the number of hits and the active filters as chips. Column
 * heads sort as well on wide screens. The filter groups come from one list (groups), so both
 * layouts show the same.
 *
 * Boxes are always closed and load their contents when opened, also with search and filters.
 * Without search and filters the list shows only what lies outside of boxes (ItemsTable::isGrouped).
 */
const props = defineProps<{
  misplaced: boolean;
  total: number;
  categories: Option[];
  conditions: Option[];
  // reasons of "Ausmustern" in the bar of the chosen items
  retireReasons: Option[];
  locations: Option[];
  // App\Enums\LabelStatus: Etikett fehlt, gedruckt, bewusst ohne
  labelStatuses: Option[];
  // filters of modules, e.g. "Verleih"
  moduleFilters: ModuleFilter[];
  filters: Record<string, string | null | undefined>;
}>();

const { can } = usePermissions();
const table = ref<{
  reload: (changes: Record<string, string | null>) => void;
} | null>(null);

const columns: TableColumn[] = [
  { name: "name", header: "Gegenstand", sortKey: "name" },
  { name: "quantity", header: "Menge", sortKey: "quantity" },
  { name: "category", header: "Kategorie", sortKey: "category" },
  { name: "place", header: "Ort", sortKey: "place" },
  { name: "condition", header: "Zustand", sortKey: "condition" },
];

// the filters, most important first
const groups = computed<FilterGroup[]>(() => [
  {
    key: "kind",
    label: "Art",
    type: "chips",
    multiple: true,
    options: [
      { value: "single", label: "Einzelstücke" },
      { value: "bulk", label: "Mengenartikel" },
      { value: "box", label: "Boxen" },
    ],
  },
  {
    key: "category",
    label: "Kategorie",
    type: "select",
    options: props.categories,
    placeholder: "Alle Kategorien",
  },
  ...(props.misplaced
    ? []
    : [
        {
          key: "place",
          label: "Ort",
          type: "select" as const,
          options: props.locations,
          placeholder: "Alle Orte",
          hint: "Mit allem darunter und dem Inhalt der Boxen dort.",
          prefix: "Ort",
        },
      ]),
  {
    key: "condition",
    label: "Zustand",
    type: "chips",
    multiple: true,
    options: props.conditions,
  },
  ...props.moduleFilters.map((moduleFilter) => ({
    key: moduleFilter.key,
    label: moduleFilter.label,
    type: "chips" as const,
    options: moduleFilter.options,
    prefix: moduleFilter.label,
  })),
  {
    key: "stock",
    label: "Bestand",
    type: "chips",
    multiple: true,
    more: true,
    options: [
      { value: "short", label: "Unter Mindest- oder Sollmenge" },
      { value: "consumable", label: "Verbrauchsmaterial" },
    ],
  },
  {
    key: "photo",
    label: "Foto",
    type: "chips",
    more: true,
    options: [
      { value: "with", label: "Mit Foto" },
      { value: "without", label: "Ohne Foto" },
    ],
  },
  {
    key: "components",
    label: "Bestandteile",
    type: "chips",
    more: true,
    options: [
      { value: "has", label: "Hat Bestandteile" },
      { value: "incomplete", label: "Unvollständig oder ungeprüft" },
    ],
  },
  {
    key: "label",
    label: "Etikett",
    type: "chips",
    more: true,
    options: props.labelStatuses,
    prefix: "Etikett",
  },
  {
    key: "retired",
    label: "Archiv",
    type: "chips",
    more: true,
    options: [{ value: "1", label: "Nur Ausgemusterte" }],
  },
]);
const mainGroups = computed(() => groups.value.filter((group) => !group.more));
const moreGroups = computed(() => groups.value.filter((group) => group.more));

// the filters from the url; lists comma separated
const fromUrl = (group: FilterGroup): FilterValue => {
  const raw = props.filters[group.key];
  if (group.multiple) {
    const values = raw ? raw.split(",").filter(Boolean) : [];
    return group.key === "condition" ? values.map(Number) : values;
  }
  if (!raw) {
    return null;
  }
  return group.type === "select" ? Number(raw) : raw;
};
const filter = ref<Record<string, FilterValue>>(
  Object.fromEntries(groups.value.map((group) => [group.key, fromUrl(group)])),
);
const countOf = (key: string) => {
  const value = filter.value[key];
  return Array.isArray(value) ? value.length : value ? 1 : 0;
};

// other filters or another search show other items: the selection starts anew, so retiring or
// deleting never hits items that are no longer in view
const applyFilters = () => {
  selected.value = [];
  return table.value?.reload({
    ...Object.fromEntries(
      groups.value.map((group) => {
        const value = filter.value[group.key];
        return [
          group.key,
          Array.isArray(value)
            ? value.length
              ? value.join(",")
              : null
            : value
              ? String(value)
              : null,
        ];
      }),
    ),
    // older links: "unlabeled" is "label", "short" is "stock"
    unlabeled: null,
    short: null,
  });
};
const setFilter = (key: string, value: FilterValue) => {
  filter.value[key] = value;
  applyFilters();
};

// the active filters as chips
const labelOf = (group: FilterGroup, value: string | number) =>
  group.options.find((option) => String(option.value) === String(value))
    ?.label ?? String(value);
const chips = computed<FilterChip[]>(() =>
  groups.value.flatMap((group) => {
    const value = filter.value[group.key];
    const values = Array.isArray(value) ? value : value ? [value] : [];
    return values.map((entry) => ({
      id: `${group.key}:${entry}`,
      key: group.key,
      value: entry,
      label: group.prefix
        ? `${group.prefix}: ${labelOf(group, entry)}`
        : labelOf(group, entry),
    }));
  }),
);
const removeChip = (chip: FilterChip) => {
  const value = filter.value[chip.key];
  setFilter(
    chip.key,
    Array.isArray(value)
      ? value.filter((entry) => String(entry) !== String(chip.value))
      : null,
  );
};
const resetFilters = () => {
  for (const group of groups.value) {
    filter.value[group.key] = group.multiple ? [] : null;
  }
  applyFilters();
};
const totalText = computed(
  () => `${props.total} ${props.total === 1 ? "Gegenstand" : "Gegenstände"}`,
);

// items chosen for the actions of the bar (InventoryBatchActions)
const selected = ref<number[]>([]);

// release in the catalog of the public page (module "catalog") for the chosen items
const canRelease = computed(
  () =>
    can("inventory.edit") &&
    ((page.props.modules as string[] | undefined) ?? []).includes("catalog"),
);
const releasing = ref(false);
const release = useForm({ catalog_public: true, catalog_councils: true });
const saveRelease = () =>
  release
    .transform((data) => ({ ...data, ids: selected.value }))
    .put("/catalog/release", {
      preserveScroll: true,
      onSuccess: () => {
        releasing.value = false;
        selected.value = [];
      },
    });

// sorting like on shops; the column heads sort as well and stay in sync through the url
const sortOptions: SortOption[] = [
  { value: "", label: "Name A–Z" },
  { value: "name:desc", label: "Name Z–A" },
  { value: "created:desc", label: "Neueste zuerst" },
  { value: "created:asc", label: "Älteste zuerst" },
  { value: "quantity:desc", label: "Menge: viel zuerst" },
  { value: "quantity:asc", label: "Menge: wenig zuerst" },
  { value: "place:asc", label: "Ort A–Z" },
  { value: "place:desc", label: "Ort Z–A" },
  { value: "category:asc", label: "Kategorie A–Z" },
  { value: "category:desc", label: "Kategorie Z–A" },
  { value: "condition:asc", label: "Zustand A–Z" },
  { value: "condition:desc", label: "Zustand Z–A" },
  { value: "number:asc", label: "Nummer aufsteigend" },
  { value: "number:desc", label: "Nummer absteigend" },
];
const page = usePage();
const query = computed(() => new URLSearchParams(page.url.split("?")[1] ?? ""));
const sort = computed({
  get: () => {
    const key = query.value.get("sort");
    const value = key ? `${key}:${query.value.get("direction") ?? "asc"}` : "";
    // "Name A–Z" is the order of the list without sorting
    return value === "name:asc" ? "" : value;
  },
  set: () => {},
});
const applySort = (value: string) => {
  const [key, direction] = value ? value.split(":") : [null, null];
  table.value?.reload({ sort: key, direction });
};

// opened boxes of the list
const open = ref(new Set<number>());
const toggle = (id: number) => {
  const next = new Set(open.value);
  if (!next.delete(id)) {
    next.add(id);
  }
  open.value = next;
};

// a search that is exactly an item number or a location code offers to open it
const found = ref<Found | null>(null);
const lookup = async (search: string) => {
  found.value = null;
  selected.value = [];
  if (!search.trim()) {
    return;
  }

  const response = await fetch(
    `/inventory/lookup?code=${encodeURIComponent(search)}`,
    {
      headers: { Accept: "application/json" },
    },
  );
  if (response.ok) {
    const data = await response.json();
    found.value = { ...data, code: data.number ?? data.full_code };
  }
};
</script>
