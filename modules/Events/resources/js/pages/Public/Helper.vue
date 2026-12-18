<template>
  <Head :title="`Schichtplan ${plan.event.name}`" />
  <EventsPublicHeader :plan="plan" />

  <UiSteps
    :steps="steps"
    :current="stepIndex"
    :reachable="reachable"
    @select="go"
  />

  <UiCard class="mb-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <p class="text-sm">
        <strong>Speichere dir diesen Link.</strong> Damit änderst du später
        deine Angaben und siehst deine Schichten.
        <template v-if="mail === 'sent'"
          >Wir haben ihn dir auch per Mail geschickt.</template
        >
      </p>
      <UiButton variant="secondary" size="sm" icon="copy" @click="copy">{{
        copied ? "Kopiert" : "Link kopieren"
      }}</UiButton>
    </div>
  </UiCard>

  <UiAlert v-if="lockReason" type="info" class="mb-6" :message="lockReason" />

  <!-- step "Zeiten" -->
  <form v-if="step === 'times'" class="space-y-4" @submit.prevent="saveTimes">
    <UiCard
      title="Wann hast du Zeit?"
      description="Tippe die Zeiten an, in denen du helfen kannst. Mit der Maus kannst du auch ziehen."
    >
      <UiSlotPicker
        v-model="times"
        :days="pickerDays"
        :slot-minutes="plan.slot_minutes"
        :readonly="!!lockReason"
      />
      <p v-if="timesForm.errors.times" class="mt-3 text-sm text-red-600">
        {{ timesForm.errors.times }}
      </p>
      <p v-if="summary.length" class="mt-4 text-sm text-ink-muted">
        {{ summary.join(" · ") }}
      </p>
    </UiCard>
    <UiCard>
      <div class="grid gap-4 sm:grid-cols-2">
        <UiInput
          v-model="timesForm.max_shifts"
          label="Höchstens so viele Schichten"
          type="number"
          inputmode="numeric"
          hint="Leer lassen, wenn es dir egal ist."
          :error="timesForm.errors.max_shifts"
        />
        <UiTextarea
          v-model="timesForm.note"
          label="Hinweis an die Orga"
          :rows="2"
          :error="timesForm.errors.note"
        />
      </div>
    </UiCard>
    <div class="flex justify-end">
      <UiButton
        type="submit"
        icon="arrow-right"
        :disabled="!!lockReason || timesForm.processing || !hasTimes"
        >Weiter</UiButton
      >
    </div>
  </form>

  <!-- step "Wünsche" -->
  <form
    v-else-if="step === 'wishes'"
    class="space-y-4"
    @submit.prevent="saveWishes"
  >
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h2 class="text-lg font-semibold">Welche Schichten magst du?</h2>
      <UiCheckbox v-model="onlyFitting" label="Nur passende" />
    </div>
    <p class="text-sm text-ink-muted">
      „Normal“ heißt: geht in Ordnung. Die Orga lost danach aus und achtet auf
      deine Wünsche, so gut es geht.
    </p>
    <section v-for="day in plan.days" :key="day.id" class="space-y-3">
      <h3 class="text-sm font-semibold text-ink-muted">{{ day.label }}</h3>
      <template v-for="shift in shiftsOf(day.id)" :key="shift.id">
        <UiCard v-if="fits(shift) || !onlyFitting">
          <div :class="fits(shift) ? '' : 'opacity-60'">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
              <h4 class="font-semibold">{{ shift.name }}</h4>
              <span class="text-sm text-ink-muted">
                <FontAwesomeIcon :icon="['fas', 'clock']" aria-hidden="true" />
                {{ shift.time }}
              </span>
            </div>
            <p class="mt-1 text-sm text-ink-muted">
              <template v-if="shift.is_floater">
                <FontAwesomeIcon
                  :icon="['fas', 'person-running']"
                  aria-hidden="true"
                />
                Springer · kein fester Ort
              </template>
              <template v-else-if="shift.place">
                <FontAwesomeIcon
                  :icon="['fas', 'location-dot']"
                  aria-hidden="true"
                />
                {{ shift.place }}
              </template>
              ·
              {{ shift.capacity }}
              {{ shift.capacity === 1 ? "Person" : "Personen" }}
              <template v-if="shift.optional_capacity"
                >+ {{ shift.optional_capacity }} Verstärkung</template
              >
              gesucht
            </p>
            <p v-if="shift.description" class="mt-1 text-sm">
              {{ shift.description }}
            </p>
            <div class="mt-3">
              <UiSegmented
                v-if="fits(shift)"
                v-model="levels[shift.id]"
                :label="`Wunsch für ${shift.name}`"
                :options="levelOptions"
                :disabled="!!lockReason"
              />
              <p v-else class="text-sm">
                Außerhalb deiner Zeit.
                <UiLink :href="helper.link + '/zeiten'">Zeiten ändern</UiLink>
              </p>
            </div>
          </div>
        </UiCard>
      </template>
    </section>
    <UiEmptyState
      v-if="!plan.shifts.some((shift) => fits(shift) || !onlyFitting)"
      title="Keine passende Schicht"
      description="Zu deinen Zeiten gibt es noch keine Schicht. Du kannst trotzdem fertig werden, die Orga sieht deine Zeiten."
    />
    <div class="flex justify-between">
      <UiButton
        variant="secondary"
        icon="chevron-left"
        :href="helper.link + '/zeiten'"
        >Zurück</UiButton
      >
      <UiButton
        type="submit"
        icon="check"
        :disabled="!!lockReason || wishesForm.processing"
        >Fertig</UiButton
      >
    </div>
  </form>

  <!-- step "Fertig" -->
  <div v-else class="space-y-4">
    <!-- the own shifts once the plan is published -->
    <UiCard v-if="helper.published" title="Deine Schichten" flush>
      <ul v-if="helper.shifts.length" class="divide-y divide-line">
        <li
          v-for="shift in helper.shifts"
          :key="shift.id"
          class="space-y-1 px-4 py-3 sm:px-6"
        >
          <div class="flex flex-wrap items-baseline justify-between gap-x-3">
            <h3 class="font-semibold">
              {{ shift.name }}
              <UiBadge
                v-if="shift.reinforcement"
                variant="accent"
                class="ml-1 align-middle"
                >Verstärkung</UiBadge
              >
            </h3>
            <span class="text-sm tabular-nums">
              {{ shift.day }} · {{ shift.time }}
            </span>
          </div>
          <p class="text-sm text-ink-muted">
            <template v-if="shift.is_floater">
              <FontAwesomeIcon
                :icon="['fas', 'person-running']"
                aria-hidden="true"
              />
              Springer · springt ein, wo jemand fehlt
            </template>
            <template v-else-if="shift.place">
              <FontAwesomeIcon
                :icon="['fas', 'location-dot']"
                aria-hidden="true"
              />
              {{ shift.place }}
            </template>
          </p>
          <p v-if="shift.description" class="text-sm">
            {{ shift.description }}
          </p>
          <p v-if="shift.mates.length" class="text-sm">
            <FontAwesomeIcon
              :icon="['fas', 'users']"
              class="text-ink-muted"
              aria-hidden="true"
            />
            Mit {{ shift.mates.join(", ") }}
          </p>
          <p
            v-if="shift.changed_at"
            class="text-sm text-yellow-800 dark:text-yellow-300"
          >
            <FontAwesomeIcon
              :icon="['fas', 'triangle-exclamation']"
              aria-hidden="true"
            />
            Uhrzeit geändert am {{ shift.changed_at }}
          </p>
        </li>
      </ul>
      <p v-else class="px-4 py-4 text-sm sm:px-6">
        Du bist noch in keiner Schicht. Die Orga meldet sich, sobald es einen
        Platz für dich gibt.
      </p>
      <div
        v-if="helper.calendar"
        class="border-t border-line px-4 py-3 sm:px-6"
      >
        <UiButton
          variant="secondary"
          icon="calendar-plus"
          :href="helper.calendar"
          external
          >In meinen Kalender</UiButton
        >
      </div>
    </UiCard>

    <UiCard>
      <h2 class="text-lg font-semibold">Danke, {{ helper.first_name }}!</h2>
      <p class="mt-2 text-sm">
        <template v-if="!helper.availability_saved"
          >Trag noch ein, wann du Zeit hast.</template
        >
        <template v-else-if="!helper.preferences_saved"
          >Sag uns noch, welche Schichten du gern machst.</template
        >
        <template v-else-if="helper.published"
          >Der Schichtplan steht. Deine Schichten siehst du oben.</template
        >
        <template v-else
          >Die Orga teilt die Schichten ein. Du siehst sie hier, sobald der Plan
          steht.</template
        >
      </p>
      <dl class="mt-4 space-y-2 text-sm">
        <div>
          <dt class="text-ink-muted">Deine Zeiten</dt>
          <dd>{{ summary.length ? summary.join(" · ") : "noch keine" }}</dd>
        </div>
        <div>
          <dt class="text-ink-muted">Deine Wünsche</dt>
          <dd>
            {{ wishCount(1) }} „Will ich haben“ · {{ wishCount(-1) }} „Will gar
            nicht“
          </dd>
        </div>
        <div v-if="helper.department">
          <dt class="text-ink-muted">Fachbereich</dt>
          <dd>{{ helper.department }}</dd>
        </div>
      </dl>
      <div v-if="!lockReason" class="mt-4 flex flex-wrap gap-2">
        <UiButton variant="secondary" icon="pen" :href="helper.link + '/zeiten'"
          >Zeiten ändern</UiButton
        >
        <UiButton
          variant="secondary"
          icon="pen"
          :href="helper.link + '/wuensche'"
          >Wünsche ändern</UiButton
        >
      </div>
      <p v-if="plan.event.contact" class="mt-4 text-sm text-ink-muted">
        Fragen? Sprich {{ plan.event.contact }} aus der Orga an.
      </p>
    </UiCard>
  </div>

  <div class="mt-8 text-center">
    <UiButton variant="ghost" size="sm" icon="trash" @click="leaving = true"
      >Abmelden und meine Daten löschen</UiButton
    >
  </div>
  <UiConfirmModal
    v-if="leaving"
    title="Abmelden?"
    :message="`Dein Name, deine E-Mail-Adresse, Zeiten und Wünsche für ${plan.event.name} werden sofort gelöscht. Dein Link geht danach nicht mehr.`"
    confirm-label="Abmelden"
    @close="leaving = false"
    @confirm="leave"
  />
</template>

<script setup lang="ts">
import { computed, reactive, ref } from "vue";
import { Head, router, useForm } from "@inertiajs/vue3";
import PublicLayout from "@/layouts/PublicLayout.vue";
import EventsPublicHeader from "../../components/PublicHeader.vue";
import { minuteLabel, type PublicPlan, type PublicShift } from "../../http";

/**
 * Personal pages of a helper (link from the signup and the mail): "Zeiten" with UiSlotPicker,
 * "Wünsche" per shift, "Fertig" with a summary (and the own shifts once the plan is published),
 * and signing off.
 */
defineOptions({ layout: PublicLayout });
const props = defineProps<{
  plan: PublicPlan;
  helper: {
    id: number;
    name: string;
    first_name: string;
    department: string | null;
    max_shifts: number | null;
    note: string | null;
    times: Record<string, [number, number][]>;
    preferences: Record<string, number>;
    availability_saved: boolean;
    preferences_saved: boolean;
    link: string;
    published: boolean;
    calendar: string | null;
    shifts: {
      id: number;
      day: string;
      time: string;
      name: string;
      description: string | null;
      place: string | null;
      is_floater: boolean;
      reinforcement: boolean;
      changed_at: string | null;
      mates: string[];
    }[];
  };
  step: "times" | "wishes" | "done";
  lockReason: string | null;
  mail: "sent" | "none" | null;
  retentionDays: number;
}>();

const steps = ["Name", "Zeiten", "Wünsche", "Fertig"];
const stepIndex = computed(
  () => ({ times: 1, wishes: 2, done: 3 })[props.step],
);
const reachable = computed(() =>
  props.helper.preferences_saved ? 3 : props.helper.availability_saved ? 2 : 1,
);
const go = (index: number) => {
  const target = ["", "/zeiten", "/wuensche", ""][index];
  if (index > 0) {
    router.visit(props.helper.link + target);
  }
};

const copied = ref(false);
const copy = async () => {
  await navigator.clipboard.writeText(props.helper.link);
  copied.value = true;
  setTimeout(() => (copied.value = false), 2000);
};

// times
const times = ref<Record<string, [number, number][]>>(
  JSON.parse(JSON.stringify(props.helper.times)),
);
const pickerDays = computed(() =>
  props.plan.days.map((day) => ({
    key: day.id,
    label: day.label,
    windowStart: day.starts_minute,
    windowEnd: day.ends_minute,
  })),
);
const hasTimes = computed(() =>
  Object.values(times.value).some((list) => list.length > 0),
);
const summary = computed(() =>
  props.plan.days
    .filter((day) => (times.value[day.id] ?? []).length)
    .map(
      (day) =>
        `${day.label} ${(times.value[day.id] ?? [])
          .map(([start, end]) => `${minuteLabel(start)}–${minuteLabel(end)}`)
          .join(", ")}`,
    ),
);

const timesForm = useForm({
  times: [] as { day: number; start: number; end: number }[],
  max_shifts: props.helper.max_shifts as number | null,
  note: props.helper.note,
});
const saveTimes = () =>
  timesForm
    .transform((data) => ({
      ...data,
      max_shifts: data.max_shifts || null,
      times: Object.entries(times.value).flatMap(([day, list]) =>
        list.map(([start, end]) => ({ day: Number(day), start, end })),
      ),
    }))
    .put(props.helper.link + "/zeiten", { preserveScroll: true });

// wishes
const onlyFitting = ref(true);
const levelOptions = [
  {
    value: "-1",
    label: "Will gar nicht",
    icon: "thumbs-down",
    tone: "danger" as const,
  },
  { value: "0", label: "Normal" },
  {
    value: "1",
    label: "Will ich haben",
    icon: "thumbs-up",
    tone: "accent" as const,
  },
];
const levels = reactive<Record<number, string>>(
  Object.fromEntries(
    props.plan.shifts.map((shift) => [
      shift.id,
      String(props.helper.preferences[shift.id] ?? 0),
    ]),
  ),
);
const shiftsOf = (dayId: number) =>
  props.plan.shifts.filter((shift) => shift.day === dayId);

// the own times cover the whole shift (same rule as the server)
const fits = (shift: PublicShift) => {
  let start = shift.starts_minute;
  for (const [from, to] of [...(props.helper.times[shift.day] ?? [])].sort(
    (a, b) => a[0] - b[0],
  )) {
    if (from <= start && to > start) {
      start = to;
    }
    if (start >= shift.ends_minute) {
      return true;
    }
  }
  return false;
};

const wishesForm = useForm({ levels: {} as Record<number, number> });
const saveWishes = () =>
  wishesForm
    .transform(() => ({
      levels: Object.fromEntries(
        Object.entries(levels).map(([id, level]) => [id, Number(level)]),
      ),
    }))
    .put(props.helper.link + "/wuensche", { preserveScroll: true });

const wishCount = (level: number) =>
  Object.values(props.helper.preferences).filter((value) => value === level)
    .length;

// signing off
const leaving = ref(false);
const leave = () => router.delete(props.helper.link);
</script>
