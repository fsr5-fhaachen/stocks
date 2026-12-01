<template>
  <UiPageHeader
    :title="`Anfrage ${request.number}`"
    :description="request.portal"
  >
    <template v-if="request.status === 'open'">
      <UiButton variant="secondary" icon="ban" @click="declining = true"
        >Ablehnen</UiButton
      >
      <UiButton
        v-if="can('loans.manage')"
        icon="check"
        :disabled="accepting.processing"
        @click="accept"
        >Annehmen</UiButton
      >
    </template>
  </UiPageHeader>

  <UiAlert
    v-if="accepting.errors.request || declineForm.errors.request"
    type="error"
    :message="accepting.errors.request ?? declineForm.errors.request"
    class="mb-4"
  />

  <div class="grid gap-4 lg:grid-cols-3">
    <div class="space-y-4 lg:col-span-2">
      <UiCard title="Positionen" flush>
        <ul v-if="request.items.length" class="divide-y divide-line">
          <li
            v-for="position in request.items"
            :key="position.id"
            class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6"
          >
            <div class="min-w-0">
              <UiLink
                v-if="position.item"
                :href="`/inventory/items/${position.item.id}`"
                class="font-medium"
                >{{ position.name }}</UiLink
              >
              <span v-else class="font-medium">{{ position.name }}</span>
              <p class="text-sm text-ink-muted">
                {{ position.quantity }} angefragt
              </p>
              <p
                v-for="note in position.notes"
                :key="note"
                class="text-sm text-ink-muted"
              >
                <FontAwesomeIcon icon="circle-info" class="mr-1" />{{ note }}
              </p>
            </div>
            <UiBadge v-if="position.free === null" variant="warning"
              >nicht mehr im Verleih</UiBadge
            >
            <UiBadge
              v-else-if="request.status === 'open'"
              :variant="
                position.free >= position.quantity ? 'success' : 'danger'
              "
              >{{ position.free }} von {{ position.total }} frei</UiBadge
            >
          </li>
        </ul>
        <p v-else class="px-4 py-3 text-sm text-ink-muted sm:px-6">
          Keine Positionen aus dem Katalog.
        </p>
      </UiCard>
      <UiCard v-if="request.free_text" title="Freitext">
        <p class="whitespace-pre-line text-sm">{{ request.free_text }}</p>
      </UiCard>
      <UiAlert
        v-if="request.status === 'declined'"
        type="warning"
        :message="
          request.decline_reason
            ? `Abgelehnt: ${request.decline_reason}`
            : 'Abgelehnt ohne Begründung.'
        "
      />
    </div>

    <div class="space-y-4">
      <UiCard title="Anfrage">
        <dl class="space-y-3 text-sm">
          <div>
            <dt class="text-ink-muted">Stand</dt>
            <dd>
              <UiBadge :variant="request.status_variant">{{
                request.status_label
              }}</UiBadge>
            </dd>
          </div>
          <div>
            <dt class="text-ink-muted">Zeitraum</dt>
            <dd>{{ formatSpan(request.pickup_at, request.return_at) }}</dd>
          </div>
          <div>
            <dt class="text-ink-muted">Zweck</dt>
            <dd>{{ request.purpose }}</dd>
          </div>
          <div>
            <dt class="text-ink-muted">Eingang</dt>
            <dd><UiDateTime :value="request.created_at" /></dd>
          </div>
          <div v-if="request.decided_at">
            <dt class="text-ink-muted">Entschieden</dt>
            <dd>
              <UiDateTime :value="request.decided_at" />
              <span v-if="request.decided_by">
                von {{ request.decided_by }}</span
              >
            </dd>
          </div>
          <div v-if="request.loan">
            <dt class="text-ink-muted">Buchung</dt>
            <dd>
              <UiLink :href="`/loans/${request.loan.id}`">{{
                request.loan.number
              }}</UiLink>
            </dd>
          </div>
        </dl>
      </UiCard>
      <UiCard title="Person">
        <dl class="space-y-3 text-sm">
          <div>
            <dt class="text-ink-muted">Name</dt>
            <dd>{{ request.name }}</dd>
          </div>
          <div>
            <dt class="text-ink-muted">Fachschaft</dt>
            <dd>{{ request.affiliation }}</dd>
          </div>
          <div>
            <dt class="text-ink-muted">E-Mail</dt>
            <dd>
              <UiContactLink
                kind="email"
                :value="request.email"
                :icon="false"
              />
            </dd>
          </div>
          <div>
            <dt class="text-ink-muted">Telefon</dt>
            <dd>
              <UiContactLink
                kind="phone"
                :value="request.phone"
                :icon="false"
              />
            </dd>
          </div>
          <div v-if="request.status === 'open'">
            <dt class="text-ink-muted">Kontakt</dt>
            <dd>
              <UiLink v-if="contact" :href="`/loans/contacts/${contact.id}`">{{
                contact.name
              }}</UiLink>
              <span v-else>wird beim Annehmen angelegt</span>
            </dd>
          </div>
        </dl>
      </UiCard>
    </div>
  </div>

  <UiModal v-if="declining" title="Anfrage ablehnen" @close="declining = false">
    <form class="space-y-4" @submit.prevent="decline">
      <UiTextarea
        v-model="declineForm.reason"
        label="Begründung (optional)"
        hint="Steht in der Mail an die Person und auf ihrer Seite der Anfrage."
        :rows="3"
        :error="declineForm.errors.reason"
      />
      <UiButton
        type="submit"
        variant="danger"
        class="w-full"
        :disabled="declineForm.processing"
        >Ablehnen und Mail senden</UiButton
      >
    </form>
  </UiModal>
</template>

<script setup lang="ts">
import { ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import { formatSpan } from "../../selection";

/**
 * One request: positions with what is free now, person, accept (draft loan) or decline.
 */
const props = defineProps<{
  request: {
    id: number;
    number: string;
    name: string;
    email: string;
    phone: string;
    purpose: string;
    free_text: string | null;
    decline_reason: string | null;
    portal: string;
    affiliation: string;
    status: string;
    status_label: string;
    status_variant: "neutral" | "accent" | "success" | "warning" | "danger";
    pickup_at: string;
    return_at: string;
    created_at: string;
    decided_at: string | null;
    decided_by: string | null;
    loan: { id: number; number: string } | null;
    items: {
      id: number;
      name: string;
      quantity: number;
      item: { id: number; number: string } | null;
      free: number | null;
      total: number | null;
      notes: string[];
    }[];
  };
  contact: { id: number; name: string } | null;
}>();

const { can } = usePermissions();
const declining = ref(false);
const accepting = useForm({});
const declineForm = useForm({ reason: "" });

const accept = () =>
  accepting.post(`/catalog/requests/${props.request.id}/accept`);
const decline = () =>
  declineForm.post(`/catalog/requests/${props.request.id}/decline`, {
    onFinish: () => (declining.value = false),
  });
</script>
