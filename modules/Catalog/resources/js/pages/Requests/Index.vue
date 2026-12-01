<template>
  <UiPageHeader
    title="Anfragen"
    description="Anfragen der öffentlichen Seite. Aus einer angenommenen Anfrage wird ein Buchungsentwurf."
  />

  <UiCard flush>
    <div
      class="flex flex-wrap items-end gap-4 border-b border-line p-4 sm:px-6"
    >
      <UiSelect
        v-model="status"
        label="Stand"
        :options="statuses"
        class="max-w-xs"
        @update:model-value="apply"
      />
      <UiCheckbox
        v-model="unconfirmed"
        label="Unbestätigte zeigen"
        description="Die Person hat den Link in der Mail noch nicht geöffnet."
        @update:model-value="apply"
      />
    </div>
    <UiTable
      ref="table"
      data="requests"
      :columns="columns"
      searchable
      search-placeholder="Nummer, Name, E-Mail oder Zweck"
      stacked
    >
      <template #cell-number="{ row }">
        <UiLink :href="`/catalog/requests/${row.id}`" class="font-medium">{{
          row.number
        }}</UiLink>
      </template>
      <template #cell-status="{ row }">
        <UiBadge :variant="row.status_variant">{{ row.status_label }}</UiBadge>
      </template>
      <template #cell-pickup="{ row }">
        {{ formatSpan(row.pickup_at, row.return_at) }}
      </template>
      <template #cell-created="{ row }">
        <UiDateTime :value="row.created_at" />
      </template>
    </UiTable>
  </UiCard>
</template>

<script setup lang="ts">
import { ref } from "vue";
import { formatSpan } from "../../selection";

/**
 * List of the requests of the public page, filter by status, unconfirmed ones on request.
 */
const props = defineProps<{
  statuses: Option[];
  filters: { status?: string; unconfirmed?: string };
}>();

const table = ref<{
  reload: (changes: Record<string, string | null>) => void;
} | null>(null);
const status = ref<string | null>(props.filters.status ?? null);
const unconfirmed = ref(props.filters.unconfirmed === "1");

const columns: TableColumn[] = [
  { name: "number", header: "Nummer", sortKey: "number" },
  { name: "status", header: "Stand" },
  { name: "name", header: "Name", value: (row) => row.name },
  {
    name: "affiliation",
    header: "Fachschaft",
    value: (row) => row.affiliation,
  },
  { name: "purpose", header: "Zweck", value: (row) => row.purpose },
  {
    name: "items",
    header: "Positionen",
    value: (row) => `${row.items_count}${row.free_text ? " + Freitext" : ""}`,
  },
  { name: "pickup", header: "Zeitraum", sortKey: "pickup" },
  { name: "created", header: "Eingang", sortKey: "created" },
];

const apply = () =>
  table.value?.reload({
    status: status.value,
    unconfirmed: unconfirmed.value ? "1" : null,
  });
</script>
