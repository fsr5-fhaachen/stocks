<template>
  <!-- name with selection, photo and, for a box in the grouped list, the button to open it -->
  <div
    v-if="column === 'name'"
    class="flex items-center gap-3"
    :style="{ '--depth': depth }"
    :class="depth ? 'pl-[calc(var(--depth)*1.75rem)]' : ''"
  >
    <button
      v-if="expandable && row.contents_count"
      type="button"
      class="-ml-1 w-5 shrink-0 text-ink-muted hover:text-ink"
      :aria-label="open ? 'Inhalt zuklappen' : 'Inhalt aufklappen'"
      :aria-expanded="open"
      @click="emit('toggle')"
    >
      <FontAwesomeIcon
        :icon="['fas', open ? 'chevron-down' : 'chevron-right']"
      />
    </button>
    <span v-else-if="expandable" class="-ml-1 w-5 shrink-0" />
    <!-- selection for the actions on several items (InventoryBatchActions) -->
    <input
      v-if="selectable"
      v-model="selected"
      type="checkbox"
      :value="row.id"
      class="h-4 w-4 shrink-0 rounded border-line text-accent focus:ring-accent"
      :aria-label="`${row.name} auswählen`"
    />
    <img
      v-if="row.photo_url"
      :src="row.photo_url"
      alt=""
      class="h-10 w-10 shrink-0 rounded object-cover"
      loading="lazy"
    />
    <div
      v-else
      class="flex h-10 w-10 shrink-0 items-center justify-center rounded bg-surface-muted text-ink-muted"
    >
      <FontAwesomeIcon
        :icon="['fas', row.is_container ? 'box' : 'boxes-stacked']"
      />
    </div>
    <div class="min-w-0">
      <UiLink :href="`/inventory/items/${row.id}`" class="font-medium">
        {{ row.name }}
      </UiLink>
      <p class="font-mono text-xs text-ink-muted">
        {{ row.number }}
        <UiBadge v-if="expandable && row.contents_count" class="ml-1">
          {{ row.contents_count }}
          {{ row.contents_count === 1 ? "Teil" : "Teile" }}
        </UiBadge>
      </p>
    </div>
  </div>

  <span v-else-if="column === 'quantity' && row.kind === 'bulk'">
    <!-- pieces away (lent, missing): vorhanden / gesamt -->
    <template
      v-if="row.quantity_here !== null && row.quantity_here < row.quantity"
      ><span :title="`${row.quantity_here} vorhanden von ${row.quantity}`"
        >{{ row.quantity_here }} / {{ row.quantity }}</span
      >
      {{ row.unit }}</template
    >
    <template v-else>{{ row.quantity }} {{ row.unit }}</template>
  </span>

  <template v-else-if="column === 'category'">{{ row.category }}</template>

  <div
    v-else-if="column === 'place'"
    class="flex flex-wrap items-center gap-1.5"
  >
    <!-- bulk items lie at their places, not at one -->
    <span v-if="row.kind === 'bulk'" class="text-ink-muted">
      {{
        row.places_count === 1
          ? "an 1 Stelle"
          : `an ${row.places_count ?? 0} Stellen`
      }}
    </span>
    <InventoryPlaceLink v-else :place="row.place" empty="kein Ort" />
    <UiBadge v-if="row.away_from_home" variant="warning">
      nicht am Stammplatz
    </UiBadge>
    <UiBadge
      v-for="badge in row.badges"
      :key="badge.text"
      :variant="badge.variant === 'info' ? 'accent' : badge.variant"
    >
      {{ badge.text }}
    </UiBadge>
  </div>

  <!-- card (list too narrow for the table): name with photo, then quantity · category · place in one line, then the badges -->
  <div v-else-if="column === 'card'" class="space-y-2">
    <ItemCell
      v-model:selected="selected"
      :row="row"
      column="name"
      :expandable="expandable"
      :open="open"
      @toggle="emit('toggle')"
    />
    <div class="space-y-1.5" :style="{ paddingLeft: `${cardIndent}rem` }">
      <p class="text-sm text-ink-muted">
        <template v-for="(part, index) in summary" :key="index"
          ><span v-if="index" aria-hidden="true"> · </span
          ><span :class="part.strong ? 'font-medium text-ink' : ''">{{
            part.text
          }}</span></template
        ><template v-if="row.kind !== 'bulk'"
          ><span v-if="summary.length" aria-hidden="true"> · </span
          ><InventoryPlaceLink :place="row.place" empty="kein Ort"
        /></template>
      </p>
      <div class="flex flex-wrap gap-1.5">
        <UiBadge :variant="row.condition_is_defect ? 'danger' : 'neutral'">
          {{ row.condition }}
        </UiBadge>
        <UiBadge v-if="row.retired">ausgemustert</UiBadge>
        <UiBadge v-if="row.short" variant="danger">Mangel</UiBadge>
        <UiBadge v-if="row.away_from_home" variant="warning">
          nicht am Stammplatz
        </UiBadge>
        <UiBadge
          v-for="badge in row.badges"
          :key="badge.text"
          :variant="badge.variant === 'info' ? 'accent' : badge.variant"
        >
          {{ badge.text }}
        </UiBadge>
      </div>
    </div>
  </div>

  <div v-else-if="column === 'condition'" class="flex flex-wrap gap-1.5">
    <UiBadge :variant="row.condition_is_defect ? 'danger' : 'neutral'">
      {{ row.condition }}
    </UiBadge>
    <UiBadge v-if="row.retired">ausgemustert</UiBadge>
    <!-- below the minimum stock or a place below its target -->
    <UiBadge v-if="row.short" variant="danger">Mangel</UiBadge>
  </div>
</template>

<script setup lang="ts">
import { computed, type PropType } from "vue";

/**
 * A cell of the item list (pages/Inventory/Items/Index.vue), also used for the contents of an
 * opened box (InventoryItemContents), so both look the same. "card" is the card of a
 * row when the table does not fit (UiTable "fit").
 */
const props = defineProps({
  row: { type: Object as PropType<ItemRow>, required: true },
  // name of the column: name, quantity, category, place, condition; "card" is the whole row as
  // card (UiTable slot "stacked-row")
  column: { type: String, required: true },
  // level below the list: 0 for rows of the list, 1 for the contents of a box …
  depth: { type: Number, default: 0 },
  // grouped list: a box can be opened
  expandable: { type: Boolean, default: false },
  open: { type: Boolean, default: false },
});

const emit = defineEmits<{ toggle: [] }>();

// ids of the items chosen for the actions of the bar (InventoryBatchActions)
const selected = defineModel<number[]>("selected", { required: true });

const { can } = usePermissions();

// a row can be chosen as soon as one action of the bar is allowed; retired items have none
const selectable = computed(
  () =>
    !props.row.retired &&
    [
      "labels.print",
      "inventory.edit",
      "inventory.move",
      "inventory.retire",
    ].some((permission) => can(permission)),
);

// "card": the lines below the name start where the name starts (arrow, box to tick, photo)
const cardIndent = computed(
  () => (props.expandable ? 1.75 : 0) + (selectable.value ? 1.75 : 0) + 3.25,
);

// "card": quantity of bulk items, category and the places of bulk items in one line; the place of
// a single item follows as link
const summary = computed(() => {
  const row = props.row;
  const parts: { text: string; strong?: boolean }[] = [];
  if (row.kind === "bulk") {
    const quantity =
      row.quantity_here !== null && row.quantity_here < row.quantity
        ? `${row.quantity_here} / ${row.quantity}`
        : String(row.quantity);
    parts.push({ text: `${quantity} ${row.unit ?? ""}`.trim(), strong: true });
  }
  if (row.category) {
    parts.push({ text: row.category });
  }
  if (row.kind === "bulk") {
    parts.push({
      text:
        row.places_count === 1
          ? "an 1 Stelle"
          : `an ${row.places_count ?? 0} Stellen`,
    });
  }
  return parts;
});
</script>
