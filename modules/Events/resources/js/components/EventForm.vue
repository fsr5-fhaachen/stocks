<template>
  <UiModal
    :title="event ? 'Veranstaltung bearbeiten' : 'Veranstaltung anlegen'"
    @close="$emit('close')"
  >
    <form class="space-y-4" @submit.prevent="save">
      <UiInput
        v-model="form.name"
        label="Name"
        required
        :error="form.errors.name"
      />
      <div class="grid gap-4 sm:grid-cols-2">
        <UiInput
          v-model="form.starts_at"
          label="Beginn"
          type="datetime-local"
          required
          :error="form.errors.starts_at"
        />
        <UiInput
          v-model="form.ends_at"
          label="Ende"
          type="datetime-local"
          required
          :error="form.errors.ends_at"
        />
      </div>
      <UiInput v-model="form.place" label="Ort" :error="form.errors.place" />
      <UiSelect
        v-model="form.responsible_user_id"
        label="Verantwortlich"
        :options="members"
        :placeholder="event ? '–' : 'Ich'"
        :error="form.errors.responsible_user_id"
      />
      <UiChipSelect
        v-model="form.organizer_ids"
        label="Orga-Team"
        :options="members"
        multiple
      />
      <p class="-mt-2 text-xs text-ink-muted">
        Das Orga-Team darf diese Veranstaltung bearbeiten, auch ohne das Recht
        „Alle Veranstaltungen bearbeiten“.
      </p>
      <UiTextarea v-model="form.notes" label="Notiz" :rows="2" />
      <UiButton
        type="submit"
        icon="check"
        class="w-full"
        :disabled="form.processing"
        >Speichern</UiButton
      >
    </form>
  </UiModal>
</template>

<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";

export type EventSummary = {
  id: number;
  name: string;
  place: string | null;
  starts_at: string;
  ends_at: string;
  responsible: string | null;
};

export type EventDetails = EventSummary & {
  notes: string | null;
  responsible_user_id: number | null;
  organizer_ids: number[];
  organizers: { id: number; name: string }[];
  creator: string | null;
  can_update: boolean;
  delete_blocked: string | null;
};

/**
 * Dialog to create or change an event.
 */
const props = defineProps<{
  event?: EventDetails | null;
  members: Option[];
}>();
const emit = defineEmits<{ close: [] }>();

const form = useForm({
  name: props.event?.name ?? "",
  starts_at: props.event?.starts_at.slice(0, 16) ?? "",
  ends_at: props.event?.ends_at.slice(0, 16) ?? "",
  place: props.event?.place ?? "",
  notes: props.event?.notes ?? "",
  responsible_user_id: props.event?.responsible_user_id ?? null,
  organizer_ids: props.event?.organizer_ids ?? ([] as number[]),
});

const save = () => {
  const options = { preserveScroll: true, onSuccess: () => emit("close") };
  return props.event
    ? form.put(`/events/${props.event.id}`, options)
    : form.post("/events", options);
};
</script>
