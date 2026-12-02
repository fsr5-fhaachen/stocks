<template>
  <UiPageHeader
    :title="`${loan.supplement ? 'Nachausgabe' : 'Ausgabe'} ${loan.number}`"
    :description="loan.title"
  >
    <UiButton
      variant="ghost"
      icon="arrow-left"
      :href="kiosk ? url('/loans') : `/loans/${loan.id}`"
      >{{ kiosk ? "Zur Liste" : "Zur Buchung" }}</UiButton
    >
  </UiPageHeader>

  <UiSteps
    :steps="steps.map((entry) => entry.label)"
    :current="step"
    :reachable="reachable"
    @select="step = $event"
  />

  <div class="mb-4 space-y-4">
    <!-- after the return time nothing is held: drop the rest, or a new time first -->
    <UiAlert v-if="loan.expired" type="warning">
      <template v-if="loan.supplement"
        >Der Rückgabetermin ist vorbei, der Rest wurde nicht abgeholt. Streiche
        ihn unten oder verlängere die Buchung, um ihn noch auszugeben.</template
      >
      <template v-else
        >Der Rückgabetermin ist vorbei, die Buchung wurde nicht abgeholt. Gib
        ihr erst einen neuen Zeitraum oder storniere sie.</template
      >
    </UiAlert>
    <UiAlert v-if="errorMessages.length" type="error">{{
      errorMessages.join(" ")
    }}</UiAlert>
    <!-- a scanned item that is not in the loan -->
    <UiAlert v-if="foreign" :type="foreign.free ? 'warning' : 'error'">
      {{ foreign.message }}
      <button
        v-if="foreign.free && can('loans.manage')"
        type="button"
        class="ml-1 font-bold underline"
        @click="addForeign"
      >
        Zur Buchung hinzufügen
      </button>
    </UiAlert>
  </div>

  <!-- step: tick off the material -->
  <div v-if="current === 'material'" class="space-y-6">
    <UiCard
      title="Material abhaken"
      :description="`${checkedCount} von ${positionCount} Positionen abgehakt. Scanne jedes Teil oder hake es von Hand ab; der Inhalt einer Box kann einzeln abgehakt werden, muss aber nicht. Was nicht abgehakt ist, bleibt als Rest (Teilausgabe); ein Teil aus einer abgehakten Box ohne Haken bleibt hier und kommt aus der Box. Fällt dir ein Mangel auf, vermerke ihn an der Zeile.`"
    >
      <LoansScanInput @scan="scan" />
    </UiCard>

    <UiAlert v-if="loan.early" type="info">
      Abholung vor dem Termin ({{ formatDateTime(loan.pickup_at) }}). Die
      Leihzeit beginnt jetzt; was bis dahin noch anderweitig gebucht ist, steht
      rot an der Zeile und kann nur später mitgehen.
    </UiAlert>

    <UiCard flush>
      <ul class="divide-y divide-line">
        <li
          v-for="row in rows"
          :key="row.id"
          :class="[
            'py-3 pr-4',
            row.checked_at
              ? 'bg-green-50 dark:bg-green-950/40'
              : row.depth === 0
                ? ''
                : 'text-ink-muted',
          ]"
          :style="{ paddingLeft: `${1 + row.depth}rem` }"
        >
          <div class="flex items-start gap-3">
            <!-- the tick follows the server: a refused one does not stay ticked -->
            <input
              type="checkbox"
              class="mt-0.5 h-6 w-6 shrink-0 rounded border-line text-accent focus:ring-accent"
              :checked="!!row.checked_at"
              :aria-label="`${row.name} abhaken`"
              @click.prevent="toggle(row)"
            />
            <div class="min-w-0 flex-1 space-y-1">
              <p :class="['break-words', row.depth === 0 ? 'font-medium' : '']">
                <FontAwesomeIcon
                  v-if="row.is_container"
                  :icon="['fas', 'box']"
                  class="mr-1"
                />{{ row.name }}
              </p>
              <p class="text-xs">
                <span class="whitespace-nowrap font-mono">{{
                  row.number
                }}</span>
                <template v-if="row.checked_at">
                  ·
                  {{ row.checked_by_scan ? "gescannt" : "von Hand" }}</template
                >
                <UiBadge v-if="staysHere(row)" variant="warning" class="ml-1"
                  >bleibt hier</UiBadge
                >
              </p>
              <UiNote
                v-for="note in [...row.box_checks, ...row.hints]"
                :key="note"
                tone="warning"
                size="xs"
                >{{ note }}</UiNote
              >
              <UiNote v-if="row.early" tone="danger" icon="clock">{{
                row.early
              }}</UiNote>
              <UiNote v-if="row.issue_defect" tone="danger"
                >Mangel bei der Ausgabe: {{ row.issue_defect }}</UiNote
              >
              <LoansComponentChecks
                v-if="row.components"
                :components="row.components"
                phase="issue"
                @save="saveComponents(row, $event)"
              />
              <UiNote v-if="staying(row)" tone="warning" size="xs"
                >{{ staying(row) }} {{ row.unit }} bleiben hier und kommen aus
                der Box an ihren Platz.</UiNote
              >
              <p
                v-if="row.is_container && !row.hints.length"
                class="text-xs text-ink-muted"
              >
                Abhaken hakt den Inhalt mit ab. Ein Teil nicht mitgeben: seinen
                Haken wegnehmen, es bleibt am Platz der Box.
              </p>
              <div class="flex flex-wrap items-center gap-x-3 gap-y-2 pt-1">
                <!-- bulk items: how many leave; a position may take more than booked (checked on the
                     server), the contents of a box at most what is in it -->
                <!-- in a box only once ticked: there it is stored at once, and ticking the box
                     ticks it with all pieces -->
                <div
                  v-if="row.kind === 'bulk' && (row.depth === 0 || leaves(row))"
                  class="flex flex-wrap items-center gap-x-2 gap-y-1"
                >
                  <UiStepper
                    v-model="quantities[row.id]"
                    label="Anzahl ausgeben"
                    inline
                    required
                    :min="1"
                    :max="row.depth === 0 ? row.stock : row.quantity"
                    :unit="row.unit"
                    :size="kiosk ? 'lg' : 'md'"
                    @commit="row.checked_at && toggleCount(row)"
                  />
                  <span class="text-sm text-ink-muted">
                    von {{ row.quantity }}
                    {{ row.depth === 0 ? "gebucht" : "in der Box" }}
                  </span>
                </div>
                <!-- bulk items at several places: where the pieces are taken from -->
                <div
                  v-if="
                    row.kind === 'bulk' &&
                    row.depth === 0 &&
                    row.sources.length > 1
                  "
                  class="flex min-w-0 items-center gap-2 text-sm"
                >
                  <span aria-hidden="true">von</span>
                  <UiSelect
                    v-model="sources[row.id]"
                    aria-label="Von"
                    :options="sourceOptions(row)"
                    :placeholder="null"
                    class="min-w-0"
                    @update:model-value="row.checked_at && toggleCount(row)"
                  />
                </div>
                <UiButton
                  variant="secondary"
                  size="sm"
                  icon="triangle-exclamation"
                  @click="openDefect(row)"
                >
                  Mangel
                </UiButton>
              </div>
            </div>
          </div>
        </li>
      </ul>
      <UiNote
        v-if="leftBehind.length"
        tone="warning"
        class="border-t border-line px-4 py-3 sm:px-6"
      >
        Bleibt hier und kommt aus der Box:
        {{ leftBehind.join(", ") }}. Es steht danach am Platz der Box und nicht
        auf der Materialliste.
      </UiNote>
      <UiNote
        v-if="incomplete.length"
        tone="danger"
        class="border-t border-line px-4 py-3 sm:px-6"
      >
        Unvollständig ausgegeben:
        {{ incomplete.map((row) => row.number).join(", ") }}. Was an
        Bestandteilen fehlt oder nicht abgehakt ist, steht als fehlend auf der
        Materialliste.
      </UiNote>
      <p
        v-if="missing.length"
        class="border-t border-line px-4 py-3 text-sm text-ink-muted sm:px-6"
      >
        Nicht abgehakt: {{ missing.map((row) => row.number).join(", ") }}. Das
        bleibt als Rest; im nächsten Schritt wählst du, ob es später mitgeht
        oder gestrichen wird.
      </p>
    </UiCard>

    <!-- something more by search (scanning a foreign item offers it too); not on the kiosk, it
         has no search of items -->
    <UiCard
      v-if="!kiosk && can('loans.manage')"
      title="Hinzufügen"
      :description="
        loan.supplement
          ? 'Kommt als Rest dazu und geht mit dieser Nachausgabe raus, wenn du es abhakst.'
          : 'Kommt in die Buchung und steht dann oben zum Abhaken.'
      "
    >
      <LoansItemPicker :loan-id="loan.id" />
    </UiCard>
  </div>

  <!-- step: what does not leave now (partial issue, no defect) -->
  <UiCard
    v-else-if="current === 'rest'"
    title="Rest"
    description="Diese Positionen gehen jetzt nicht mit. Eine Teilausgabe ist kein Mangel. Was später mitgeht, bleibt gebucht und wird mit einer eigenen Materialliste nachausgegeben."
  >
    <ul class="divide-y divide-line">
      <li
        v-for="row in missing"
        :key="row.id"
        class="flex flex-wrap items-center justify-between gap-3 py-3"
      >
        <span class="min-w-0">
          <span class="font-medium">{{ row.name }}</span>
          <span class="block text-sm text-ink-muted">
            <span class="font-mono">{{ row.number }}</span>
            <template v-if="row.kind === 'bulk'">
              · {{ row.quantity }} {{ row.unit }}</template
            >
            <template v-if="row.issue_defect">
              · Mangel: {{ row.issue_defect }}</template
            >
          </span>
        </span>
        <span class="flex flex-wrap items-center gap-2">
          <UiBadge variant="accent">Später ausgeben</UiBadge>
          <UiButton
            variant="ghost"
            size="sm"
            icon="xmark"
            @click="dropping = row"
          >
            Streichen
          </UiButton>
        </span>
      </li>
    </ul>
  </UiCard>

  <!-- step: who picks it up -->
  <UiCard
    v-else-if="current === 'person'"
    title="Verantwortliche Person: Wer holt ab?"
    :description="personDescription"
  >
    <p v-if="!changingResponsible" class="text-sm">
      <strong>{{ loan.responsible?.name }}</strong
      ><br />
      {{ loan.responsible?.email }} · {{ loan.responsible?.phone }}<br />
      {{ loan.responsible?.address }}
    </p>
    <UiNote v-if="loan.responsible?.missing?.length" tone="danger"
      >Für den Leihvertrag fehlen noch:
      {{ loan.responsible.missing.join(", ") }}</UiNote
    >
    <LoansContactPicker
      v-if="changingResponsible"
      v-model="newResponsible"
      label="Wer holt ab und unterschreibt?"
      :councils="councils"
    />
    <UiButton
      v-if="!changingResponsible"
      variant="secondary"
      size="sm"
      class="mt-3"
      @click="changingResponsible = true"
    >
      Jemand anderes holt ab
    </UiButton>
    <UiButton
      v-else-if="newResponsible"
      size="sm"
      class="mt-3"
      @click="saveResponsible"
      >Übernehmen</UiButton
    >
  </UiCard>

  <!-- step: documents to read before signing -->
  <UiCard
    v-else-if="current === 'documents'"
    title="Dokumente"
    :description="
      loan.supplement
        ? 'Materialliste des Nachtrags ansehen; der Leihvertrag der ersten Ausgabe gilt weiter.'
        : 'Leihvertrag und Materialliste ansehen; die verantwortliche Person bestätigt sie mit der Unterschrift.'
    "
  >
    <div class="flex flex-wrap gap-2">
      <UiButton
        v-if="!loan.internal && !loan.supplement"
        variant="secondary"
        size="sm"
        icon="file-pdf"
        :href="url(`/loans/${loan.id}/preview/contract.pdf`)"
        external
        >Leihvertrag</UiButton
      >
      <UiButton
        variant="secondary"
        size="sm"
        icon="file-pdf"
        :href="url(`/loans/${loan.id}/preview/list.pdf`)"
        external
        >Materialliste</UiButton
      >
    </div>
    <details v-if="contract && !loan.supplement" class="mt-3 text-sm">
      <summary class="cursor-pointer font-medium">Vertrag hier lesen</summary>
      <!-- html from the server: escaped text with headings and lists (ContractTemplate::render) -->
      <div
        class="contract mt-2 max-h-96 space-y-2 overflow-y-auto rounded bg-surface-muted p-3"
        v-html="contract"
      />
    </details>
  </UiCard>

  <!-- step: signatures, only once everything is ticked off -->
  <UiCard v-else :title="loan.internal ? 'Abschluss' : 'Unterschriften'">
    <form class="space-y-6" @submit.prevent="complete">
      <template v-if="!loan.internal">
        <UiCheckbox
          v-model="form.on_paper"
          label="Auf Papier unterschrieben"
          description="Beide PDFs drucken, mit Stift unterschreiben; ein Foto oder Scan lässt sich anhängen."
        />
        <div v-if="!form.on_paper" class="grid gap-6 lg:grid-cols-2">
          <LoansSignaturePad
            v-model="form.signatures.responsible"
            label="Verantwortliche Person"
            :name="loan.responsible?.name ?? ''"
            hint="Die Person, die abholt und haftet."
            :error="form.errors['signatures.responsible']"
          />
          <LoansSignaturePad
            v-model="form.signatures.issuer"
            label="Für den Verleiher"
            :name="issuer"
            hint="Du, weil du ausgibst."
            :error="form.errors['signatures.issuer']"
          />
        </div>
        <label v-else class="block text-sm">
          <span class="font-medium">Foto oder Scan des Blatts (optional)</span>
          <input
            type="file"
            accept="image/jpeg,image/png,image/webp,application/pdf"
            class="mt-1 block w-full text-sm"
            @change="
              form.scan = ($event.target as HTMLInputElement).files?.[0] ?? null
            "
          />
          <span v-if="form.errors.scan" class="mt-1 block text-red-600">{{
            form.errors.scan
          }}</span>
        </label>
      </template>
      <p v-else class="text-sm text-ink-muted">
        Eigenbedarf: ohne Vertrag und Unterschrift, nur mit der Materialliste.
      </p>
      <UiButton
        type="submit"
        size="lg"
        icon="right-from-bracket"
        class="w-full"
        :disabled="form.processing || checkedCount === 0"
      >
        {{
          missing.length
            ? `${checkedCount} von ${positionCount} ausgeben (Teilausgabe)`
            : "Ausgeben"
        }}
      </UiButton>
    </form>
  </UiCard>

  <!-- back and on, always at the same place -->
  <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
    <UiButton
      v-if="step > 0"
      variant="secondary"
      size="lg"
      icon="chevron-left"
      @click="step--"
    >
      Zurück
    </UiButton>
    <span v-else />
    <div
      v-if="step < steps.length - 1"
      class="flex flex-wrap items-center justify-end gap-3"
    >
      <span v-if="step === 0 && missing.length" class="text-sm text-ink-muted">
        {{ missing.length }} bleiben als Rest
      </span>
      <UiButton
        size="lg"
        icon="arrow-right"
        :disabled="step + 1 > reachable"
        @click="step++"
      >
        Weiter: {{ steps[step + 1].label }}
      </UiButton>
    </div>
  </div>

  <!-- defect found now: documented, "beschädigt" changes the condition -->
  <UiModal
    v-if="defectRow"
    :title="`Mangel: ${defectRow.name}`"
    @close="defectRow = null"
  >
    <form class="space-y-5" @submit.prevent="saveDefect">
      <UiSelect
        v-model="defectForm.state"
        label="Was ist los?"
        :options="states"
        :placeholder="null"
      />
      <UiSelect
        v-if="defectForm.state === 'damaged'"
        v-model="defectForm.condition_id"
        label="Neuer Zustand"
        :options="conditions"
        placeholder="bitte wählen"
      />
      <p v-if="defectForm.errors.condition_id" class="text-sm text-red-600">
        {{ defectForm.errors.condition_id }}
      </p>
      <UiTextarea
        v-model="defectForm.note"
        label="Notiz"
        required
        :error="defectForm.errors.note"
      />
      <UiPhotoPicker
        v-model="defectForm.photos"
        label="Fotos"
        :max="maxPhotos"
      />
      <UiCheckbox
        v-if="defectRow.depth === 0"
        v-model="defectForm.keep_back"
        label="Nicht ausgeben"
        description="Bleibt hier als Rest; später nachausgeben oder streichen."
      />
      <div class="flex flex-wrap gap-2">
        <UiButton type="submit" :disabled="defectForm.processing"
          >Vermerken</UiButton
        >
        <UiButton
          v-if="defectRow.issue_state"
          variant="ghost"
          icon="xmark"
          @click="resetDefect"
        >
          Mangel entfernen
        </UiButton>
      </div>
    </form>
  </UiModal>

  <UiConfirmModal
    v-if="dropping"
    title="Aus der Buchung streichen"
    :message="`${dropping.number} ${dropping.name} geht nicht mit und wird aus der Buchung gestrichen.`"
    @close="dropping = null"
    @confirm="drop"
  />
</template>

<script setup lang="ts">
import { computed, reactive, ref, watch } from "vue";
import { router, useForm, usePage } from "@inertiajs/vue3";
import { formatDateTime, type Contact, type LoanSummary } from "../../http";
import LoansScanInput from "../../components/ScanInput.vue";
import LoansSignaturePad from "../../components/SignaturePad.vue";
import LoansItemPicker from "../../components/ItemPicker.vue";
import LoansContactPicker from "../../components/ContactPicker.vue";
import LoansComponentChecks, {
  type RowComponents,
} from "../../components/ComponentChecks.vue";

const { kiosk, url } = useSurface();

type Row = {
  id: number;
  parent_id: number | null;
  depth: number;
  number: string;
  name: string;
  kind: "single" | "bulk";
  unit: string | null;
  is_container: boolean;
  quantity: number;
  // bulk row of the contents of a box: pieces chosen to leave, null all in the box
  issue_quantity: number | null;
  stock: number;
  // bulk position: places with pieces, and the chosen one
  sources: StockEntry[];
  source_key: string | null;
  checked_at: string | null;
  checked_by_scan: boolean;
  box_checks: string[];
  hints: string[];
  issue_state: string | null;
  issue_defect: string | null;
  // picked up early: why the row can not leave yet
  early: string | null;
  // components ("Bestandteile"), null without
  components: RowComponents | null;
};

/**
 * Issue of a confirmed loan in steps: tick off the material (defects noted at the row), rest,
 * responsible person, documents, signatures. What is not ticked off stays as rest (partial issue)
 * and leaves later the same way ("Nachausgabe") or is dropped. The ticks are stored on the
 * server at once, so the issue can go on on another device.
 */
const props = defineProps<{
  loan: LoanSummary & {
    internal: boolean;
    responsible: Contact | null;
    borrower: string | null;
    supplement: boolean;
    expired: boolean;
    early: boolean;
  };
  rows: Row[];
  states: Option[];
  conditions: Option[];
  maxPhotos: number;
  contract: string | null;
  issuer: string;
  councils: Option[];
  foreign: {
    id: number;
    number: string;
    name: string;
    kind: string;
    free: boolean;
    message: string;
  } | null;
}>();

const page = usePage<SharedProps>();
const { can } = usePermissions();
const errorMessages = computed(() =>
  [
    "loan",
    "code",
    "quantity",
    "from",
    "item",
    "responsible_contact_id",
    "state",
    "components",
  ]
    .map((key) => page.props.errors?.[key])
    .filter(Boolean),
);

const positions = computed(() => props.rows.filter((row) => row.depth === 0));
const positionCount = computed(() => positions.value.length);
const checkedCount = computed(
  () => positions.value.filter((row) => row.checked_at).length,
);
const missing = computed(() =>
  positions.value.filter((row) => !row.checked_at),
);
const parentOf = (row: Row) =>
  props.rows.find((other) => other.id === row.parent_id);
// a row leaves when it is ticked and every box above it leaves (IssueLoan::leaveBehind())
const leaves = (row: Row): boolean => {
  const parent = parentOf(row);
  return !!row.checked_at && (!parent || leaves(parent));
};
// a row of the contents without tick whose box leaves: the row stays here
const staysHere = (row: Row) => {
  const parent = parentOf(row);
  return row.depth > 0 && !row.checked_at && !!parent && leaves(parent);
};
// a ticked bulk row of the contents: pieces beyond the chosen quantity stay here
const staying = (row: Row) =>
  row.depth > 0 &&
  row.kind === "bulk" &&
  leaves(row) &&
  row.issue_quantity !== null &&
  row.issue_quantity < row.quantity
    ? row.quantity - row.issue_quantity
    : 0;
const leftBehind = computed(() =>
  props.rows
    .filter((row) => staysHere(row) || staying(row))
    .map((row) =>
      staysHere(row)
        ? `${row.number} ${row.name}`
        : `${staying(row)} ${row.unit ?? ""} ${row.name}`,
    ),
);
// rows that leave with components missing or not ticked (sets are not ticked at the issue)
const incomplete = computed(() =>
  props.rows.filter(
    (row) =>
      row.checked_at &&
      row.components &&
      !row.components.set &&
      row.components.list.some(
        (component) => component.missing === null || component.missing > 0,
      ),
  ),
);

// who the responsible person is and why the contract needs all of their contact data (#57)
const personDescription = computed(() => {
  const borrower =
    props.loan.borrower && props.loan.borrower !== props.loan.responsible?.name
      ? `, zusammen mit dem Entleiher (${props.loan.borrower})`
      : "";
  return `Die verantwortliche Person holt das Material ab, unterschreibt den Leihvertrag und haftet dafür${borrower}. Deshalb braucht der Vertrag Name, E-Mail, Telefon und Anschrift. Holt jemand anderes ab, trag diese Person über „Jemand anderes holt ab“ ein; sie wird dann die verantwortliche Person.`;
});

// the steps of the issue: the rest only when something stays here, the person only the first
// time (a supplement is signed by the same person); after the material once something is ticked
// after the return time a rest can only be dropped
const steps = computed(() =>
  props.loan.expired && props.loan.supplement
    ? [{ key: "rest", label: "Rest" }]
    : [
        { key: "material", label: "Material" },
        { key: "rest", label: "Rest" },
        { key: "person", label: "Person" },
        { key: "documents", label: "Dokumente" },
        {
          key: "sign",
          label: props.loan.internal ? "Abschluss" : "Unterschriften",
        },
      ].filter(
        (entry) =>
          !(entry.key === "rest" && missing.value.length === 0) &&
          !(
            entry.key === "person" &&
            (props.loan.internal || props.loan.supplement)
          ),
      ),
);
const reachable = computed(() =>
  checkedCount.value > 0 ? steps.value.length - 1 : 0,
);
// a page opened again with everything ticked off goes on behind the material
const step = ref(missing.value.length === 0 && reachable.value > 0 ? 1 : 0);
const current = computed(
  () => steps.value[Math.min(step.value, steps.value.length - 1)].key,
);
// unticking something on another device leads back to the material
watch(reachable, (value) => {
  if (step.value > value) {
    step.value = value;
  }
});

// the quantity to send: a bulk row of the contents of a box shows the chosen one
const quantityOf = (row: Row) => row.issue_quantity ?? row.quantity;
const quantities = reactive<Record<number, number | null>>(
  Object.fromEntries(props.rows.map((row) => [row.id, quantityOf(row)])),
);
// bulk positions: chosen place, else the first with pieces
const sourceOf = (row: Row) => row.source_key ?? row.sources?.[0]?.key ?? null;
const sourceOptions = (row: Row): Option[] =>
  row.sources.map((source) => ({
    value: source.key,
    label: `${source.place?.code ?? "Eingang"} (${source.quantity})`,
  }));
const sources = reactive<Record<number, string | number | null>>(
  Object.fromEntries(props.rows.map((row) => [row.id, sourceOf(row)])),
);
// after every answer the fields show what was stored: for ticked rows, and for rows whose stored
// values changed; an unticked row keeps what was chosen here, it is only sent at its tick
watch(
  () => props.rows,
  (rows, previous) => {
    const before = new Map((previous ?? []).map((row) => [row.id, row]));
    rows.forEach((row) => {
      const old = before.get(row.id);
      if (
        row.checked_at ||
        !old ||
        quantityOf(old) !== quantityOf(row) ||
        sourceOf(old) !== sourceOf(row)
      ) {
        quantities[row.id] = quantityOf(row);
        sources[row.id] = sourceOf(row);
      }
    });
  },
);
const fromOf = (row: Row | undefined) =>
  row?.kind === "bulk" && row.depth === 0 && row.sources.length
    ? sources[row.id]
    : null;
const options = { preserveScroll: true, preserveState: true };

const scan = (code: string) => {
  // the row the server ticks (IssueLoan::rowOf()): the first one of the item not ticked yet
  const matching = props.rows.filter(
    (entry) =>
      entry.number.replace(/-/g, "") === code.toUpperCase().replace(/-/g, ""),
  );
  const order = (entry: Row) =>
    [entry.checked_at ? 1 : 0, entry.depth > 0 ? 1 : 0, entry.id] as const;
  const row = [...matching].sort((a, b) => {
    const [x, y] = [order(a), order(b)];
    return x[0] - y[0] || x[1] - y[1] || x[2] - y[2];
  })[0];
  router.post(
    url(`/loans/${props.loan.id}/issue/check`),
    {
      code,
      quantity: row?.kind === "bulk" ? quantities[row.id] : null,
      from: fromOf(row),
    },
    options,
  );
};
const toggle = (row: Row) =>
  row.checked_at
    ? router.post(
        url(`/loans/${props.loan.id}/issue/rows/${row.id}/uncheck`),
        {},
        options,
      )
    : router.post(
        url(`/loans/${props.loan.id}/issue/check`),
        {
          row_id: row.id,
          quantity: row.kind === "bulk" ? quantities[row.id] : null,
          from: fromOf(row),
        },
        options,
      );
// a changed count on a ticked row is sent again, the row stays ticked
const toggleCount = (row: Row) =>
  router.post(
    url(`/loans/${props.loan.id}/issue/check`),
    { row_id: row.id, quantity: quantities[row.id], from: fromOf(row) },
    options,
  );
// components of a row: what is missing per component, null takes the tick back
const saveComponents = (row: Row, missing: Record<number, number | null>) =>
  router.post(
    url(`/loans/${props.loan.id}/issue/rows/${row.id}/components`),
    { missing },
    options,
  );
// rest: dropped from the loan for good
const dropping = ref<Row | null>(null);
const drop = () =>
  router.post(
    url(`/loans/${props.loan.id}/issue/rows/${dropping.value!.id}/drop`),
    {},
    { ...options, onFinish: () => (dropping.value = null) },
  );

// defect found at the issue
const defectRow = ref<Row | null>(null);
const defectForm = useForm({
  state: "damaged",
  note: "",
  condition_id: null as number | null,
  photos: [] as File[],
  keep_back: false,
});
const openDefect = (row: Row) => {
  defectForm.reset();
  defectForm.clearErrors();
  if (row.issue_state) {
    defectForm.state = row.issue_state;
  }
  defectRow.value = row;
};
const saveDefect = () =>
  defectForm.post(
    url(`/loans/${props.loan.id}/issue/rows/${defectRow.value!.id}/defect`),
    {
      ...options,
      forceFormData: true,
      onSuccess: () => (defectRow.value = null),
    },
  );
const resetDefect = () =>
  router.post(
    url(
      `/loans/${props.loan.id}/issue/rows/${defectRow.value!.id}/reset-defect`,
    ),
    {},
    { ...options, onSuccess: () => (defectRow.value = null) },
  );
const addForeign = () => {
  if (props.foreign) {
    router.post(
      url(`/loans/${props.loan.id}/positions`),
      { item_id: props.foreign.id },
      {
        preserveScroll: true,
        onSuccess: () => router.visit(url(`/loans/${props.loan.id}/issue`)),
      },
    );
  }
};

const changingResponsible = ref(false);
const newResponsible = ref<Contact | null>(null);
const saveResponsible = () =>
  router.post(
    url(`/loans/${props.loan.id}/issue/responsible`),
    { responsible_contact_id: newResponsible.value?.id },
    { ...options, onSuccess: () => (changingResponsible.value = false) },
  );

const form = useForm({
  on_paper: false,
  signatures: {
    responsible: null as string | null,
    issuer: null as string | null,
  },
  scan: null as File | null,
});
const complete = () =>
  form.post(url(`/loans/${props.loan.id}/issue/complete`), {
    forceFormData: form.scan !== null,
  });
</script>

<style scoped>
.contract :deep(.nowrap) {
  white-space: nowrap;
}
.contract :deep(h2) {
  font-weight: 700;
}
.contract :deep(h3) {
  font-weight: 600;
  margin-top: 0.5rem;
}
.contract :deep(ol) {
  list-style: decimal;
  padding-left: 1.25rem;
}
.contract :deep(ul) {
  list-style: disc;
  padding-left: 1.25rem;
}
</style>
