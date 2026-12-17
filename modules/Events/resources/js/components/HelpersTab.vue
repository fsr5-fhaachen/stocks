<template>
  <div v-if="!data" class="space-y-3" aria-busy="true">
    <div class="h-40 animate-pulse rounded-lg bg-surface-muted"></div>
    <div class="h-96 animate-pulse rounded-lg bg-surface-muted"></div>
  </div>

  <UiCard v-else-if="!data.plan">
    <UiEmptyState
      icon="users"
      title="Noch kein Schichtplan"
      description="Lege zuerst im Reiter „Schichtplan“ die Tage und Schichten an. Danach öffnest du hier den Anmeldelink."
    />
  </UiCard>

  <UiCard v-else-if="!data.can_manage">
    <UiEmptyState
      icon="users"
      :title="`${data.count} ${data.count === 1 ? 'Person' : 'Personen'} angemeldet`"
      description="Namen und Angaben der Helfenden sieht nur, wer den Schichtplan bearbeiten darf."
    />
  </UiCard>

  <div v-else class="grid items-start gap-6 lg:grid-cols-3">
    <div class="space-y-4">
      <UiShareLinkCard
        v-if="link"
        title="Anmeldelink"
        description="Ein Link für alle Helfenden, ohne Konto."
        :url="link.url"
        :qr="link.qr"
        :open="link.state === 'open'"
        :blocked="!link.enabled"
        :status="linkStatus"
        :qr-download-url="link.qr_url"
        :poster-url="link.poster_url"
        :busy="busy"
        reissue-message="Der alte Link und sein QR-Code gehen danach nicht mehr, auch nicht auf gedruckten Aushängen. Wer schon eingetragen ist, behält den persönlichen Link."
        @block="(blocked) => saveLink({ link_enabled: !blocked })"
        @reissue="send('POST', `${base}/link/reissue`)"
      >
        <form class="mt-4 space-y-3" @submit.prevent="saveLink({})">
          <UiInput
            v-model="linkForm.signup_closes_at"
            label="Anmeldeschluss"
            type="datetime-local"
            hint="Optional. Danach nimmt der Link nichts mehr an, und Zeiten und Wünsche lassen sich nicht mehr ändern."
            :error="errors.signup_closes_at"
          />
          <UiTextarea
            v-model="linkForm.intro"
            label="Begrüßung"
            :rows="3"
            :error="errors.intro"
          />
          <UiCheckbox
            v-model="linkForm.show_names"
            label="Mitschichtler zeigen"
            description="Helfende sehen bei ihren Schichten Vornamen und Initial der anderen."
          />
          <UiButton
            type="submit"
            variant="secondary"
            size="sm"
            icon="check"
            :disabled="busy"
            >Speichern</UiButton
          >
        </form>
      </UiShareLinkCard>
      <UiAlert
        v-if="!data.plan.mail_configured"
        type="warning"
        message="Kein Mailserver eingerichtet: Helfende bekommen ihren Link nicht per Mail, nur auf der Seite nach der Anmeldung."
      />
    </div>

    <UiCard :title="`Helfende (${data.helpers.length})`" class="lg:col-span-2">
      <div class="mb-4 flex flex-wrap items-end gap-2">
        <div class="min-w-[12rem] flex-1">
          <UiInput
            v-model="search"
            label="Suchen"
            hide-label
            placeholder="Name, E-Mail oder Fachbereich"
            type="search"
          />
        </div>
        <UiButton icon="plus" @click="openEditor(null)"
          >Person nachtragen</UiButton
        >
        <UiButton
          v-if="selected.length"
          variant="ghost"
          icon="trash"
          @click="
            removing = {
              ids: [...selected],
              label: `${selected.length} ausgewählte Personen`,
            }
          "
          >Ausgewählte löschen ({{ selected.length }})</UiButton
        >
      </div>

      <UiAlert v-if="notice" type="success" class="mb-3" :message="notice" />
      <UiAlert
        v-if="errors.message || errors.email"
        type="error"
        class="mb-3"
        :message="errors.message || errors.email"
      />

      <UiEmptyState
        v-if="!data.helpers.length"
        icon="users"
        title="Noch niemand angemeldet"
        description="Öffne den Anmeldelink und teile ihn, oder trag Personen selbst nach."
      />
      <UiEmptyState
        v-else-if="!filtered.length"
        title="Niemand gefunden"
        description="Ändere die Suche."
      />
      <ul v-else class="divide-y divide-line">
        <li
          v-for="helper in filtered"
          :key="helper.id"
          class="flex items-start gap-3 py-3"
        >
          <input
            v-model="selected"
            type="checkbox"
            :value="helper.id"
            :aria-label="`${helper.name} auswählen`"
            class="mt-1 h-4 w-4 rounded border-line bg-surface text-accent focus:ring-accent"
          />
          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
              <span class="font-medium">{{ helper.name }}</span>
              <FontAwesomeIcon
                v-if="helper.email"
                :icon="['fas', 'envelope']"
                class="text-ink-muted"
                :title="helper.email"
              />
              <span v-if="helper.email" class="sr-only">{{
                helper.email
              }}</span>
              <UiBadge :variant="stateBadge(helper.state).tone">{{
                stateBadge(helper.state).label
              }}</UiBadge>
            </div>
            <p class="mt-0.5 text-sm text-ink-muted">
              {{ helper.department || "ohne Fachbereich" }} ·
              {{ helper.times ?? "keine Zeiten" }}
              <template v-if="helper.wants || helper.avoids">
                ·
                <span v-if="helper.wants"
                  ><FontAwesomeIcon
                    :icon="['fas', 'thumbs-up']"
                    aria-hidden="true"
                  />
                  {{ helper.wants
                  }}<span class="sr-only"> Will ich haben</span></span
                >
                <span v-if="helper.avoids" class="ml-2"
                  ><FontAwesomeIcon
                    :icon="['fas', 'thumbs-down']"
                    aria-hidden="true"
                  />
                  {{ helper.avoids
                  }}<span class="sr-only"> Will gar nicht</span></span
                >
              </template>
              <template v-if="helper.max_shifts">
                · höchstens {{ helper.max_shifts }}</template
              >
              <template v-if="helper.added_by">
                · nachgetragen von {{ helper.added_by }}</template
              >
            </p>
            <p v-if="helper.note" class="mt-1 text-sm">„{{ helper.note }}“</p>
            <div class="-ml-2 mt-1 flex flex-wrap gap-x-1">
              <UiButton
                variant="ghost"
                size="sm"
                icon="copy"
                :title="`Persönlichen Link von ${helper.name} kopieren`"
                @click="copy(helper)"
                >{{
                  copied === helper.id ? "Kopiert" : "Link kopieren"
                }}</UiButton
              >
              <UiButton
                v-if="helper.email && data.plan.mail_configured"
                variant="ghost"
                size="sm"
                icon="envelope"
                @click="mailing = helper"
                >Link per Mail schicken</UiButton
              >
              <UiButton
                variant="ghost"
                size="sm"
                icon="arrow-up-right-from-square"
                :href="helper.link"
                external
                >Angaben öffnen</UiButton
              >
              <UiButton
                variant="ghost"
                size="sm"
                icon="pen"
                @click="openEditor(helper)"
                >Bearbeiten</UiButton
              >
              <UiButton
                variant="ghost"
                size="sm"
                icon="rotate"
                @click="reissuing = helper"
                >Neuer Link</UiButton
              >
              <UiButton
                variant="ghost"
                size="sm"
                icon="trash"
                @click="removing = { ids: [helper.id], label: helper.name }"
                >Löschen</UiButton
              >
            </div>
          </div>
        </li>
      </ul>
    </UiCard>
  </div>

  <UiModal
    v-if="editor"
    :title="
      editor.id ? `${editor.name || 'Person'} bearbeiten` : 'Person nachtragen'
    "
    @close="editor = null"
  >
    <form class="space-y-4" @submit.prevent="saveHelper">
      <UiInput
        v-model="editor.name"
        label="Vollständiger Name"
        required
        :error="errors.name"
      />
      <UiInput
        v-model="editor.email"
        label="E-Mail-Adresse"
        type="email"
        hint="Optional. Dahin geht der persönliche Link."
        :error="errors.email"
      />
      <UiSelect
        v-model="editor.department"
        label="Fachbereich"
        placeholder="Ohne"
        :options="
          (data?.departments ?? []).map((name) => ({
            value: name,
            label: name,
          }))
        "
        :error="errors.department"
      />
      <UiTextarea
        v-model="editor.note"
        label="Hinweis"
        :rows="2"
        :error="errors.note"
      />
      <p v-if="!editor.id" class="text-sm text-ink-muted">
        Zeiten und Wünsche trägst du danach über „Angaben öffnen“ für die Person
        ein, oder du schickst ihr den Link.
      </p>
      <div class="flex justify-end gap-2">
        <UiButton variant="secondary" @click="editor = null"
          >Abbrechen</UiButton
        >
        <UiButton type="submit" icon="check" :disabled="busy"
          >Speichern</UiButton
        >
      </div>
    </form>
  </UiModal>

  <UiConfirmModal
    v-if="mailing"
    title="Link per Mail schicken?"
    :message="`${mailing.name} bekommt den persönlichen Link an ${mailing.email}.`"
    confirm-label="Schicken"
    variant="primary"
    :processing="busy"
    @close="mailing = null"
    @confirm="sendMail"
  />
  <UiConfirmModal
    v-if="reissuing"
    title="Neuen persönlichen Link ausstellen?"
    :message="`Der bisherige Link von ${reissuing.name} geht danach nicht mehr. Kopiere oder schicke ihr den neuen.`"
    confirm-label="Neu ausstellen"
    variant="primary"
    :processing="busy"
    @close="reissuing = null"
    @confirm="reissueHelper"
  />
  <UiConfirmModal
    v-if="removing"
    title="Löschen?"
    :message="`${removing.label}: Name, E-Mail-Adresse, Zeiten und Wünsche werden gelöscht.`"
    :processing="busy"
    @close="removing = null"
    @confirm="removeHelpers"
  />
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from "vue";
import { sendJson } from "../http";

type Helper = {
  id: number;
  name: string;
  email: string | null;
  department: string | null;
  note: string | null;
  max_shifts: number | null;
  times: string | null;
  wants: number;
  avoids: number;
  state: "done" | "times_missing" | "wishes_missing";
  added_by: string | null;
  created_at: string;
  link: string;
};

type HelpersData = {
  can_manage: boolean;
  count: number;
  plan: {
    id: number;
    link?: {
      url: string;
      qr: string;
      state: "open" | "blocked" | "deadline" | "over";
      enabled: boolean;
      signup_closes_at: string | null;
      intro: string | null;
      show_names: boolean;
      qr_url: string;
      poster_url: string;
    };
    mail_configured?: boolean;
  } | null;
  departments?: string[];
  helpers: Helper[];
  message?: string | null;
};

/**
 * Tab "Helfende" of an event: the signup link (UiShareLinkCard with deadline, welcome text and
 * co-workers), the list of helpers with search, adding by hand, editing, new personal link,
 * sending it by mail and deleting.
 */
const props = defineProps<{
  event: { id: number; name: string };
}>();

const base = `/events/${props.event.id}/helpers`;
const data = ref<HelpersData | null>(null);
const busy = ref(false);
const notice = ref<string | null>(null);
const errors = ref<Record<string, string>>({});
const search = ref("");
const selected = ref<number[]>([]);
const copied = ref<number | null>(null);
const editor = ref<{
  id: number | null;
  name: string;
  email: string | null;
  department: string | null;
  note: string | null;
} | null>(null);
const mailing = ref<Helper | null>(null);
const reissuing = ref<Helper | null>(null);
const removing = ref<{ ids: number[]; label: string } | null>(null);

const link = computed(() => data.value?.plan?.link ?? null);
const linkForm = reactive({
  signup_closes_at: "",
  intro: "" as string | null,
  show_names: true,
});

// "2027-06-25T10:00:00+02:00" as value of a local date-time field and back
const toLocal = (value: string | null) => {
  if (!value) {
    return "";
  }
  const date = new Date(value);
  const pad = (number: number) => String(number).padStart(2, "0");
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
};

watch(link, (current) => {
  if (current) {
    linkForm.signup_closes_at = toLocal(current.signup_closes_at);
    linkForm.intro = current.intro;
    linkForm.show_names = current.show_names;
  }
});

const linkStatus = computed(() => {
  switch (link.value?.state) {
    case "open":
      return { label: "Offen", tone: "success" as const };
    case "blocked":
      return { label: "Gesperrt", tone: "warning" as const };
    case "deadline":
      return {
        label: "Geschlossen (Anmeldeschluss)",
        tone: "neutral" as const,
      };
    default:
      return {
        label: "Geschlossen (Veranstaltung vorbei)",
        tone: "neutral" as const,
      };
  }
});

const stateBadge = (state: Helper["state"]) =>
  ({
    done: { label: "Fertig", tone: "success" as const },
    times_missing: { label: "Zeiten fehlen", tone: "warning" as const },
    wishes_missing: { label: "Wünsche fehlen", tone: "neutral" as const },
  })[state];

const filtered = computed(() => {
  const words = search.value.toLowerCase().split(/\s+/).filter(Boolean);
  return (data.value?.helpers ?? []).filter((helper) => {
    const text =
      `${helper.name} ${helper.email ?? ""} ${helper.department ?? ""}`.toLowerCase();
    return words.every((word) => text.includes(word));
  });
});

const load = async () => {
  const result = await sendJson<HelpersData>("GET", `${base}/data`);
  if (result.ok) {
    data.value = result.data;
  } else {
    errors.value = result.errors;
  }
};
onMounted(load);
usePolling(async () => {
  if (!busy.value && !editor.value && !mailing.value && !removing.value) {
    await load();
  }
}, 20000);

/**
 * Send a change; the answer is the whole tab again. True when it worked.
 */
const send = async (
  method: "POST" | "PUT" | "DELETE",
  url: string,
  body?: Record<string, unknown>,
): Promise<boolean> => {
  busy.value = true;
  errors.value = {};
  const result = await sendJson<HelpersData>(method, url, body);
  busy.value = false;
  if (!result.ok) {
    errors.value = result.errors;
    return false;
  }
  data.value = result.data;
  notice.value = result.data.message ?? null;
  selected.value = selected.value.filter((id) =>
    result.data.helpers.some((helper) => helper.id === id),
  );
  return true;
};

const saveLink = (change: { link_enabled?: boolean }) =>
  send("PUT", `${base}/link`, {
    link_enabled: change.link_enabled ?? link.value?.enabled ?? false,
    signup_closes_at: linkForm.signup_closes_at || null,
    intro: linkForm.intro,
    show_names: linkForm.show_names,
  });

const openEditor = (helper: Helper | null) => {
  errors.value = {};
  editor.value = helper
    ? {
        id: helper.id,
        name: helper.name,
        email: helper.email,
        department: helper.department,
        note: helper.note,
      }
    : { id: null, name: "", email: null, department: null, note: null };
};

const saveHelper = async () => {
  if (!editor.value) {
    return;
  }
  const { id, ...body } = editor.value;
  if (await send(id ? "PUT" : "POST", id ? `${base}/${id}` : base, body)) {
    editor.value = null;
  }
};

const sendMail = async () => {
  if (mailing.value) {
    await send("POST", `${base}/${mailing.value.id}/send-link`);
    mailing.value = null;
  }
};

const reissueHelper = async () => {
  if (reissuing.value) {
    await send("POST", `${base}/${reissuing.value.id}/reissue`);
    reissuing.value = null;
  }
};

const removeHelpers = async () => {
  if (!removing.value) {
    return;
  }
  const { ids } = removing.value;
  await (ids.length === 1
    ? send("DELETE", `${base}/${ids[0]}`)
    : send("DELETE", base, { ids }));
  removing.value = null;
};

const copy = async (helper: Helper) => {
  await navigator.clipboard.writeText(helper.link);
  copied.value = helper.id;
  setTimeout(() => (copied.value = null), 2000);
};
</script>
