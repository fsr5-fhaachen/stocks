<template>
  <!-- list as cards: the contents inside the card of the box, a line on the left per level -->
  <div v-if="cards" class="mt-3 space-y-3 border-l-4 border-line pl-3">
    <p v-if="loading && !rows.length" class="text-sm text-ink-muted">
      Lade Inhalt …
    </p>
    <div v-for="row in rows" :key="row.id">
      <InventoryItemCell
        v-model:selected="selected"
        :row="row"
        column="card"
        expandable
        :open="open.has(row.id)"
        @toggle="toggle(row.id)"
      />
      <InventoryItemContents
        v-if="open.has(row.id)"
        v-model:selected="selected"
        :box="row"
        :columns="columns"
        :depth="depth + 1"
        cards
      />
    </div>
    <p v-if="more" class="text-sm">
      … und {{ more }} weitere
      <UiLink :href="`/inventory/items/${box.id}`">in der Box</UiLink>
    </p>
  </div>

  <!-- list as table: one row per item below the row of the box -->
  <template v-else>
    <tr v-if="loading && !rows.length">
      <td :colspan="columns.length" :class="cellClass">
        <span class="text-ink-muted" :style="indent">Lade Inhalt …</span>
      </td>
    </tr>
    <template v-for="row in rows" :key="row.id">
      <tr>
        <td v-for="column in columns" :key="column.name" :class="cellClass">
          <InventoryItemCell
            v-model:selected="selected"
            :row="row"
            :column="column.name"
            :depth="depth"
            expandable
            :open="open.has(row.id)"
            @toggle="toggle(row.id)"
          />
        </td>
      </tr>
      <InventoryItemContents
        v-if="open.has(row.id)"
        v-model:selected="selected"
        :box="row"
        :columns="columns"
        :depth="depth + 1"
      />
    </template>
    <tr v-if="more">
      <td :colspan="columns.length" :class="cellClass">
        <span :style="indent">
          … und {{ more }} weitere
          <UiLink :href="`/inventory/items/${box.id}`">in der Box</UiLink>
        </span>
      </td>
    </tr>
  </template>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch, type PropType } from "vue";

/**
 * Contents of an opened box in the grouped item list: one row per item directly in the box, boxes
 * in it can be opened again. Loaded when the box is opened, again when the row of the box changes
 * (live update of the table); the rows themselves are not followed live. As rows of the table, or
 * as cards inside the card of the box when the list shows cards.
 */
const props = defineProps({
  box: { type: Object as PropType<ItemRow>, required: true },
  columns: { type: Array as PropType<TableColumn[]>, required: true },
  // level below the list, 1 for the contents of a box of the list
  depth: { type: Number, default: 1 },
  // the list shows cards (UiTable "fit"): the contents go inside the card of the box
  cards: { type: Boolean, default: false },
});

// ids of the items chosen for printing labels
const selected = defineModel<number[]>("selected", { required: true });

const rows = ref<ItemRow[]>([]);
const more = ref(0);
const loading = ref(false);

const load = async () => {
  loading.value = true;
  try {
    const response = await fetch(`/inventory/items/${props.box.id}/contents`, {
      headers: { Accept: "application/json" },
    });
    if (response.ok) {
      const data: { rows: ItemRow[]; more: number } = await response.json();
      rows.value = data.rows;
      more.value = data.more;
    }
  } finally {
    loading.value = false;
  }
};
onMounted(load);
watch(() => [props.box._version, props.box.contents_count], load);

// opened boxes of this level
const open = ref(new Set<number>());
const toggle = (id: number) => {
  const next = new Set(open.value);
  if (!next.delete(id)) {
    next.add(id);
  }
  open.value = next;
};

// cells like those of UiTable
const cellClass = "whitespace-nowrap bg-surface-muted/40 px-4 py-3 sm:px-6";
const indent = computed(() => ({
  paddingLeft: `${props.depth * 1.75}rem`,
}));
</script>
