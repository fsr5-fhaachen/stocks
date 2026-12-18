<template>
  <UiPageHeader
    :title="loan.number"
    :description="loan.purpose ?? loan.kind_label"
  >
    <template v-if="loan.status === 'draft'">
      <UiButton
        v-if="can('loans.manage')"
        icon="check"
        @click="loan.kind === 'internal' ? confirm() : (confirmOpen = true)"
        >Bestätigen</UiButton
      >
    </template>
    <UiButton
      v-if="
        loan.status === 'confirmed' && !loan.not_picked_up && can('loans.issue')
      "
      icon="right-from-bracket"
      :href="`/loans/${loan.id}/issue`"
    >
      Ausgeben
    </UiButton>
    <!-- the rest of a partial issue leaves later with a material list of its own -->
    <UiButton
      v-if="hasRest && can('loans.issue')"
      :icon="restExpired ? 'xmark' : 'right-from-bracket'"
      :variant="restExpired ? 'secondary' : 'primary'"
      :href="`/loans/${loan.id}/issue`"
    >
      {{ restExpired ? "Rest streichen" : "Rest ausgeben" }}
    </UiButton>
    <UiButton
      v-if="loan.status === 'issued' && can('loans.issue')"
      icon="rotate-left"
      :href="`/loans/${loan.id}/return`"
    >
      Zurücknehmen
    </UiButton>
    <UiButton
      v-if="loan.status === 'unchecked' && can('loans.issue')"
      icon="clipboard-check"
      :href="`/loans/${loan.id}/inspect`"
    >
      Prüfen
    </UiButton>
    <UiButton
      v-if="loan.status === 'issued' && can('loans.manage')"
      variant="secondary"
      icon="clock"
      @click="extendOpen = true"
    >
      Verlängern
    </UiButton>
    <!-- after the issue only purpose, notes and event change (see the form) -->
    <UiButton
      v-if="loan.status !== 'cancelled' && can('loans.manage')"
      variant="secondary"
      icon="pen"
      :href="`/loans/${loan.id}/edit`"
    >
      Bearbeiten
    </UiButton>
    <UiButton
      v-if="
        ['confirmed', 'issued'].includes(loan.status) && can('loans.manage')
      "
      variant="secondary"
      icon="file-pdf"
      :href="`/loans/${loan.id}/confirmation.pdf`"
      external
    >
      Buchungsbestätigung
    </UiButton>
    <UiButton
      v-if="
        loan.status === 'defects' &&
        !loan.defects_closed_at &&
        can('loans.cancel')
      "
      variant="secondary"
      icon="check-double"
      @click="defectsOpen = true"
    >
      Mängel abschließen
    </UiButton>
    <UiButton
      v-if="isOpen && can('loans.cancel')"
      variant="ghost"
      icon="ban"
      @click="cancelOpen = true"
      >Stornieren</UiButton
    >
    <UiButton
      v-if="loan.status === 'draft' && can('loans.manage')"
      variant="ghost"
      icon="trash"
      @click="deleteOpen = true"
      >Löschen</UiButton
    >
    <UiButton
      v-if="loan.archivable && !loan.archived_at && can('loans.archive')"
      variant="ghost"
      icon="box-archive"
      @click="archive"
      >Archivieren</UiButton
    >
  </UiPageHeader>

  <div class="space-y-4">
    <UiAlert v-if="loan.archived_at" type="info">
      Archiviert am <UiDateTime :value="loan.archived_at" />
      <template v-if="loan.archiver"> von {{ loan.archiver }}</template
      >. Die Buchungsliste zeigt sie nur mit „Archiv“.
      <button
        v-if="can('loans.archive')"
        type="button"
        class="ml-1 font-bold underline"
        @click="restore"
      >
        Aus dem Archiv holen
      </button>
    </UiAlert>
    <UiAlert v-if="errorMessages.length" type="error">{{
      errorMessages.join(" ")
    }}</UiAlert>
    <UiAlert v-if="problems.length" type="warning">
      Zum Bestätigen fehlt noch: {{ problems.join(" ") }}
    </UiAlert>
    <UiAlert v-if="loan.overdue_days" type="error">
      Seit {{ loan.overdue_days }}
      {{ loan.overdue_days === 1 ? "Tag" : "Tagen" }} überfällig. Die
      Gegenstände bleiben belegt, bis die Rückgabe gebucht ist.
    </UiAlert>
    <UiAlert v-if="loan.not_picked_up" type="error">
      Nicht abgeholt: der Rückgabetermin ist vorbei. Die Buchung reserviert
      nichts mehr. Storniere sie oder gib ihr unter „Bearbeiten“ einen neuen
      Zeitraum.
    </UiAlert>
    <UiAlert v-if="restExpired" type="warning">
      Der Rest wurde nicht abgeholt und reserviert nichts mehr. Streiche ihn auf
      der Ausgabeseite oder verlängere die Buchung, um ihn noch auszugeben.
    </UiAlert>
    <UiAlert v-if="loan.status === 'cancelled'" type="warning">
      Storniert am <UiDateTime :value="loan.cancelled_at" />:
      {{ loan.cancelled_reason }}
    </UiAlert>
    <UiAlert v-if="loan.status === 'unchecked'" type="warning">
      Angenommen, ungeprüft. Die Prüfung ist offen; erst danach ist die Buchung
      abgeschlossen.
    </UiAlert>
    <UiAlert
      v-if="loan.status === 'defects'"
      :type="loan.defects_closed_at ? 'info' : 'error'"
    >
      <template v-if="loan.defects_closed_at"
        >Mängel abgeschlossen am <UiDateTime :value="loan.defects_closed_at" />:
        {{ loan.defects_note }}</template
      >
      <template v-else
        >Zurück mit Mängeln. Die Mängel sind offen, bis jemand sie mit einer
        Notiz abschließt.</template
      >
    </UiAlert>
    <!-- still missing: turns up ("Wieder da") or is written off when the defects are closed -->
    <UiCard
      v-if="missing.length"
      id="vermisst"
      title="Vermisst"
      description="Taucht etwas wieder auf: „Wieder da“. Beim Abschließen der Mängel wird der Rest als verloren ausgemustert."
      flush
    >
      <ul class="divide-y divide-line">
        <li
          v-for="row in missing"
          :key="row.id"
          class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 sm:px-6"
        >
          <div class="min-w-0">
            <p class="break-words font-medium">{{ row.name }}</p>
            <p class="text-sm text-ink-muted">
              <span class="whitespace-nowrap font-mono">{{ row.number }}</span>
              <template v-if="row.quantity">
                · {{ row.quantity }} {{ row.unit }}</template
              >
            </p>
          </div>
          <UiButton
            v-if="can('loans.issue')"
            variant="secondary"
            size="sm"
            icon="rotate-left"
            @click="found(row.id)"
          >
            Wieder da
          </UiButton>
        </li>
      </ul>
    </UiCard>
    <!-- request of the borrower page for a later return -->
    <UiAlert
      v-if="borrowerPage?.extension && can('loans.manage')"
      id="verlaengerung"
      type="warning"
    >
      Verlängerung angefragt bis
      <strong>{{
        formatDateTime(borrowerPage.extension.requested_return_at)
      }}</strong>
      (bisher {{ formatDateTime(loan.return_at) }})<template
        v-if="borrowerPage.extension.note"
        >: „{{ borrowerPage.extension.note }}“</template
      >.
      <span class="mt-2 flex flex-wrap gap-2">
        <UiButton size="sm" icon="check" @click="decide('accept')"
          >Annehmen</UiButton
        >
        <UiButton
          size="sm"
          variant="secondary"
          icon="xmark"
          @click="declineOpen = true"
          >Ablehnen</UiButton
        >
      </span>
    </UiAlert>
    <UiAlert v-if="pendingStow" type="info">
      {{ pendingStow }}
      {{ pendingStow === 1 ? "Gegenstand ist" : "Gegenstände sind" }} zurück,
      aber noch nicht eingeräumt.
      <UiLink href="/loans/returns" class="ml-1 font-bold">Einräumen</UiLink>
    </UiAlert>
  </div>

  <div class="mt-6 grid gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
      <LoansPositionsCard
        :loan="loan"
        :positions="positions"
        :take-off-reasons="takeOffReasons"
        :editable="positionsEditable"
      />

      <UiCard
        title="Materialliste"
        description="Positionen mit dem Inhalt der Boxen; bis zur Ausgabe der aktuelle Stand der Boxen."
        flush
      >
        <table class="min-w-full divide-y divide-line text-sm">
          <tbody class="divide-y divide-line">
            <tr v-for="(row, index) in contents" :key="index">
              <td
                class="whitespace-nowrap py-2.5 pr-2 align-top font-mono text-xs leading-5"
                :style="{ paddingLeft: `${1 + row.depth * 1.25}rem` }"
              >
                {{ row.number }}
              </td>
              <td
                :class="[
                  'py-2.5 align-top',
                  row.depth === 0 ? 'font-medium' : '',
                ]"
              >
                {{ row.name }}
                <!-- defects red, hints yellow (UiNote); missing components show at the list below -->
                <UiNote
                  v-if="row.issue_defect"
                  tone="danger"
                  size="xs"
                  class="mt-0.5 font-normal"
                  >Mangel bei der Ausgabe: {{ row.issue_defect }}</UiNote
                >
                <UiNote
                  v-if="row.returned"
                  tone="danger"
                  size="xs"
                  class="mt-0.5 font-normal"
                  >Mangel bei der Rückgabe: {{ row.returned }}</UiNote
                >
                <UiNote
                  v-if="row.hint"
                  tone="warning"
                  size="xs"
                  class="mt-0.5 font-normal"
                  >{{ row.hint }}</UiNote
                >
                <!-- components ("Bestandteile"), a set per set; what is missing at the item -->
                <div
                  v-if="row.components?.length"
                  class="mb-0.5 mt-2 border-l-2 border-line pl-3 font-normal"
                >
                  <p class="text-xs text-ink-muted">
                    {{ row.set ? "Bestandteile je Set" : "Bestandteile" }}
                  </p>
                  <ul class="mt-0.5 space-y-0.5">
                    <li
                      v-for="(component, part) in row.components"
                      :key="part"
                      class="flex items-baseline gap-2"
                    >
                      <span
                        class="min-w-[2.5ch] shrink-0 text-right text-xs tabular-nums text-ink-muted"
                        >{{ component.quantity }}×</span
                      >
                      <span>{{ component.name }}</span>
                      <UiBadge
                        v-if="(component.missing ?? 0) > 0"
                        variant="danger"
                        >fehlt {{ component.missing }}</UiBadge
                      >
                    </li>
                  </ul>
                </div>
              </td>
              <td class="whitespace-nowrap py-2.5 align-top">
                {{ row.bulk ? `${row.quantity} ${row.unit}` : "" }}
              </td>
              <td
                class="whitespace-nowrap py-2.5 pr-4 align-top text-ink-muted"
              >
                {{ row.condition }}
              </td>
            </tr>
          </tbody>
        </table>
      </UiCard>

      <LoansLoanChat
        v-if="borrowerPage"
        :loan-id="loan.id"
        :initial="borrowerPage.messages"
        :initial-unread="borrowerPage.unread"
      />
      <LoansMessageLog
        v-if="borrowerPage"
        :loan-id="loan.id"
        :log="borrowerPage.log"
        :reminders="borrowerPage.reminders"
        :has-email="borrowerPage.has_email"
      />
    </div>

    <div class="order-first space-y-6 lg:order-none">
      <UiCard title="Daten">
        <dl class="space-y-3 text-sm">
          <div>
            <dt class="text-ink-muted">Zeitraum</dt>
            <dd>
              {{ formatDateTime(loan.pickup_at) }} bis
              {{ formatDateTime(loan.return_at) }}
            </dd>
          </div>
          <div>
            <dt class="text-ink-muted">
              {{
                loan.kind === "internal"
                  ? "Verantwortliches Mitglied"
                  : "Ausleihende Person"
              }}
            </dt>
            <dd>
              <UiLink
                v-if="loan.responsible?.id && can('loans.manage')"
                :href="`/loans/contacts/${loan.responsible.id}`"
                >{{ loan.responsible.name }}</UiLink
              >
              <template v-else>{{ loan.responsible?.name ?? "–" }}</template>
              <template v-if="loan.responsible?.email">
                <UiContactLink kind="email" :value="loan.responsible.email" />
                <UiContactLink kind="phone" :value="loan.responsible.phone" />
                {{ loan.responsible.address }}
              </template>
            </dd>
          </div>
          <!-- a deleted contact has no id any more, then the kept names are compared -->
          <div
            v-if="
              loan.borrower &&
              (loan.borrower.id ?? loan.borrower.name) !==
                (loan.responsible?.id ?? loan.responsible?.name)
            "
          >
            <dt class="text-ink-muted">Ausgeliehen für</dt>
            <dd>
              {{ loan.borrower.name
              }}<template v-if="loan.borrower.affiliation">
                ({{ loan.borrower.affiliation }})</template
              >
            </dd>
          </div>
          <div v-for="origin in origins ?? []" :key="origin.href">
            <dt class="text-ink-muted">{{ origin.label }}</dt>
            <dd>
              <UiLink :href="origin.href">{{ origin.text }}</UiLink>
            </dd>
          </div>
          <div v-if="loan.event">
            <dt class="text-ink-muted">Veranstaltung</dt>
            <dd>
              <UiLink :href="`/events/${loan.event.id}/material`">{{
                loan.event.name
              }}</UiLink>
            </dd>
          </div>
          <div v-if="loan.issuer">
            <dt class="text-ink-muted">Ausgegeben von</dt>
            <dd>{{ loan.issuer }} am <UiDateTime :value="loan.issued_at" /></dd>
          </div>
          <div v-if="loan.notes">
            <dt class="text-ink-muted">Notiz</dt>
            <dd class="whitespace-pre-line">{{ loan.notes }}</dd>
          </div>
          <div>
            <dt class="text-ink-muted">Angelegt von</dt>
            <dd>{{ loan.creator ?? "–" }}</dd>
          </div>
        </dl>
      </UiCard>

      <UiCard v-if="loan.pack_pin" title="Pack-PIN">
        <p class="font-mono text-2xl font-semibold tracking-widest">
          {{ loan.pack_pin }}
        </p>
        <p class="mt-1 text-sm text-ink-muted">
          Damit bestätigt jemand ohne Konto auf der Seite einer Box dieser
          Buchung, dass er sie kontrolliert hat.
        </p>
        <div class="mt-3 flex flex-wrap gap-2">
          <UiButton
            variant="secondary"
            size="sm"
            icon="dice"
            @click="newPin(null)"
            >Neu würfeln</UiButton
          >
          <UiButton
            variant="secondary"
            size="sm"
            icon="pen"
            @click="pinOpen = true"
            >Selbst festlegen</UiButton
          >
        </div>
      </UiCard>

      <LoansPageCard
        v-if="borrowerPage"
        :loan-id="loan.id"
        :page="borrowerPage"
      />

      <UiCard v-if="documents.length" title="Dokumente" flush>
        <ul class="divide-y divide-line">
          <li
            v-for="document in documents"
            :key="document.id"
            class="space-y-1 px-4 py-3 sm:px-6"
          >
            <div class="flex items-center justify-between gap-2">
              <a
                :href="document.url"
                data-file-viewer
                class="font-medium text-accent hover:underline"
              >
                <FontAwesomeIcon :icon="['fas', 'file-pdf']" class="mr-1" />{{
                  document.label
                }}
              </a>
              <span class="text-xs text-ink-muted"
                ><UiDateTime :value="document.created_at"
              /></span>
            </div>
            <UiNote v-if="document.unchecked" tone="warning"
              >ungeprüft, Mängel vorbehalten</UiNote
            >
            <p
              v-for="signature in document.signatures"
              :key="signature.role"
              class="text-sm text-ink-muted"
            >
              {{ signature.role }}: {{ signature.name
              }}<template v-if="signature.on_paper"> (auf Papier)</template>
            </p>
            <UiNote v-if="document.unchanged === true" tone="success"
              >unverändert seit der Unterschrift</UiNote
            >
            <UiNote
              v-else-if="document.unchanged === false"
              tone="danger"
              icon="circle-xmark"
              >Der gespeicherte Stand passt nicht mehr zur Prüfsumme.</UiNote
            >
            <p
              v-if="document.hash"
              class="break-all font-mono text-[0.65rem] text-ink-muted"
            >
              SHA-256 {{ document.hash }}
            </p>
          </li>
        </ul>
      </UiCard>
    </div>
  </div>

  <UiModal v-if="confirmOpen" title="Bestätigen" @close="confirmOpen = false">
    <form class="space-y-5" @submit.prevent="confirm">
      <p class="text-sm">
        Die Gegenstände werden reserviert, die Buchung bekommt eine Pack-PIN und
        eine Verleihseite.
      </p>
      <UiCheckbox
        v-model="confirmNotify"
        label="Bestätigung per E-Mail senden"
        description="Mit Link zur Verleihseite, Zeitraum, Pack-PIN und der Buchungsbestätigung als PDF."
      />
      <UiButton type="submit" icon="check" class="w-full">Bestätigen</UiButton>
    </form>
  </UiModal>

  <UiModal
    v-if="declineOpen"
    title="Verlängerung ablehnen"
    @close="declineOpen = false"
  >
    <form class="space-y-5" @submit.prevent="decide('decline')">
      <UiTextarea
        v-model="decisionForm.answer"
        label="Antwort an die ausleihende Person"
        required
        :error="decisionForm.errors.answer"
      />
      <UiButton
        type="submit"
        variant="danger"
        class="w-full"
        :disabled="decisionForm.processing"
        >Ablehnen</UiButton
      >
    </form>
  </UiModal>

  <UiModal v-if="cancelOpen" title="Stornieren" @close="cancelOpen = false">
    <form class="space-y-5" @submit.prevent="cancel">
      <UiTextarea
        v-model="cancelForm.reason"
        label="Grund"
        required
        :error="cancelForm.errors.reason"
      />
      <UiButton
        type="submit"
        variant="danger"
        class="w-full"
        :disabled="cancelForm.processing"
        >Stornieren</UiButton
      >
    </form>
  </UiModal>

  <UiModal v-if="extendOpen" title="Verlängern" @close="extendOpen = false">
    <form class="space-y-5" @submit.prevent="extend">
      <UiInput
        v-model="extendForm.return_at"
        label="Neuer Rückgabetermin"
        type="datetime-local"
        required
        :error="extendForm.errors.return_at"
      />
      <UiButton type="submit" class="w-full" :disabled="extendForm.processing"
        >Verlängern</UiButton
      >
    </form>
  </UiModal>

  <UiModal v-if="pinOpen" title="Pack-PIN festlegen" @close="pinOpen = false">
    <form class="space-y-5" @submit.prevent="newPin(pinForm.pin)">
      <UiInput
        v-model="pinForm.pin"
        label="Sechs Ziffern"
        inputmode="numeric"
        required
        :error="pinForm.errors.pin"
      />
      <UiButton type="submit" class="w-full" :disabled="pinForm.processing"
        >Speichern</UiButton
      >
    </form>
  </UiModal>

  <UiModal
    v-if="defectsOpen"
    title="Mängel abschließen"
    @close="defectsOpen = false"
  >
    <form class="space-y-5" @submit.prevent="closeDefects">
      <UiAlert v-if="missing.length" type="warning">
        Noch vermisst und wird als verloren ausgemustert:
        {{
          missing
            .map(
              (row) =>
                `${row.number} ${row.name}${row.quantity ? ` (${row.quantity} ${row.unit})` : ""}`,
            )
            .join(", ")
        }}.
      </UiAlert>
      <UiTextarea
        v-model="defectsForm.note"
        label="Notiz"
        placeholder="z. B. Ersatz bezahlt, Kabel nachgekauft"
        required
        :error="defectsForm.errors.note"
      />
      <UiButton type="submit" class="w-full" :disabled="defectsForm.processing"
        >Abschließen</UiButton
      >
    </form>
  </UiModal>

  <UiConfirmModal
    v-if="deleteOpen"
    title="Entwurf löschen"
    :message="`${loan.number} wird gelöscht.`"
    @close="deleteOpen = false"
    @confirm="destroy"
  />
</template>

<script setup lang="ts">
import { computed, ref } from "vue";
import { router, useForm, usePage } from "@inertiajs/vue3";
import { formatDateTime, type Contact, type LoanSummary } from "../../http";
import LoansStatusBadge from "../../components/StatusBadge.vue";
import LoansPositionsCard, {
  type Position,
} from "../../components/PositionsCard.vue";
import LoansLoanChat from "../../components/LoanChat.vue";
import LoansMessageLog, { type LogRow } from "../../components/MessageLog.vue";
import LoansPageCard, {
  type BorrowerPage,
} from "../../components/PageCard.vue";
import type { ChatMessage } from "../../components/ChatThread.vue";

/**
 * Page of a loan: positions with availability, material list, data, pack pin and documents, with
 * the steps the status allows.
 */
const props = defineProps<{
  takeOffReasons: Option[];
  positionsEditable: boolean;
  // where the loan came from, e.g. a request of the public page (LoanOrigins)
  origins?: { label: string; text: string; href: string }[];
  loan: LoanSummary & {
    purpose: string | null;
    notes: string | null;
    kind_label: string;
    cancelled_reason: string | null;
    defects_note: string | null;
    // a deleted contact is only its name
    borrower: Contact | { id: null; name: string; affiliation?: null } | null;
    responsible: Contact | { id: null; name: string | null } | null;
    issuer: string | null;
    creator: string | null;
    event: { id: number; name: string } | null;
    issued_at: string | null;
    cancelled_at: string | null;
    defects_closed_at: string | null;
    archived_at: string | null;
    archiver: string | null;
    archivable: boolean;
    pack_pin: string | null;
  };
  positions: Position[];
  contents: {
    number: string;
    name: string;
    quantity: number;
    unit: string | null;
    bulk: boolean;
    condition: string;
    depth: number;
    // defects at the issue and the return, hints of pack pin checks
    issue_defect?: string | null;
    returned?: string | null;
    hint?: string | null;
    components?: { name: string; quantity: number; missing: number | null }[];
    set?: boolean;
  }[];
  problems: string[];
  documents: {
    id: number;
    label: string;
    created_at: string;
    unchanged: boolean | null;
    hash: string | null;
    unchecked: boolean;
    signatures: { role: string; name: string; on_paper: boolean }[];
    url: string;
  }[];
  pendingStow: number;
  hasRest: boolean;
  restExpired: boolean;
  missing: {
    id: number;
    number: string;
    name: string;
    quantity: number | null;
    unit: string | null;
  }[];
  // borrower page, chat and messages; only with loans.manage
  borrowerPage:
    | (BorrowerPage & {
        messages: ChatMessage[];
        unread: number;
        extension: {
          id: number;
          requested_return_at: string;
          note: string | null;
        } | null;
        log: LogRow[];
        reminders: Option[];
        has_email: boolean;
      })
    | null;
}>();

const page = usePage<SharedProps>();
const { can } = usePermissions();
const isOpen = computed(() =>
  ["draft", "confirmed"].includes(props.loan.status),
);
const errorMessages = computed(() =>
  ["loan", "item", "quantity", "pin", "row", "return_at"]
    .map((key) => page.props.errors?.[key])
    .filter(Boolean),
);

const options = { preserveScroll: true };
const found = (rowId: number) =>
  router.post(`/loans/${props.loan.id}/missing/${rowId}/found`, {}, options);
const confirmOpen = ref(false);
const confirmNotify = ref(true);
const confirm = () =>
  router.post(
    `/loans/${props.loan.id}/confirm`,
    { notify: confirmNotify.value },
    { ...options, onFinish: () => (confirmOpen.value = false) },
  );

const declineOpen = ref(false);
const decisionForm = useForm({ answer: "" });
const decide = (decision: "accept" | "decline") =>
  decisionForm.post(
    `/loans/${props.loan.id}/extension-requests/${props.borrowerPage?.extension?.id}/${decision}`,
    { ...options, onSuccess: () => (declineOpen.value = false) },
  );
const archive = () =>
  router.post(`/loans/${props.loan.id}/archive`, {}, { preserveScroll: true });
const restore = () =>
  router.delete(`/loans/${props.loan.id}/archive`, { preserveScroll: true });

const cancelOpen = ref(false);
const cancelForm = useForm({ reason: "" });
const cancel = () =>
  cancelForm.post(`/loans/${props.loan.id}/cancel`, {
    ...options,
    onSuccess: () => (cancelOpen.value = false),
  });

const extendOpen = ref(false);
const extendForm = useForm({ return_at: props.loan.return_at.slice(0, 16) });
const extend = () =>
  extendForm.post(`/loans/${props.loan.id}/extend`, {
    ...options,
    onSuccess: () => (extendOpen.value = false),
  });

const pinOpen = ref(false);
const pinForm = useForm({ pin: "" });
const newPin = (pin: string | null) =>
  pinForm
    .transform(() => ({ pin }))
    .post(`/loans/${props.loan.id}/pin`, {
      ...options,
      onSuccess: () => (pinOpen.value = false),
    });

const defectsOpen = ref(false);
const defectsForm = useForm({ note: "" });
const closeDefects = () =>
  defectsForm.post(`/loans/${props.loan.id}/close-defects`, {
    ...options,
    onSuccess: () => (defectsOpen.value = false),
  });

const deleteOpen = ref(false);
const destroy = () => router.delete(`/loans/${props.loan.id}`);
</script>
