<template>
  <div v-if="data" class="grid gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
      <UiCard title="Buchungen" flush>
        <template v-if="can('loans.manage')" #actions>
          <UiButton
            size="sm"
            icon="plus"
            :href="`/loans/create?event=${event.id}`"
            >Buchung dazu</UiButton
          >
        </template>
        <ul v-if="data.loans.length" class="divide-y divide-line">
          <li
            v-for="loan in data.loans"
            :key="loan.id"
            class="flex flex-wrap items-center justify-between gap-2 px-4 py-2 sm:px-6"
          >
            <span>
              <UiLink :href="`/loans/${loan.id}`" class="font-medium">{{
                loan.title
              }}</UiLink>
              <span class="block text-xs text-ink-muted"
                >{{ formatDateTime(loan.pickup_at) }} bis
                {{ formatDateTime(loan.return_at) }} ·
                {{ loan.responsible }}</span
              >
            </span>
            <LoansStatusBadge :loan="loan" />
          </li>
        </ul>
        <UiEmptyState
          v-else
          icon="calendar-check"
          title="Noch keine Buchungen"
        />
      </UiCard>
      <UiCard
        v-if="data.materials.length"
        title="Gemeinsame Materialliste"
        flush
      >
        <table class="min-w-full divide-y divide-line text-sm">
          <tbody class="divide-y divide-line">
            <tr v-for="(row, index) in data.materials" :key="index">
              <td
                class="py-2 pr-2 font-mono text-xs"
                :style="{ paddingLeft: `${1 + row.depth * 1.25}rem` }"
              >
                {{ row.number }}
              </td>
              <td :class="['py-2', row.depth === 0 ? 'font-medium' : '']">
                {{ row.name }}
              </td>
              <td class="py-2">
                {{ row.bulk ? `${row.quantity} ${row.unit}` : "" }}
              </td>
              <td class="py-2 pr-4 font-mono text-xs text-ink-muted">
                {{ row.loan }}
              </td>
            </tr>
          </tbody>
        </table>
      </UiCard>
    </div>
    <UiCard title="Ausleihende Person" class="order-first lg:order-none">
      <p class="mb-3 text-sm text-ink-muted">
        Vorschlag für neue Buchungen dieser Veranstaltung.
      </p>
      <LoansContactPicker
        v-if="can('loans.manage')"
        v-model="borrower"
        label="Ausleihende Person"
        :councils="data.councils"
        :error="error"
        @update:model-value="saveBorrower"
      />
      <p v-else class="text-sm">{{ data.borrower?.name ?? "–" }}</p>
    </UiCard>
  </div>
  <UiCard v-else>
    <p class="text-sm text-ink-muted">Wird geladen …</p>
  </UiCard>
</template>

<script setup lang="ts">
import { onMounted, ref } from "vue";
import {
  formatDateTime,
  getJson,
  sendJson,
  type Contact,
  type LoanSummary,
} from "../http";
import LoansStatusBadge from "./StatusBadge.vue";
import LoansContactPicker from "./ContactPicker.vue";

/**
 * Tab "Material" on the page of an event (module "events"): its loans, their common material list
 * and the borrower suggested for new loans of the event.
 */
const props = defineProps<{
  event: { id: number; name: string };
}>();

type Material = {
  number: string;
  name: string;
  quantity: number;
  unit: string | null;
  bulk: boolean;
  depth: number;
  loan: string;
};

const { can } = usePermissions();
const data = ref<{
  loans: LoanSummary[];
  materials: Material[];
  // a deleted contact is only its name
  borrower: Contact | { id: null; name: string } | null;
  councils: Option[];
} | null>(null);
const borrower = ref<Contact | null>(null);
const error = ref<string | null>(null);

onMounted(async () => {
  data.value = await getJson(`/loans/events/${props.event.id}/material`);
  borrower.value =
    data.value?.borrower?.id != null ? (data.value.borrower as Contact) : null;
});

// the picker hands over the chosen contact; it is saved right away
const saveBorrower = async (contact: Contact | null) => {
  const result = await sendJson<{ borrower: Contact | null }>(
    "PUT",
    `/loans/events/${props.event.id}/borrower`,
    { contact_id: contact?.id ?? null },
  );
  error.value = result.ok ? null : (Object.values(result.errors)[0] ?? null);
};
</script>
