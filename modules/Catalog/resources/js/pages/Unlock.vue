<template>
  <Head title="Verleih für Fachschaftsräte" />
  <UiCard
    title="Verleih für Fachschaftsräte"
    description="Gib das Passwort ein, das euer Fachschaftsrat von uns bekommen hat. Es gilt in diesem Browser bis zu einen Tag."
  >
    <form class="space-y-4" @submit.prevent="submit">
      <UiInput
        v-model="form.password"
        label="Passwort"
        type="password"
        autocomplete="current-password"
        required
        :error="form.errors.password"
      />
      <UiButton
        type="submit"
        icon="lock"
        class="w-full"
        :disabled="form.processing"
        >Weiter</UiButton
      >
    </form>
  </UiCard>
  <p class="mt-4 text-center text-sm">
    <UiLink href="/" variant="muted">Zur Startseite</UiLink>
  </p>
</template>

<script setup lang="ts">
import { Head, useForm } from "@inertiajs/vue3";
import PublicLayout from "@/layouts/PublicLayout.vue";

/**
 * Password of the council portal.
 */
defineOptions({ layout: PublicLayout });

const form = useForm({ password: "" });
const submit = () =>
  form.post("/verleih/fsr/zugang", { onFinish: () => form.reset("password") });
</script>
