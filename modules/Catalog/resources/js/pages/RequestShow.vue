<template>
  <Head :title="`Anfrage ${request.number}`" />
  <div class="space-y-4">
    <UiAlert
      v-if="justConfirmed"
      type="success"
      message="Danke! Deine Anfrage ist bei uns angekommen. Wir melden uns per Mail."
    />
    <UiCard :title="`Anfrage ${request.number}`" :description="request.portal">
      <dl class="grid gap-3 text-sm sm:grid-cols-2">
        <div>
          <dt class="text-ink-muted">Stand</dt>
          <dd>
            <UiBadge :variant="variant">{{ request.status_label }}</UiBadge>
          </dd>
        </div>
        <div>
          <dt class="text-ink-muted">Zeitraum</dt>
          <dd>{{ formatSpan(request.pickup_at, request.return_at) }}</dd>
        </div>
        <div>
          <dt class="text-ink-muted">Name</dt>
          <dd>{{ request.name }}</dd>
        </div>
        <div>
          <dt class="text-ink-muted">Fachschaft</dt>
          <dd>{{ request.affiliation }}</dd>
        </div>
        <div class="sm:col-span-2">
          <dt class="text-ink-muted">Zweck</dt>
          <dd>{{ request.purpose }}</dd>
        </div>
      </dl>
      <p class="mt-4 text-sm text-ink-muted">{{ explanation }}</p>
      <UiAlert
        v-if="request.status === 'declined' && request.decline_reason"
        type="warning"
        :message="`Begründung: ${request.decline_reason}`"
        class="mt-3"
      />
    </UiCard>

    <UiCard v-if="request.items.length || request.free_text" title="Angefragt">
      <ul v-if="request.items.length" class="divide-y divide-line text-sm">
        <li
          v-for="(item, index) in request.items"
          :key="index"
          class="flex justify-between gap-3 py-2"
        >
          <span>{{ item.name }}</span>
          <span class="tabular-nums text-ink-muted">{{ item.quantity }}×</span>
        </li>
      </ul>
      <p v-if="request.free_text" class="mt-3 whitespace-pre-line text-sm">
        {{ request.free_text }}
      </p>
    </UiCard>
    <p class="text-center text-sm">
      <UiLink href="/" variant="muted">Zur Startseite</UiLink>
    </p>
  </div>
</template>

<script setup lang="ts">
import { computed } from "vue";
import { Head } from "@inertiajs/vue3";
import PublicLayout from "@/layouts/PublicLayout.vue";
import { formatSpan } from "../selection";

/**
 * Page of a request for the guest (link from the mail): status, time, positions; the reason when
 * it was declined. Once the loan is confirmed, the link leads to the borrower page instead.
 */
defineOptions({ layout: PublicLayout });
const props = defineProps<{
  request: {
    number: string;
    status: "unconfirmed" | "open" | "accepted" | "declined";
    status_label: string;
    portal: string;
    name: string;
    affiliation: string;
    purpose: string;
    free_text: string | null;
    pickup_at: string;
    return_at: string;
    decline_reason: string | null;
    items: { name: string; quantity: number }[];
  };
  justConfirmed: boolean;
}>();

const variant = computed(
  () =>
    ({
      unconfirmed: "neutral",
      open: "accent",
      accepted: "success",
      declined: "danger",
    })[props.request.status] as "neutral" | "accent" | "success" | "danger",
);

const explanation = computed(
  () =>
    ({
      unconfirmed: "Die Anfrage ist noch nicht bestätigt.",
      open: "Wir schauen uns deine Anfrage an und melden uns per Mail. Bis dahin ist nichts reserviert.",
      accepted:
        "Wir bereiten deine Ausleihe vor. Sobald sie bestätigt ist, führt dich dieser Link zu deiner Verleihseite.",
      declined: "Leider können wir dir diesmal nichts leihen.",
    })[props.request.status],
);
</script>
