<template>
  <div class="grid gap-4 lg:grid-cols-2">
    <UiCard title="Offene Plätze" flush>
      <ul v-if="state.open.length" class="divide-y divide-line">
        <li v-for="entry in state.open" :key="entry.shift_id">
          <button
            type="button"
            class="flex w-full items-start justify-between gap-3 px-4 py-3 text-left hover:bg-surface-muted"
            @click="$emit('open', entry.shift_id)"
          >
            <span class="min-w-0">
              <span class="block font-medium">{{ entry.name }}</span>
              <span class="block text-sm text-ink-muted"
                >{{ entry.day }} ·
                <span class="tabular-nums">{{ entry.time }}</span></span
              >
              <span class="mt-1 block text-xs text-ink-muted">{{
                entry.reason
              }}</span>
            </span>
            <UiBadge variant="warning" class="shrink-0"
              >{{ entry.places }} offen</UiBadge
            >
          </button>
        </li>
      </ul>
      <p v-else class="flex items-center gap-2 px-4 py-3 text-sm">
        <FontAwesomeIcon
          :icon="['fas', 'circle-check']"
          class="text-green-600"
        />
        Alle benötigten Plätze sind besetzt.
      </p>
    </UiCard>

    <div class="space-y-4">
      <UiCard v-if="state.problems.length" title="Zu prüfen" flush>
        <ul class="divide-y divide-line">
          <li v-for="(entry, index) in state.problems" :key="index">
            <component
              :is="entry.shift_id ? 'button' : 'div'"
              :type="entry.shift_id ? 'button' : undefined"
              class="flex w-full items-start gap-2 px-4 py-3 text-left text-sm"
              :class="entry.shift_id ? 'hover:bg-surface-muted' : ''"
              @click="entry.shift_id && $emit('open', entry.shift_id)"
            >
              <FontAwesomeIcon
                :icon="['fas', icons[entry.kind]]"
                :class="
                  entry.kind === 'changed' || entry.kind === 'late'
                    ? 'mt-0.5 text-ink-muted'
                    : 'mt-0.5 text-red-600'
                "
              />
              <span>{{ entry.text }}</span>
            </component>
          </li>
        </ul>
      </UiCard>

      <UiCard v-if="state.optional_open.length" flush>
        <details>
          <summary
            class="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 font-semibold"
          >
            <span>Verstärkung frei</span>
            <span class="flex items-center gap-2 text-sm font-normal">
              <UiBadge>{{ optionalPlaces }}</UiBadge>
              <FontAwesomeIcon
                :icon="['fas', 'chevron-down']"
                class="text-ink-muted"
              />
            </span>
          </summary>
          <p class="px-4 pb-2 text-sm text-ink-muted">
            Kein Mangel: diese Schichten sind besetzt, hier kann noch jemand
            dazu.
          </p>
          <ul class="divide-y divide-line border-t border-line">
            <li v-for="entry in state.optional_open" :key="entry.shift_id">
              <button
                type="button"
                class="flex w-full items-center justify-between gap-3 px-4 py-2.5 text-left text-sm hover:bg-surface-muted"
                @click="$emit('open', entry.shift_id)"
              >
                <span class="min-w-0"
                  ><span class="font-medium">{{ entry.name }}</span>
                  <span class="text-ink-muted">
                    · {{ entry.day }} · {{ entry.time }}</span
                  ></span
                >
                <span class="shrink-0 text-ink-muted">+{{ entry.places }}</span>
              </button>
            </li>
          </ul>
        </details>
      </UiCard>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed } from "vue";
import type { AssignmentState } from "../http";

/**
 * Below the calendar in mode "Einteilen": open places with the reason (concept 8.4), what to
 * check, and free places of reinforcement (collapsed, not a shortage). A click opens the shift.
 */
const props = defineProps<{ state: AssignmentState }>();
defineEmits<{ open: [shiftId: number] }>();

const icons = {
  over: "users",
  overlap: "triangle-exclamation",
  changed: "pen",
  late: "user-clock",
};
const optionalPlaces = computed(() =>
  props.state.optional_open.reduce((sum, entry) => sum + entry.places, 0),
);
</script>
