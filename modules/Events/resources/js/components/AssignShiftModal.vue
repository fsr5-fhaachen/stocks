<template>
  <UiModal :title="`${shift.name} · ${shift.time}`" @close="$emit('close')">
    <div class="space-y-5">
      <p class="text-sm text-ink-muted">
        {{ dayLabel }}<template v-if="shift.is_floater"> · Springer</template
        ><template v-else-if="shift.place"> · {{ shift.place }}</template> ·
        {{ assigned.length }} von {{ shift.capacity }} eingeteilt<template
          v-if="shift.optional_capacity"
        >
          (+ {{ shift.optional_capacity }} Verstärkung)</template
        >
      </p>

      <UiAlert v-if="problem" type="error" :message="problem" />

      <section aria-label="Eingeteilt">
        <h3 class="text-sm font-semibold">Eingeteilt</h3>
        <ul
          v-if="assigned.length"
          class="mt-2 divide-y divide-line rounded-md ring-1 ring-line"
        >
          <li
            v-for="(person, index) in assigned"
            :key="person.id"
            class="flex items-center justify-between gap-2 py-1 pl-3 pr-1"
          >
            <span class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
              <span class="truncate font-medium">{{ person.name }}</span>
              <EventsAssignmentFlag :flag="person.flag" />
              <UiBadge v-if="index >= shift.capacity" variant="accent"
                >Verstärkung</UiBadge
              >
              <span v-if="person.manual" class="text-xs text-ink-muted"
                >von Hand</span
              >
            </span>
            <button
              type="button"
              class="grid h-10 w-10 shrink-0 place-items-center rounded text-ink-muted hover:bg-surface-muted hover:text-red-600 disabled:opacity-40"
              :disabled="sending"
              :aria-label="`${person.name} austragen`"
              @click="unassign(person)"
            >
              <FontAwesomeIcon :icon="['fas', 'xmark']" />
            </button>
          </li>
        </ul>
        <p v-else class="mt-2 text-sm text-ink-muted">Noch niemand.</p>
      </section>

      <!-- warning of the server (e.g. "will gar nicht"): only a second click assigns -->
      <div
        v-if="warning"
        class="space-y-3 rounded-md bg-yellow-50 p-3 text-yellow-800 ring-1 ring-yellow-600/30 dark:bg-yellow-950 dark:text-yellow-100"
        role="alert"
      >
        <p class="flex gap-2 text-sm">
          <FontAwesomeIcon
            :icon="['fas', 'triangle-exclamation']"
            class="mt-0.5 text-yellow-500"
          />
          <span>{{ warning }}</span>
        </p>
        <div class="flex flex-wrap justify-end gap-2">
          <UiButton variant="secondary" @click="warning = null"
            >Abbrechen</UiButton
          >
          <UiButton icon="check" :disabled="sending" @click="assign(true)"
            >Trotzdem einteilen</UiButton
          >
        </div>
      </div>

      <form v-else class="space-y-3" @submit.prevent="assign(false)">
        <div
          v-if="!groups"
          class="h-16 animate-pulse rounded-md bg-surface-muted"
        ></div>
        <UiSelect
          v-else
          v-model="chosen"
          label="Person einteilen"
          :groups="groups"
          placeholder="Person wählen"
          :hint="
            chosenWarn
              ? 'Passt nicht ganz: vor dem Einteilen kommt eine Rückfrage.'
              : 'Gruppiert nach Wunsch und Zeit, mit den Schichten, die jemand schon hat.'
          "
        />
        <div class="flex justify-end gap-2">
          <UiButton variant="secondary" @click="$emit('close')"
            >Schließen</UiButton
          >
          <UiButton type="submit" icon="check" :disabled="!chosen || sending"
            >Einteilen</UiButton
          >
        </div>
      </form>
    </div>
  </UiModal>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import {
  sendJson,
  type AssignedHelper,
  type AssignmentState,
  type CandidateGroup,
  type PlanShift,
} from "../http";
import EventsAssignmentFlag from "./AssignmentFlag.vue";

/**
 * Who is in a shift, take out (xmark) and assign by hand (F9). The list of people is grouped by
 * wish and time; who is already in an overlapping shift is shown but cannot be chosen. When the
 * server warns (refuses, no time, enough shifts), the window asks once more.
 */
const props = defineProps<{
  eventId: number;
  shift: PlanShift;
  dayLabel: string;
  assigned: AssignedHelper[];
}>();
const emit = defineEmits<{
  close: [];
  saved: [state: AssignmentState];
}>();

const base = `/events/${props.eventId}/plan`;
const candidates = ref<CandidateGroup[] | null>(null);
const chosen = ref<number | null>(null);
const warning = ref<string | null>(null);
const problem = ref<string | null>(null);
const sending = ref(false);

const groups = computed(() =>
  candidates.value?.map((group) => ({
    title: group.title,
    options: group.options,
  })),
);
const chosenWarn = computed(
  () =>
    candidates.value
      ?.flatMap((group) => group.options)
      .find((option) => option.value === chosen.value)?.warn ?? false,
);

const loadCandidates = async () => {
  const result = await sendJson<CandidateGroup[]>(
    "GET",
    `${base}/shifts/${props.shift.id}/candidates`,
  );
  if (result.ok) {
    candidates.value = result.data;
  } else {
    problem.value = Object.values(result.errors)[0];
  }
};
onMounted(loadCandidates);

const done = async (state: AssignmentState) => {
  emit("saved", state);
  chosen.value = null;
  warning.value = null;
  problem.value = null;
  await loadCandidates();
};

const assign = async (confirm: boolean) => {
  if (!chosen.value) {
    return;
  }
  sending.value = true;
  const result = await sendJson<AssignmentState>(
    "POST",
    `${base}/shifts/${props.shift.id}/assignments`,
    { helper_id: chosen.value, confirm },
  );
  sending.value = false;
  if (result.ok) {
    await done(result.data);
  } else if (result.errors.confirm && !confirm) {
    warning.value = result.errors.confirm;
  } else {
    warning.value = null;
    problem.value = Object.values(result.errors)[0];
  }
};

const unassign = async (person: AssignedHelper) => {
  sending.value = true;
  const result = await sendJson<AssignmentState>(
    "DELETE",
    `${base}/assignments/${person.id}`,
  );
  sending.value = false;
  if (result.ok) {
    await done(result.data);
  } else {
    problem.value = Object.values(result.errors)[0];
  }
};
</script>
