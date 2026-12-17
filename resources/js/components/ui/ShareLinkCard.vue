<template>
  <UiCard :title="title" :description="description">
    <div v-if="status" class="mb-3">
      <UiBadge :variant="status.tone">{{ status.label }}</UiBadge>
    </div>
    <div class="flex flex-wrap gap-2">
      <UiButton variant="secondary" size="sm" icon="copy" @click="copy">{{
        copied ? "Kopiert" : "Link kopieren"
      }}</UiButton>
      <UiButton
        variant="secondary"
        size="sm"
        icon="qrcode"
        @click="qrOpen = true"
        >QR-Code</UiButton
      >
      <UiButton
        v-if="open"
        variant="secondary"
        size="sm"
        icon="arrow-up-right-from-square"
        :href="url"
        external
        >Öffnen</UiButton
      >
    </div>
    <slot />
    <div class="mt-4 flex flex-wrap gap-2 border-t border-line pt-3">
      <UiButton
        variant="ghost"
        size="sm"
        :icon="blocked ? 'lock-open' : 'lock'"
        :disabled="busy"
        @click="emit('block', !blocked)"
        >{{ blocked ? "Entsperren" : "Sperren" }}</UiButton
      >
      <UiButton
        variant="ghost"
        size="sm"
        icon="rotate"
        :disabled="busy"
        @click="reissueOpen = true"
        >Neu ausstellen</UiButton
      >
    </div>
  </UiCard>

  <UiModal
    v-if="qrOpen"
    :title="`QR-Code: ${title}`"
    dismissible
    @close="qrOpen = false"
  >
    <!-- svg made by the server from the link -->
    <div class="mx-auto w-56 rounded bg-white p-2" v-html="qr" />
    <p class="mt-3 break-all text-center font-mono text-xs text-ink-muted">
      {{ url }}
    </p>
    <div
      v-if="qrDownloadUrl || posterUrl"
      class="mt-4 flex flex-wrap justify-center gap-2"
    >
      <UiButton
        v-if="qrDownloadUrl"
        variant="secondary"
        size="sm"
        icon="download"
        :href="qrDownloadUrl"
        external
        >Herunterladen (SVG)</UiButton
      >
      <UiButton
        v-if="posterUrl"
        variant="secondary"
        size="sm"
        icon="file-pdf"
        :href="posterUrl"
        external
        >Aushang (PDF)</UiButton
      >
    </div>
  </UiModal>

  <UiConfirmModal
    v-if="reissueOpen"
    title="Neuen Link ausstellen"
    :message="reissueMessage"
    confirm-label="Neu ausstellen"
    variant="primary"
    @close="reissueOpen = false"
    @confirm="confirmReissue"
  />
</template>

<script setup lang="ts">
import { ref } from "vue";

/**
 * A link that opens a page without an account (borrower page of a loan, signup link of a shift
 * plan): status, copy, QR code (with download and poster when given), open, block and issue a
 * new link. Extra content such as validity or settings goes into the default slot.
 */
const props = withDefaults(
  defineProps<{
    title: string;
    description?: string;
    url: string;
    qr: string;
    open: boolean;
    blocked: boolean;
    status?: {
      label: string;
      tone: "neutral" | "accent" | "success" | "warning" | "danger";
    } | null;
    reissueMessage: string;
    qrDownloadUrl?: string | null;
    posterUrl?: string | null;
    busy?: boolean;
  }>(),
  {
    description: undefined,
    status: null,
    qrDownloadUrl: null,
    posterUrl: null,
    busy: false,
  },
);
const emit = defineEmits<{ block: [blocked: boolean]; reissue: [] }>();

const qrOpen = ref(false);
const reissueOpen = ref(false);
const copied = ref(false);

const copy = async () => {
  await navigator.clipboard.writeText(props.url);
  copied.value = true;
  setTimeout(() => (copied.value = false), 2000);
};

const confirmReissue = () => {
  reissueOpen.value = false;
  emit("reissue");
};
</script>
