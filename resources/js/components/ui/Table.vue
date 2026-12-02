<template>
  <div class="flex flex-col">
    <div
      v-if="searchable"
      :class="[
        'p-4 sm:px-6',
        $slots.toolbar ? 'pb-2' : 'border-b border-line',
        $slots['search-actions'] ? 'flex items-center gap-2' : '',
      ]"
    >
      <UiInput
        v-model="searchForm.search"
        label="Suche"
        type="search"
        :placeholder="searchPlaceholder"
        :hide-label="!!$slots['search-actions']"
        class="min-w-0 flex-1"
      />
      <!-- e.g. sorting, right of the search -->
      <slot name="search-actions" />
    </div>
    <!-- filters, sorting and the like of the page, between the search and the rows -->
    <slot name="toolbar" />

    <div v-if="newIds.size > 0" class="border-b border-line p-4 sm:px-6">
      <UiAlert type="info">
        {{
          newIds.size === 1
            ? "Es gibt einen neuen Eintrag."
            : `Es gibt ${newIds.size} neue Einträge.`
        }}
        <button
          type="button"
          class="ml-1 font-bold underline"
          @click="reload()"
        >
          Aktualisieren
        </button>
      </UiAlert>
    </div>

    <!-- sorting, search or filters: the rows fade and a bar runs until the answer is there -->
    <div class="relative h-0.5 overflow-hidden" aria-hidden="true">
      <div
        v-if="loading"
        class="absolute inset-y-0 w-1/3 animate-[ui-table-loading_1s_ease-in-out_infinite] bg-accent"
      />
    </div>

    <!-- no flex container around the scroll container, otherwise infinite scroll detects it as scrollable parent -->
    <div>
      <div ref="scroller" class="overflow-x-auto">
        <InfiniteScroll
          :data="data"
          :items-element="`#${tbodyId}`"
          preserve-url
          only-next
        >
          <table
            ref="tableElement"
            :class="[
              'min-w-full text-sm',
              cards ? 'block' : 'divide-y divide-line',
            ]"
          >
            <thead
              :class="['bg-surface-muted', stacked ? stackedClasses.head : '']"
            >
              <tr>
                <th
                  v-for="column in columns"
                  :key="column.name"
                  scope="col"
                  class="whitespace-nowrap px-4 py-3 text-left font-semibold sm:px-6"
                  :aria-sort="ariaSort(column)"
                >
                  <button
                    v-if="column.sortKey"
                    type="button"
                    class="inline-flex items-center gap-2 hover:text-accent"
                    @click="sortBy(column.sortKey)"
                  >
                    {{ column.header }}
                    <FontAwesomeIcon
                      :icon="getSortIcon(column.sortKey)"
                      class="text-ink-muted"
                    />
                  </button>
                  <template v-else>{{ column.header }}</template>
                </th>
                <th v-if="$slots.actions" scope="col" class="px-4 py-3 sm:px-6">
                  <span class="sr-only">Aktionen</span>
                </th>
              </tr>
            </thead>
            <tbody
              :id="tbodyId"
              :aria-busy="loading"
              :class="[
                'transition-opacity',
                cards
                  ? 'grid grid-cols-[repeat(auto-fill,minmax(min(100%,20rem),1fr))] gap-4 p-4 sm:p-6'
                  : 'divide-y divide-line',
                loading ? 'pointer-events-none opacity-50' : '',
              ]"
            >
              <template v-for="row in rows" :key="idFunction(row)">
                <tr :class="[rowClass(row), stacked ? stackedClasses.row : '']">
                  <!-- phones: one card of the page instead of the cells below each other -->
                  <td
                    v-if="stacked && $slots['stacked-row']"
                    :class="stackedClasses.card"
                  >
                    <slot name="stacked-row" :row="row" :cards="cards" />
                  </td>
                  <td
                    v-for="column in columns"
                    :key="column.name"
                    :class="
                      stacked
                        ? $slots['stacked-row']
                          ? stackedClasses.hiddenCell
                          : stackedClasses.cell
                        : 'whitespace-nowrap px-4 py-3 sm:px-6'
                    "
                  >
                    <slot :name="`cell-${column.name}`" :row="row">
                      {{ column.value?.(row) }}
                    </slot>
                  </td>
                  <td
                    v-if="$slots.actions"
                    :class="
                      stacked
                        ? stackedClasses.actions
                        : 'whitespace-nowrap px-4 py-3 text-right sm:px-6'
                    "
                  >
                    <div
                      :class="[
                        'flex gap-2',
                        stacked ? stackedClasses.justify : 'justify-end',
                      ]"
                    >
                      <slot name="actions" :row="row" />
                    </div>
                  </td>
                </tr>
                <!-- more rows below the row, e.g. the contents of an opened box; cards: inside the card -->
                <slot
                  v-if="!cards"
                  name="after-row"
                  :row="row"
                  :columns="columns.length + ($slots.actions ? 1 : 0)"
                />
              </template>
              <tr
                v-if="!rows.length"
                :class="cards ? 'col-span-full block' : ''"
              >
                <td
                  :colspan="columns.length + ($slots.actions ? 1 : 0)"
                  class="px-4 py-6 text-center text-ink-muted sm:px-6"
                >
                  Keine Einträge gefunden.
                </td>
              </tr>
            </tbody>
          </table>

          <template #loading>
            <div
              class="flex items-center justify-center gap-2 py-4 text-sm text-ink-muted"
            >
              <div class="h-4 w-4 animate-pulse rounded-full bg-line"></div>
              Lade weitere Einträge …
            </div>
          </template>
        </InfiniteScroll>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import {
  computed,
  nextTick,
  onBeforeUnmount,
  onMounted,
  ref,
  useId,
  watch,
  type PropType,
} from "vue";
import { InfiniteScroll, router, usePage } from "@inertiajs/vue3";

type Row = Record<string, any> & { _version?: number };

/**
 * Table that loads its rows page by page from the server, with server side search, sorting and
 * live update. See documentation/TABLE_POLLING.md.
 *
 * Cells show the value of the column as text; the slot "cell-<column name>" replaces a cell, the
 * slot "actions" adds buttons per row, the slot "after-row" (props: row, columns = number of
 * cells of a row) adds more <tr> right below a row, the slot "toolbar" sits between the search and
 * the rows (filters), the slot "search-actions" right of the search field (sorting); with
 * "stacked", the slot "stacked-row" (props: row, cards) replaces the cells on phones by a card of
 * the page; with "stacked-until" "fit" the rows become cards in a grid as soon as the table does
 * not fit its width (then "after-row" is left out, the card shows such contents itself). While a reload runs the rows fade and a bar runs below the head. Nothing is rendered as
 * html.
 */
const props = defineProps({
  // name of the infinite scroll prop of the page (see app/Support/Table)
  data: {
    type: String,
    required: true,
  },
  columns: {
    type: Array as PropType<TableColumn[]>,
    required: true,
  },
  idFunction: {
    type: Function,
    default: (element: any) => element.id,
  },
  rowClass: {
    type: Function,
    default: () => ({}),
  },
  // show a search field (searched on the server)
  searchable: {
    type: Boolean,
    default: false,
  },
  searchPlaceholder: {
    type: String,
    default: "Suchen …",
  },
  // on phones every row becomes a card with its cells below each other
  stacked: {
    type: Boolean,
    default: false,
  },
  // when the rows are stacked: "sm" on phones; "fit" as cards in a grid as soon as the table no
  // longer fits the width (needs the slot "stacked-row")
  stackedUntil: {
    type: String as PropType<"sm" | "fit">,
    default: "sm",
  },
  // update the loaded rows periodically with the changes on the server
  live: {
    type: Boolean,
    default: true,
  },
  // interval of the live update
  liveInterval: {
    type: Number,
    default: 2500,
  },
  // more props of the page that a reload brings along, e.g. the number of hits
  alsoReload: {
    type: Array as PropType<string[]>,
    default: () => [],
  },
});

const emit = defineEmits<{
  // the search was applied (debounced), e.g. to look the search up as code
  search: [search: string];
}>();

// classes of the stacked rows per breakpoint, written out in full for Tailwind
const STACKED_CLASSES = {
  sm: {
    head: "hidden sm:table-header-group",
    row: "block px-4 py-4 sm:table-row sm:p-0",
    card: "block sm:hidden",
    hiddenCell: "hidden sm:table-cell sm:whitespace-nowrap sm:px-6 sm:py-3",
    cell: "block py-1 sm:table-cell sm:whitespace-nowrap sm:px-6 sm:py-3",
    actions:
      "block pt-2 sm:table-cell sm:whitespace-nowrap sm:px-6 sm:py-3 sm:text-right",
    justify: "sm:justify-end",
  },
  // "fit", the table fits
  table: {
    head: "",
    row: "",
    card: "hidden",
    hiddenCell: "whitespace-nowrap px-4 py-3 sm:px-6",
    cell: "whitespace-nowrap px-4 py-3 sm:px-6",
    actions: "whitespace-nowrap px-4 py-3 text-right sm:px-6",
    justify: "justify-end",
  },
  // "fit", the table is too wide: cards
  cards: {
    head: "hidden",
    row: "block rounded-lg border border-line bg-surface p-4 shadow-sm",
    card: "block",
    hiddenCell: "hidden",
    cell: "block py-1",
    actions: "block pt-2",
    justify: "",
  },
};
const stackedClasses = computed(() =>
  props.stackedUntil === "fit"
    ? STACKED_CLASSES[cards.value ? "cards" : "table"]
    : STACKED_CLASSES.sm,
);

// "fit": cards as soon as the table is wider than its place; back to the table once the place
// reaches the width the table needed (measured when it overflowed), then checked again
const scroller = ref<HTMLElement | null>(null);
const tableElement = ref<HTMLElement | null>(null);
const cards = ref(false);
let neededWidth = 0;
const fitCheck = () => {
  if (props.stackedUntil !== "fit" || !scroller.value || !tableElement.value) {
    return;
  }
  const width = scroller.value.clientWidth;
  if (!cards.value) {
    if (tableElement.value.scrollWidth > width + 1) {
      neededWidth = tableElement.value.scrollWidth;
      cards.value = true;
    }
  } else if (width >= neededWidth) {
    cards.value = false;
    nextTick(fitCheck);
  }
};
let resizeObserver: ResizeObserver | null = null;
onMounted(() => {
  fitCheck();
  if (props.stackedUntil === "fit" && scroller.value) {
    resizeObserver = new ResizeObserver(() => fitCheck());
    resizeObserver.observe(scroller.value);
  }
});
onBeforeUnmount(() => resizeObserver?.disconnect());

const page = usePage();
const tbodyId = `table-${useId()}`;

const getId = (row: Row): number => props.idFunction(row);

// rows of the infinite scroll prop (all loaded pages)
const loadedRows = computed<Row[]>(
  () => (page.props[props.data] as { data?: Row[] } | undefined)?.data ?? [],
);

// local changes of the loaded rows (live update and own actions)
const patchedRows = ref(new Map<number, Row>());
const removedIds = ref(new Set<number>());
const newIds = ref(new Set<number>());

const isNewerOrEqual = (row: Row, otherRow: Row) =>
  (row._version ?? 0) >= (otherRow._version ?? 0);

const rows = computed<Row[]>(() => {
  // rows can be loaded twice (e.g. if rows were added while scrolling), the position of the
  // first occurrence and the newest version of the row is used
  const rowsById = new Map<number, Row>();
  for (const row of loadedRows.value) {
    const id = getId(row);
    const existingRow = rowsById.get(id);
    if (!existingRow || isNewerOrEqual(row, existingRow)) {
      rowsById.set(id, row);
    }
  }

  const result: Row[] = [];
  for (const [id, row] of rowsById) {
    if (removedIds.value.has(id)) {
      continue;
    }

    const patchedRow = patchedRows.value.get(id);
    result.push(
      patchedRow && isNewerOrEqual(patchedRow, row) ? patchedRow : row,
    );
  }

  return result;
});

// "fit": new or other rows can make the table wider
watch(rows, () => nextTick(fitCheck), { flush: "post" });

const clearLocalChanges = () => {
  patchedRows.value = new Map();
  removedIds.value = new Set();
  newIds.value = new Set();
};

/**
 * Get the current query parameters of the page without the page parameter of the infinite scroll.
 */
const getQuery = (): Record<string, string> => {
  const query = Object.fromEntries(
    new URLSearchParams(window.location.search).entries(),
  );
  delete query.page;

  return query;
};

// a reload is running: the rows fade at once, so a click on a column head answers right away
const loading = ref(false);

/**
 * Reload the table from the first page with changed query parameters (sorting, search).
 */
const reload = (changes: Record<string, string | null> = {}) => {
  const query = getQuery();
  for (const [key, value] of Object.entries(changes)) {
    if (value === null || value === "") {
      delete query[key];
    } else {
      query[key] = value;
    }
  }

  router.get(window.location.pathname, query, {
    only: [props.data, ...props.alsoReload],
    reset: [props.data],
    preserveState: true,
    preserveScroll: true,
    replace: true,
    onStart: () => (loading.value = true),
    onFinish: () => (loading.value = false),
    onSuccess: clearLocalChanges,
  });
};

// sorting (on the server): ascending, descending, unsorted
const initialQuery = getQuery();
const sortKey = ref<string | null>(initialQuery.sort ?? null);
const sortDirection = ref<"asc" | "desc">(
  initialQuery.direction === "desc" ? "desc" : "asc",
);

const sortBy = (key: string) => {
  if (sortKey.value !== key) {
    sortKey.value = key;
    sortDirection.value = "asc";
  } else if (sortDirection.value === "asc") {
    sortDirection.value = "desc";
  } else {
    sortKey.value = null;
    sortDirection.value = "asc";
  }

  reload({
    sort: sortKey.value,
    direction: sortKey.value ? sortDirection.value : null,
  });
};

const ariaSort = (column: TableColumn) => {
  if (!column.sortKey || sortKey.value !== column.sortKey) {
    return undefined;
  }

  return sortDirection.value === "asc" ? "ascending" : "descending";
};

const getSortIcon = (key: string): Array<string> => {
  if (sortKey.value === key) {
    return sortDirection.value === "asc"
      ? ["fas", "arrow-down-short-wide"]
      : ["fas", "arrow-up-wide-short"];
  }

  return ["fas", "sort"];
};

// search (on the server)
const searchForm = ref({
  search: initialQuery.search ?? "",
});

let searchTimeout: ReturnType<typeof setTimeout> | null = null;
watch(
  () => searchForm.value.search,
  (search) => {
    // no reload if the search is already applied (e.g. synced from the url)
    if ((search ?? "") === (getQuery().search ?? "")) {
      if (searchTimeout) {
        clearTimeout(searchTimeout);
      }
      return;
    }

    if (searchTimeout) {
      clearTimeout(searchTimeout);
    }
    searchTimeout = setTimeout(() => {
      reload({ search: search ?? null });
      emit("search", search ?? "");
    }, 300);
  },
);

// keep sorting and search in sync with the url (e.g. after a redirect to the page without parameters)
watch(
  () => page.url,
  () => {
    const query = getQuery();
    sortKey.value = query.sort ?? null;
    sortDirection.value = query.direction === "desc" ? "desc" : "asc";
    if ((query.search ?? "") !== (searchForm.value.search ?? "")) {
      searchForm.value.search = query.search ?? "";
    }
  },
);

// live update: only the changes of the loaded rows are fetched
let changesSince = Number(
  page.props.serverTime ?? Math.floor(Date.now() / 1000),
);

const fetchChanges = async () => {
  // a reload brings everything new anyway; asking now would only make it wait on the server
  if (loading.value) {
    return;
  }
  const url = new URL(window.location.href);
  url.searchParams.delete("page");
  url.searchParams.set("changes_since", String(changesSince));
  url.searchParams.set(
    "loaded_ids",
    loadedRows.value.map((row) => getId(row)).join(","),
  );

  const response = await fetch(url, {
    method: "GET",
    credentials: "include",
    headers: {
      Accept: "application/json",
    },
  });

  if (!response.ok) {
    return;
  }

  const changes: {
    time: number;
    rows: Row[];
    removed_ids: number[];
    new_ids: number[];
  } = await response.json();

  changesSince = changes.time;

  if (changes.rows.length) {
    const nextPatchedRows = new Map(patchedRows.value);
    changes.rows.forEach((row) => nextPatchedRows.set(getId(row), row));
    patchedRows.value = nextPatchedRows;
  }

  if (changes.removed_ids.length) {
    removedIds.value = new Set([...removedIds.value, ...changes.removed_ids]);
  }

  const loadedIds = new Set(loadedRows.value.map((row) => getId(row)));
  const unknownNewIds = changes.new_ids.filter((id) => !loadedIds.has(id));
  if (unknownNewIds.length) {
    newIds.value = new Set([...newIds.value, ...unknownNewIds]);
  }
};

const polling = props.live
  ? usePolling(fetchChanges, props.liveInterval)
  : null;

// the page was loaded again without the rows (e.g. after "Zurück"): update them at once;
// changesSince stays, the rows are as old as it (own poll answers do not change serverTime)
watch(
  () => page.props.serverTime,
  () => polling?.run(),
);

/**
 * Update fields of a loaded row immediately (e.g. after an own action).
 */
const patchRow = (id: number, fields: Row) => {
  const currentRow = rows.value.find((row) => getId(row) === id);
  if (!currentRow) {
    return;
  }

  const nextPatchedRows = new Map(patchedRows.value);
  nextPatchedRows.set(id, { ...currentRow, ...fields });
  patchedRows.value = nextPatchedRows;
};

/**
 * Remove a loaded row immediately (e.g. after an own action).
 */
const removeRow = (id: number) => {
  removedIds.value = new Set([...removedIds.value, id]);
};

/**
 * Fetch the changes of the loaded rows immediately.
 */
const refresh = () => polling?.run();

defineExpose({
  rows,
  patchRow,
  removeRow,
  refresh,
  reload,
});
</script>

<style>
@keyframes ui-table-loading {
  from {
    left: -33%;
  }
  to {
    left: 100%;
  }
}
</style>
