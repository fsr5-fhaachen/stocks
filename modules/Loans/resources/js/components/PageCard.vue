<template>
  <UiShareLinkCard
    title="Verleihseite"
    description="Seite für die ausleihende Person, ohne Konto."
    :url="page.url"
    :qr="page.qr"
    :open="page.open"
    :blocked="page.blocked"
    :status="
      page.blocked
        ? { label: 'Gesperrt: der Link öffnet nichts', tone: 'warning' }
        : !page.open
          ? { label: 'Abgelaufen', tone: 'neutral' }
          : null
    "
    reissue-message="Der alte Link und sein QR-Code gehen danach nicht mehr, auch nicht auf den schon gedruckten Dokumenten. Eine App auf dem Home-Bildschirm der ausleihenden Person funktioniert nicht mehr, Push an ihre Geräte endet. Der neue Link steht in den nächsten Nachrichten."
    @block="block"
    @reissue="reissue"
  >
    <dl class="mt-4 space-y-2 text-sm">
      <div>
        <dt class="text-ink-muted">Gültig</dt>
        <dd>
          <template v-if="page.expires_at"
            >bis <UiDateTime :value="page.expires_at"
          /></template>
          <template v-else
            >solange die Buchung läuft, danach noch
            {{ page.days_after_close }} Tage</template
          >
        </dd>
      </div>
      <div>
        <dt class="text-ink-muted">Geräte mit Push</dt>
        <dd>{{ page.push_devices }}</dd>
      </div>
    </dl>
  </UiShareLinkCard>
</template>

<script setup lang="ts">
import { router } from "@inertiajs/vue3";

export type BorrowerPage = {
  url: string;
  qr: string;
  open: boolean;
  blocked: boolean;
  expires_at: string | null;
  days_after_close: number;
  push_devices: number;
};

/**
 * Card "Verleihseite" of a loan (UiShareLinkCard): copy the link, show the code, block, issue a
 * new link.
 */
const props = defineProps<{ loanId: number; page: BorrowerPage }>();

const options = { preserveScroll: true };
const block = (blocked: boolean) =>
  router.post(`/loans/${props.loanId}/page/block`, { blocked }, options);
const reissue = () =>
  router.post(`/loans/${props.loanId}/page/reissue`, {}, options);
</script>
