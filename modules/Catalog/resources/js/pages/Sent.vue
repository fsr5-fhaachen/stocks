<template>
  <Head title="Anfrage gesendet" />
  <UiCard>
    <UiEmptyState
      icon="envelope-circle-check"
      title="Fast geschafft: Schau in dein Postfach"
      :description="
        email
          ? `Wir haben dir eine Mail an ${email} geschickt. Erst mit dem Link darin kommt deine Anfrage bei uns an.`
          : 'Wir haben dir eine Mail geschickt. Erst mit dem Link darin kommt deine Anfrage bei uns an.'
      "
    >
      <div class="flex flex-col items-center gap-2">
        <p class="text-sm text-ink-muted">
          Keine Mail bekommen? Schau auch im Spam-Ordner nach.
        </p>
        <UiButton
          v-if="email"
          variant="secondary"
          icon="envelope"
          :disabled="resending.processing"
          @click="resend"
          >Mail erneut senden</UiButton
        >
        <UiButton href="/" variant="ghost" icon="house"
          >Zur Startseite</UiButton
        >
      </div>
    </UiEmptyState>
  </UiCard>
</template>

<script setup lang="ts">
import { Head, useForm } from "@inertiajs/vue3";
import PublicLayout from "@/layouts/PublicLayout.vue";

/**
 * After sending a request: check your mails, with "Mail erneut senden".
 */
defineOptions({ layout: PublicLayout });
defineProps<{ email: string | null }>();

const resending = useForm({});
const resend = () =>
  resending.post("/anfrage/gesendet/mail", { preserveScroll: true });
</script>
