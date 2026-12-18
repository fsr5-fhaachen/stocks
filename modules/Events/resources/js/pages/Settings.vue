<template>
  <UiPageHeader
    title="Veranstaltungen"
    description="Einstellungen der Schichtpläne und der Anmeldung von Helfenden."
  />

  <form class="space-y-4" @submit.prevent="submit">
    <UiCard title="Anmeldung">
      <div class="space-y-4">
        <UiTextarea
          v-model="form.default_intro"
          label="Begrüßung neuer Schichtpläne"
          hint="Steht oben auf der Anmeldeseite. Jeder Plan kann einen eigenen Text haben."
          :rows="3"
          :error="form.errors.default_intro"
        />
        <UiTextarea
          v-model="form.departments"
          label="Fachbereiche"
          hint="Eine Zeile je Eintrag. Wer sich anmeldet, wählt einen davon."
          :rows="8"
          required
          :error="form.errors.departments"
        />
        <UiInput
          v-model="form.max_helpers_per_plan"
          label="Höchstens Helfende je Plan"
          type="number"
          inputmode="numeric"
          hint="Schutz vor einer Flut von Anmeldungen."
          required
          :error="form.errors.max_helpers_per_plan"
        />
      </div>
    </UiCard>

    <UiCard title="Datenschutz">
      <UiInput
        v-model="form.helper_retention_days"
        label="Löschfrist in Tagen"
        type="number"
        inputmode="numeric"
        hint="So viele Tage nach dem Ende der Veranstaltung werden Namen, E-Mail-Adressen, Zeiten und Wünsche der Helfenden gelöscht. Schichten bleiben."
        required
        :error="form.errors.helper_retention_days"
      />
    </UiCard>

    <div class="flex justify-end">
      <UiButton type="submit" icon="check" :disabled="form.processing"
        >Speichern</UiButton
      >
    </div>
  </form>
</template>

<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";

/**
 * Settings of the event module: welcome text of new plans, departments of the signup, most
 * helpers per plan and how long their data are kept.
 */
const props = defineProps<{
  settings: {
    helper_retention_days: number;
    max_helpers_per_plan: number;
    default_intro: string | null;
    departments: string;
  };
}>();

const form = useForm({ ...props.settings });

const submit = () =>
  form.put("/events/settings", {
    preserveScroll: true,
    onSuccess: () => {
      form.defaults({ ...props.settings });
      form.reset();
    },
  });
</script>
