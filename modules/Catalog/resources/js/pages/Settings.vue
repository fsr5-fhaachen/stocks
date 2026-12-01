<template>
  <UiPageHeader
    title="Öffentliche Seite"
    description="Startseite für Gäste, öffentlicher Verleih und Verleih für Fachschaftsräte. Was im Katalog steht, legst du an den Gegenständen fest („Im Verleih zeigen“)."
  />

  <form class="space-y-4" @submit.prevent="submit">
    <UiCard title="Portale">
      <div class="space-y-4">
        <UiCheckbox
          v-model="form.public_enabled"
          label="Öffentlicher Verleih online"
          description="Unter /verleih für alle, ohne Anmeldung."
        />
        <UiCheckbox
          v-model="form.councils_enabled"
          label="Verleih für Fachschaftsräte online"
          description="Unter /verleih/fsr, mit dem Passwort unten."
        />
        <div class="space-y-2 border-t border-line pt-4">
          <UiInput
            v-model="form.password"
            label="Passwort für Fachschaftsräte"
            type="password"
            autocomplete="new-password"
            :hint="
              hasPassword
                ? 'Ein Passwort ist gesetzt. Leer lassen, um es zu behalten. Ein neues Passwort sperrt alle Browser wieder aus.'
                : 'Noch kein Passwort gesetzt. Mindestens 8 Zeichen.'
            "
            :error="form.errors.password"
          />
          <UiCheckbox
            v-if="hasPassword"
            v-model="form.remove_password"
            label="Passwort löschen"
            description="Schaltet den Verleih für Fachschaftsräte aus."
          />
        </div>
      </div>
    </UiCard>

    <UiCard title="Startseite">
      <div class="space-y-4">
        <UiTextarea
          v-model="form.intro"
          label="Text unter dem Titel"
          :rows="3"
          :error="form.errors.intro"
        />
        <p class="text-sm text-ink-muted">
          Der Knopf „Zur Webseite“ führt zu
          <UiLink v-if="website" :href="website">{{ website }}</UiLink>
          <span v-else>keiner Seite</span>
          (<UiLink href="/admin/settings">Allgemeine Einstellungen</UiLink>).
        </p>
      </div>
    </UiCard>

    <UiCard title="Anfragen">
      <UiInput
        v-model="form.request_retention_days"
        label="Löschfrist in Tagen"
        type="number"
        inputmode="numeric"
        hint="Unbestätigte und abgelehnte Anfragen werden nach dieser Zeit gelöscht. Angenommene bleiben, solange es die Buchung gibt."
        required
        :error="form.errors.request_retention_days"
      />
    </UiCard>

    <div class="flex justify-end">
      <UiButton type="submit" :disabled="form.processing">Speichern</UiButton>
    </div>
  </form>
</template>

<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";

/**
 * Settings of the public page: portals, password of the council portal, text of the start page,
 * how long requests are kept.
 */
const props = defineProps<{
  settings: {
    public_enabled: boolean;
    councils_enabled: boolean;
    intro: string | null;
    request_retention_days: number;
  };
  hasPassword: boolean;
  website: string | null;
}>();

const form = useForm({
  ...props.settings,
  password: "",
  remove_password: false,
});

const submit = () =>
  form.put("/catalog/settings", {
    preserveScroll: true,
    // the server may change more than was sent (deleting the password closes the portal)
    onSuccess: () => {
      form.defaults({
        ...props.settings,
        password: "",
        remove_password: false,
      });
      form.reset();
    },
  });
</script>
