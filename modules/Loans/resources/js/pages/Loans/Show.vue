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
                v-if="isOpen && can('loans.manage')"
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
                Frei sind nur {{ position.check.free }}
                {{ position.item.unit }}.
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
              <FontAwesomeIcon
                :icon="['fas', 'clipboard-check']"
                class="mr-1"
              />
              Kontrolliert von {{ check.name }} am
              <UiDateTime :value="check.checked_at" /> ({{ check.ticked }} von
              {{ check.total }} abgehakt)
            </p>
          </li>
        </ul>
        <UiEmptyState
          v-else
          icon="boxes-stacked"
          title="Noch keine Positionen"
        />
        <div
          v-if="isOpen && can('loans.manage')"
          class="border-t border-line p-4 sm:px-6"
        >
          <LoansItemPicker :loan-id="loan.id" />
        </div>
      </UiCard>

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
                  : "Verantwortliche Person"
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
            <dt class="text-ink-muted">Entleiher</dt>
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
              <UiLink :href="`/loans/events/${loan.event.id}`">{{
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
        label="Antwort an den Entleiher"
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
import { router, useForm, usePage } from "@inertiajs/vue3";
import { formatDateTime, type Contact, type LoanSummary } from "../../http";
import LoansStatusBadge from "../../components/StatusBadge.vue";
import LoansItemPicker from "../../components/ItemPicker.vue";
import LoansLoanChat from "../../components/LoanChat.vue";
import LoansMessageLog, { type LogRow } from "../../components/MessageLog.vue";
import LoansPageCard, {
  type BorrowerPage,
} from "../../components/PageCard.vue";
import type { ChatMessage } from "../../components/ChatThread.vue";

type LoanRef = {
  id: number;
  number: string;
  title: string;
  pickup_at: string;
  return_at: string;
  overdue?: boolean;
  created_by?: string | null;
};

/**
 * Page of a loan: positions with availability, material list, data, pack pin and documents, with
 * the steps the status allows.
 */
const props = defineProps<{
  takeOffReasons: Option[];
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
  positions: {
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
  }[];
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
const remove = (id: number) =>
  router.delete(`/loans/${props.loan.id}/positions/${id}`, options);
// "Verbraucht" / "Ausmustern" of pieces of a bulk position (not issued yet)
type Position = (typeof props.positions)[number];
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
    { ...options, onSuccess: () => (takingOff.value = null) },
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
