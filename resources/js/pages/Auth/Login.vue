<template>
  <Head title="Anmelden" />
  <h1 class="mb-6 text-xl font-semibold">Anmelden</h1>
  <form class="space-y-5" @submit.prevent="submit">
    <UiInput
      v-model="form.email"
      label="E-Mail-Adresse"
      type="email"
      autocomplete="username"
      required
      :error="form.errors.email"
    />
    <UiInput
      v-model="form.password"
      label="Passwort"
      type="password"
      autocomplete="current-password"
      required
      :error="form.errors.password"
    />
    <UiCheckbox v-model="form.remember" label="Angemeldet bleiben" />
    <UiButton type="submit" class="w-full" :disabled="form.processing">
      Anmelden
    </UiButton>
    <p class="text-center text-sm">
      <UiLink href="/forgot-password">Passwort vergessen?</UiLink>
    </p>
  </form>
</template>

<script setup lang="ts">
import { Head, useForm } from "@inertiajs/vue3";

// The home screen app has no address bar and is opened again and again; a session of two hours
// would send it back to the login every time. There "Angemeldet bleiben" starts ticked.
const installedApp =
  typeof window !== "undefined" &&
  (window.matchMedia("(display-mode: standalone)").matches ||
    window.matchMedia("(display-mode: fullscreen)").matches ||
    (navigator as Navigator & { standalone?: boolean }).standalone === true);

const form = useForm({ email: "", password: "", remember: installedApp });

const submit = () =>
  form.post("/login", { onFinish: () => form.reset("password") });
</script>
