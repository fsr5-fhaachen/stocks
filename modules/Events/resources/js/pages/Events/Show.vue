<template>
  <UiPageHeader
    :title="event.name"
    :description="`${formatDateTime(event.starts_at)} bis ${formatDateTime(event.ends_at)}${event.place ? ' · ' + event.place : ''}`"
  >
    <UiButton
      v-if="event.can_update"
      variant="secondary"
      icon="pen"
      @click="editing = true"
      >Bearbeiten</UiButton
    >
    <UiButton
      v-if="event.can_update"
      variant="ghost"
      icon="trash"
      :disabled="!!event.delete_blocked"
      :title="event.delete_blocked ?? undefined"
      @click="deleting = true"
      >Löschen</UiButton
    >
  </UiPageHeader>

  <UiTabs :tabs="tabLinks" :current="tab" label="Reiter der Veranstaltung" />

  <UiAlert
    v-if="errors.event"
    type="error"
    :message="errors.event"
    class="mb-6"
  />

  <div v-if="tab === 'overview'" class="grid gap-6 lg:grid-cols-3">
    <UiCard title="Daten" class="lg:col-span-2">
      <dl class="grid gap-4 text-sm sm:grid-cols-2">
        <div>
          <dt class="text-ink-muted">Zeitraum</dt>
          <dd>
            {{ formatDateTime(event.starts_at) }} bis
            {{ formatDateTime(event.ends_at) }}
          </dd>
        </div>
        <div>
          <dt class="text-ink-muted">Ort</dt>
          <dd>{{ event.place || "–" }}</dd>
        </div>
        <div>
          <dt class="text-ink-muted">Verantwortlich</dt>
          <dd>{{ event.responsible ?? "–" }}</dd>
        </div>
        <div>
          <dt class="text-ink-muted">Orga-Team</dt>
          <dd>
            {{
              event.organizers.map((member) => member.name).join(", ") || "–"
            }}
          </dd>
        </div>
        <div v-for="fact in facts" :key="fact.label">
          <dt class="text-ink-muted">{{ fact.label }}</dt>
          <dd>
            <UiLink v-if="fact.href" :href="fact.href">{{ fact.text }}</UiLink>
            <template v-else>{{ fact.text }}</template>
          </dd>
        </div>
        <div v-if="event.notes" class="sm:col-span-2">
          <dt class="text-ink-muted">Notiz</dt>
          <dd class="whitespace-pre-line">{{ event.notes }}</dd>
        </div>
      </dl>
    </UiCard>
    <UiCard v-if="event.creator" title="Angelegt von">
      <p class="text-sm">{{ event.creator }}</p>
    </UiCard>
  </div>
  <component :is="tabComponent" v-else-if="tabComponent" :event="event" />

  <EventsEventForm
    v-if="editing"
    :event="event"
    :members="members"
    @close="editing = false"
  />
  <UiConfirmModal
    v-if="deleting"
    title="Veranstaltung löschen?"
    :message="`${event.name} wird gelöscht.`"
    confirm-label="Löschen"
    @confirm="destroy"
    @close="deleting = false"
  />
</template>

<script setup lang="ts">
import { computed, ref } from "vue";
import { router, usePage } from "@inertiajs/vue3";
import EventsEventForm, {
  type EventDetails,
} from "../../components/EventForm.vue";
import { formatDateTime } from "../../http";

/**
 * An event: the overview of this module and the tabs other modules add (e.g. "Material" of the
 * loan module). Every tab has its own address /events/{id}/{tab}.
 */
const props = defineProps<{
  event: EventDetails;
  tabs: {
    key: string;
    title: string;
    component: string;
    icon: string;
    module: string | null;
  }[];
  tab: string;
  facts: { label: string; text: string; href: string | null }[];
  members: Option[];
}>();

const editing = ref(false);
const deleting = ref(false);
const errors = computed(
  () => (usePage().props.errors ?? {}) as Record<string, string>,
);

const tabLinks = computed(() => [
  {
    key: "overview",
    title: "Übersicht",
    icon: "circle-info",
    href: `/events/${props.event.id}`,
  },
  ...props.tabs.map((tab) => ({
    key: tab.key,
    title: tab.title,
    icon: tab.icon,
    module: tab.module === "loans" ? "Verleih" : null,
    href: `/events/${props.event.id}/${tab.key}`,
  })),
]);

const tabComponent = computed(() => {
  const current = props.tabs.find((tab) => tab.key === props.tab);
  return current ? useModuleComponent(current.component) : null;
});

const destroy = () =>
  router.delete(`/events/${props.event.id}`, {
    onFinish: () => (deleting.value = false),
  });
</script>
