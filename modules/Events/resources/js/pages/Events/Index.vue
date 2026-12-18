<template>
  <UiPageHeader
    title="Veranstaltungen"
    description="Was ansteht: Verantwortliche, Orga-Team und was andere Module dazu planen, z. B. Material."
  >
    <UiButton variant="secondary" :href="past ? '/events' : '/events?past=1'">{{
      past ? "Kommende" : "Vergangene"
    }}</UiButton>
    <UiButton v-if="can('events.create')" icon="plus" @click="creating = true"
      >Anlegen</UiButton
    >
  </UiPageHeader>

  <UiCard flush>
    <ul v-if="events.length" class="divide-y divide-line">
      <li
        v-for="event in events"
        :key="event.id"
        class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 sm:px-6"
      >
        <span>
          <UiLink :href="`/events/${event.id}`" class="font-medium">{{
            event.name
          }}</UiLink>
          <span class="block text-sm text-ink-muted">
            {{ formatDateTime(event.starts_at) }} bis
            {{ formatDateTime(event.ends_at) }}
            <template v-if="event.place"> · {{ event.place }}</template>
            <template v-if="event.responsible">
              · {{ event.responsible }}</template
            >
          </span>
        </span>
        <span class="flex flex-wrap gap-1">
          <UiBadge
            v-for="badge in event.badges"
            :key="badge.text"
            :variant="badge.variant"
            >{{ badge.text }}</UiBadge
          >
        </span>
      </li>
    </ul>
    <UiEmptyState
      v-else
      icon="champagne-glasses"
      :title="
        past
          ? 'Keine vergangenen Veranstaltungen'
          : 'Keine kommenden Veranstaltungen'
      "
    />
  </UiCard>

  <EventsEventForm
    v-if="creating"
    :members="members"
    @close="creating = false"
  />
</template>

<script setup lang="ts">
import { ref } from "vue";
import EventsEventForm, {
  type EventSummary,
} from "../../components/EventForm.vue";
import { formatDateTime } from "../../http";

/**
 * List of events, coming ones first, with badges of other modules ("3 Buchungen").
 */
defineProps<{
  events: (EventSummary & {
    badges: {
      text: string;
      variant: "neutral" | "accent" | "success" | "warning" | "danger";
    }[];
  })[];
  past: boolean;
  members: Option[];
}>();

const { can } = usePermissions();
const creating = ref(false);
</script>
