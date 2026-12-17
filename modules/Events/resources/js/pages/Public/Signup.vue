<template>
  <Head :title="`Anmeldung ${plan.event.name}`" />
  <EventsPublicHeader :plan="plan" />

  <UiSteps :steps="steps" :current="0" :reachable="0" />

  <UiCard v-if="known && !someoneElse" class="mb-6">
    <p class="text-sm">
      Du bist in diesem Browser schon als
      <strong>{{ known.first_name }}</strong> angemeldet.
    </p>
    <div class="mt-4 flex flex-wrap gap-2">
      <UiButton :href="known.url" icon="arrow-right"
        >Weiter als {{ known.first_name }}</UiButton
      >
      <UiButton variant="secondary" icon="plus" @click="other"
        >Jemand anderes eintragen</UiButton
      >
    </div>
  </UiCard>

  <form v-else class="space-y-4" @submit.prevent="submit">
    <UiCard>
      <p v-if="plan.intro" class="mb-4 whitespace-pre-line text-sm">
        {{ plan.intro }}
      </p>
      <div class="space-y-4">
        <UiInput
          v-model="form.name"
          label="Vollständiger Name"
          hint="Vor- und Nachname, damit die Orga dich zuordnen kann."
          autocomplete="name"
          required
          :error="form.errors.name"
        />
        <UiInput
          v-model="form.email"
          label="E-Mail-Adresse"
          type="email"
          autocomplete="email"
          hint="Dahin schicken wir dir deinen persönlichen Link, damit du später ändern und deine Schichten sehen kannst."
          required
          :error="form.errors.email"
        />
        <UiSelect
          v-model="form.department"
          label="Fachbereich"
          placeholder="Bitte wählen"
          required
          :options="departments.map((name) => ({ value: name, label: name }))"
          :error="form.errors.department"
        />
      </div>
    </UiCard>

    <!-- people leave this field empty; bots fill it in -->
    <div
      class="absolute -left-[9999px] h-px w-px overflow-hidden"
      aria-hidden="true"
    >
      <label for="shift-website">Webseite</label>
      <input
        id="shift-website"
        v-model="form.website"
        type="text"
        name="website"
        tabindex="-1"
        autocomplete="off"
      />
    </div>

    <UiCard>
      <div class="space-y-3">
        <UiCheckbox
          v-model="form.privacy"
          :label="`Ich bin einverstanden, dass meine Angaben (auch die E-Mail-Adresse) für die Planung gespeichert und ${retentionDays} Tage nach der Veranstaltung gelöscht werden.`"
        />
        <p class="text-sm text-ink-muted">
          <template v-if="plan.show_names"
            >Wer mit dir Schicht hat, sieht deinen Vornamen und den ersten
            Buchstaben deines Nachnamens.
          </template>
          <UiLink v-if="privacyUrl" :href="privacyUrl"
            >Datenschutzerklärung lesen</UiLink
          >
        </p>
        <p v-if="form.errors.privacy" class="text-sm text-red-600">
          {{ form.errors.privacy }}
        </p>
        <UiButton
          type="submit"
          icon="arrow-right"
          class="w-full"
          :disabled="!form.privacy || form.processing"
          >Weiter</UiButton
        >
      </div>
    </UiCard>
  </form>
</template>

<script setup lang="ts">
import { ref } from "vue";
import { Head, router, useForm } from "@inertiajs/vue3";
import PublicLayout from "@/layouts/PublicLayout.vue";
import EventsPublicHeader from "../../components/PublicHeader.vue";
import type { PublicPlan } from "../../http";

/**
 * Signup link of a shift plan, step 1 "Name": full name, e-mail for the personal link, department
 * and consent. A browser that already signed somebody up first asks "Weiter als …?".
 */
defineOptions({ layout: PublicLayout });
const props = defineProps<{
  plan: PublicPlan;
  known: { first_name: string; url: string } | null;
  departments: string[];
  privacyUrl: string | null;
  retentionDays: number;
  started: string;
  otherUrl: string;
}>();

const steps = ["Name", "Zeiten", "Wünsche", "Fertig"];
const someoneElse = ref(false);

const form = useForm({
  name: "",
  email: "",
  department: null as string | null,
  privacy: false,
  website: "",
  started: props.started,
});

const submit = () =>
  form.post(window.location.pathname, { preserveScroll: true });

// forget the helper of this browser (shared computer), then show the form
const other = () =>
  router.post(
    props.otherUrl,
    {},
    { onSuccess: () => (someoneElse.value = true) },
  );
</script>
