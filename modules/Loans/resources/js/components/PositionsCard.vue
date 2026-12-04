<template>
  <UiCard title="Positionen" flush>
    <template #actions>
      <LoansStatusBadge :loan="loan" />
    </template>
    <ul v-if="positions.length" class="divide-y divide-line">
      <li
        v-for="position in positions"
        :key="position.id"
        class="space-y-1 px-4 py-3 sm:px-6"
      >
        <div class="flex flex-wrap items-start justify-between gap-2">
          <div class="min-w-0">
            <p class="font-medium">
              <FontAwesomeIcon
                v-if="position.item.is_container"
                :icon="['fas', 'box']"
                class="mr-1 text-ink-muted"
              />
              <UiLink :href="`/inventory/items/${position.item.id}`">{{
                position.item.name
              }}</UiLink>
            </p>
            <p class="text-sm text-ink-muted">
              <span class="font-mono">{{ position.item.number }}</span>
              <template v-if="position.item.kind === 'bulk'">
                · {{ position.quantity }} {{ position.item.unit }}</template
              >
              <template v-if="position.consumed_quantity">
                · {{ position.consumed_quantity }} verbraucht</template
              >
              · {{ position.condition }}
              <template v-if="position.return_state">
                · {{ position.return_state }}</template
              >
              <template
                v-if="
                  ['issued', 'unchecked', 'closed', 'defects'].includes(
                    loan.status,
                  ) && !position.issued_at
                "
              >
                · <strong>Rest, noch nicht ausgegeben</strong></template
              >
            </p>
            <UiNote v-if="position.issue_defect" tone="danger"
              >Mangel bei der Ausgabe: {{ position.issue_defect }}</UiNote
            >
            <UiNote
              v-if="position.return_note"
              :tone="position.return_defect ? 'danger' : 'info'"
              >{{ position.return_note }}</UiNote
            >
          </div>
          <div
            v-if="editable && !position.issued_at"
            class="flex flex-wrap items-center gap-2"
          >
            <UiStepper
              v-if="position.item.kind === 'bulk'"
              v-model="quantities[position.id]"
              label="Menge"
              hide-label
              required
              :min="1"
              :max="position.item.stock"
              :unit="position.item.unit"
              @commit="setQuantity(position.id, $event)"
            />
            <!-- pieces used up or broken before the issue: off the stock and the position -->
            <UiButton
              v-if="
                position.item.kind === 'bulk' &&
                takeOffReasonsOf(position).length > 0
              "
              variant="ghost"
              size="sm"
              icon="box-archive"
              :aria-label="`${position.item.name} verbraucht oder ausmustern`"
              @click="openTakeOff(position)"
            />
            <UiButton
              variant="ghost"
              size="sm"
              icon="xmark"
              :aria-label="`${position.item.name} entfernen`"
              @click="remove(position.id)"
            />
          </div>
        </div>
        <!-- availability in the time of the loan -->
        <template v-if="position.check">
          <UiNote v-if="position.check.problem" tone="danger">{{
            position.check.problem
          }}</UiNote>
          <UiNote
            v-for="conflict in position.check.conflicts"
            :key="conflict.id"
            tone="danger"
          >
            Kollision mit
            <UiLink :href="`/loans/${conflict.id}`">{{
              conflict.title
            }}</UiLink>, {{ formatDateTime(conflict.pickup_at) }} bis
            {{
              conflict.overdue
                ? "zur Rückgabe (überfällig)"
                : formatDateTime(conflict.return_at)
            }}.
          </UiNote>
          <UiNote
            v-if="position.check.free !== null && position.check.blocked"
            tone="danger"
          >
            Frei sind nur {{ position.check.free }} {{ position.item.unit }}.
          </UiNote>
          <p v-if="position.check.next_free" class="text-sm">
            Nächster freier Termin:
            {{ formatDateTime(position.check.next_free) }}
          </p>
          <p
            v-for="draft in position.check.drafts"
            :key="draft.id"
            class="text-sm text-ink-muted"
          >
            Vorgemerkt im Entwurf
            <UiLink :href="`/loans/${draft.id}`">{{ draft.number }}</UiLink>
            ({{ formatDateTime(draft.pickup_at) }} bis
            {{ formatDateTime(draft.return_at)
            }}<template v-if="draft.created_by"
              >, {{ draft.created_by }}</template
            >)
          </p>
          <UiNote
            v-for="hint in position.check.hints"
            :key="hint"
            tone="warning"
            >{{ hint }}</UiNote
          >
        </template>
        <p
          v-for="check in position.box_checks"
          :key="check.checked_at"
          class="text-sm text-ink-muted"
        >
          <FontAwesomeIcon :icon="['fas', 'clipboard-check']" class="mr-1" />
          Kontrolliert von {{ check.name }} am
          <UiDateTime :value="check.checked_at" /> ({{ check.ticked }} von
          {{ check.total }} abgehakt)
        </p>
      </li>
    </ul>
    <UiEmptyState v-else icon="boxes-stacked" title="Noch keine Positionen" />
    <div v-if="editable" class="space-y-3 border-t border-line p-4 sm:px-6">
      <!-- after the issue: what is added is rest and leaves with the next issue -->
      <UiNote v-if="loan.status === 'issued'" tone="info">
        Was dazukommt, ist Rest: gebucht und reserviert bis zur Rückgabe. Es
        geht mit „Rest ausgeben“ raus, mit einer Materialliste „Nachtrag“, die
        beide unterschreiben.
      </UiNote>
      <LoansItemPicker :loan-id="loan.id" />
    </div>
  </UiCard>

  <UiModal
    v-if="takingOff"
    :title="`${takingOff.item.name}: verbraucht oder ausmustern`"
    @close="takingOff = null"
  >
    <form class="space-y-5" @submit.prevent="takeOff">
      <UiStepper
        v-model="takeOffForm.quantity"
        label="Menge"
        :min="1"
        :max="takingOff.quantity"
        :unit="takingOff.item.unit"
        required
        :hint="`Gebucht sind ${takingOff.quantity} ${takingOff.item.unit ?? ''}. Die Stücke gehen von ihrem Platz ab, die Position wird kleiner.`"
        :error="takeOffForm.errors.quantity"
      />
      <UiSelect
        v-model="takeOffForm.reason"
        label="Grund"
        :options="takeOffReasonOptions"
        :placeholder="null"
        :error="takeOffForm.errors.reason"
      />
      <UiInput
        v-model="takeOffForm.note"
        label="Notiz (optional)"
        :error="takeOffForm.errors.note"
      />
      <UiButton type="submit" class="w-full" :disabled="takeOffForm.processing">
        Ausbuchen
      </UiButton>
    </form>
  </UiModal>
</template>

<script setup lang="ts">
import { computed, reactive, ref, watch } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import { formatDateTime, type LoanSummary } from "../http";
import LoansStatusBadge from "./StatusBadge.vue";
import LoansItemPicker from "./ItemPicker.vue";

type LoanRef = {
  id: number;
  number: string;
  title: string;
  pickup_at: string;
  return_at: string;
  overdue?: boolean;
  created_by?: string | null;
};

export type Position = {
  id: number;
  item: {
    id: number;
    number: string;
    name: string;
    unit: string | null;
    kind: string;
    is_container: boolean;
    stock: number;
    consumable: boolean;
  };
  quantity: number;
  condition: string;
  return_state: string | null;
  issued_at: string | null;
  issue_defect: string | null;
  return_note: string | null;
  // the return note describes a defect (not "ok")
  return_defect: boolean;
  consumed_quantity: number | null;
  check: {
    problem: string | null;
    conflicts: LoanRef[];
    drafts: LoanRef[];
    hints: string[];
    free: number | null;
    next_free: string | null;
    blocked: boolean;
  } | null;
  box_checks: {
    name: string;
    checked_at: string;
    ticked: number;
    total: number;
  }[];
};

/**
 * Positions of a loan with their availability, on the page of the loan and in its form. Until the
 * issue they can be added, changed and removed; after it only the rest (what did not leave yet)
 * changes and new positions become rest, until the return time (ChangePositions).
 */
const props = defineProps<{
  loan: LoanSummary;
  positions: Position[];
  takeOffReasons: Option[];
  // loans.manage and the positions can still change (LoanController::positionsEditable())
  editable: boolean;
}>();

const { can } = usePermissions();

// the form of the loan keeps what was typed while positions change
const options = { preserveScroll: true, preserveState: true };
const remove = (id: number) =>
  router.delete(`/loans/${props.loan.id}/positions/${id}`, options);
// "Verbraucht" / "Ausmustern" of pieces of a bulk position not issued yet (also a rest)
const takingOff = ref<Position | null>(null);
const takeOffForm = useForm({
  quantity: 1 as number | null,
  reason: "consumed",
  note: "",
});
// "verbraucht" only for consumables and with inventory.move, the others with inventory.retire
const takeOffReasonsOf = (position: Position) =>
  props.takeOffReasons.filter((option) =>
    option.value === "consumed"
      ? position.item.consumable && can("inventory.move")
      : can("inventory.retire"),
  );
const takeOffReasonOptions = computed(() =>
  takingOff.value ? takeOffReasonsOf(takingOff.value) : [],
);
const openTakeOff = (position: Position) => {
  takeOffForm.reset();
  takeOffForm.clearErrors();
  takeOffForm.reason = String(takeOffReasonsOf(position)[0]?.value ?? "");
  takingOff.value = position;
};
const takeOff = () =>
  takeOffForm.post(
    `/loans/${props.loan.id}/positions/${takingOff.value!.id}/take-off`,
    {
      ...options,
      // its errors stay in the dialog, not in the alerts of the page
      errorBag: "takeOff",
      onSuccess: () => (takingOff.value = null),
    },
  );
// quantities of the bulk positions, after every answer what was stored
const quantities = reactive<Record<number, number | null>>({});
watch(
  () => props.positions,
  (positions) =>
    positions.forEach((position) => {
      quantities[position.id] = position.quantity;
    }),
  { immediate: true },
);
const setQuantity = (id: number, quantity: number | null) =>
  quantity !== null &&
  router.put(`/loans/${props.loan.id}/positions/${id}`, { quantity }, options);
</script>
