<template>
  <UiModal title="Auslosen" @close="$emit('close')">
    <form class="space-y-4" @submit.prevent="draw">
      <p class="text-sm text-ink-muted">
        Die knappsten Schichten zuerst, dann gleich viele Schichten für alle,
        Wünsche vor „normal“. „Will gar nicht“ wird nie gelost. Plätze zur
        Verstärkung kommen in der letzten Runde dran.
      </p>
      <UiAlert
        v-if="state.helpers > state.complete"
        type="warning"
        :message="`${state.helpers - state.complete} von ${state.helpers} Helfenden haben ihre Angaben noch nicht fertig.`"
      />
      <UiCheckbox
        v-model="form.only_complete"
        label="Nur wer fertig ist"
        description="Ohne Haken lost auch, wer seine Zeiten schon hat, aber noch keine Wünsche."
      />
      <UiCheckbox
        v-if="state.assigned_at"
        v-model="form.replace_auto"
        label="Bisherige Auslosung ersetzen"
        description="Von Hand Eingeteilte bleiben immer. Ohne Haken werden nur die offenen Plätze gelost."
      />
      <UiStepper
        v-model="form.max_shifts_per_day"
        label="Höchstens Schichten je Person und Tag"
        :min="1"
        :max="20"
        :error="errors.max_shifts_per_day"
      />
      <UiInput
        v-model="seed"
        label="Losnummer"
        inputmode="numeric"
        :error="errors.seed"
        hint="Leer lassen für ein neues Los. Die gleiche Nummer bei gleichen Angaben gibt das gleiche Ergebnis."
      />
      <UiAlert v-if="errors.message" type="error" :message="errors.message" />
      <div class="flex justify-end gap-2">
        <UiButton variant="secondary" @click="$emit('close')"
          >Abbrechen</UiButton
        >
        <UiButton type="submit" icon="dice" :disabled="sending"
          >Auslosen</UiButton
        >
      </div>
    </form>
  </UiModal>
</template>

<script setup lang="ts">
import { reactive, ref } from "vue";
import { sendJson, type AssignmentState } from "../http";

/**
 * Options of "Auslosen" (concept 8.3, F17 limit per day). Manual assignments always stay.
 */
const props = defineProps<{ eventId: number; state: AssignmentState }>();
const emit = defineEmits<{ close: []; saved: [state: AssignmentState] }>();

const form = reactive({
  only_complete: true,
  replace_auto: true,
  max_shifts_per_day: props.state.max_shifts_per_day as number | null,
});
const seed = ref("");
const errors = ref<Record<string, string>>({});
const sending = ref(false);

const draw = async () => {
  sending.value = true;
  const result = await sendJson<AssignmentState>(
    "POST",
    `/events/${props.eventId}/plan/draw`,
    {
      ...form,
      seed: seed.value.trim() === "" ? null : Number(seed.value),
    },
  );
  sending.value = false;
  if (result.ok) {
    emit("saved", result.data);
    emit("close");
  } else {
    errors.value = result.errors;
    if (!result.errors.max_shifts_per_day && !result.errors.seed) {
      errors.value.message = Object.values(result.errors)[0];
    }
  }
};
</script>
