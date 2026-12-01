<template>
  <form class="space-y-5" @submit.prevent="receive">
    <InventoryCameraScanner
      v-if="cameraOpen"
      autostart
      class="aspect-video w-full"
      @scan="scanWithCamera"
      @stopped="cameraOpen = false"
    />

    <!-- the chosen item, or the search with suggestions -->
    <div
      v-if="chosen"
      class="flex items-center gap-3 rounded-md bg-surface-muted p-3"
    >
      <FontAwesomeIcon
        :icon="['fas', 'cubes']"
        class="text-ink-muted"
        aria-hidden="true"
      />
      <span class="min-w-0 flex-1">
        <span class="block font-medium">{{ chosen.name }}</span>
        <span class="block text-sm text-ink-muted">
          <span class="font-mono">{{ chosen.number }}</span> · jetzt
          {{ chosen.quantity }} {{ chosen.unit }}
        </span>
      </span>
      <UiButton variant="ghost" size="sm" icon="xmark" @click="clear">
        Ändern
      </UiButton>
    </div>
    <div v-else class="relative">
      <div class="flex items-end gap-2">
        <UiInput
          v-model="search"
          class="flex-1"
          label="Mengenartikel"
          placeholder="Name, Nummer oder Barcode der Verpackung"
          autocomplete="off"
          :error="form.errors.code ?? form.errors.item_id"
          @keydown.enter.prevent="takeTyped"
        />
        <UiButton
          v-if="!cameraOpen"
          type="button"
          variant="secondary"
          icon="camera"
          aria-label="Kamera"
          class="min-h-[44px]"
          @click="cameraOpen = true"
        />
      </div>
      <!-- suggestions while typing: only bulk items, they are what can be booked in -->
      <ul
        v-if="suggestions.length"
        class="absolute inset-x-0 z-20 mt-1 max-h-72 overflow-y-auto rounded-md bg-surface shadow-lg ring-1 ring-line"
        role="listbox"
      >
        <li v-for="item in suggestions" :key="item.id">
          <button
            type="button"
            class="flex min-h-[44px] w-full items-center gap-3 px-3 py-2 text-left hover:bg-surface-muted focus:bg-surface-muted focus:outline-none"
            role="option"
            @click="choose(item)"
          >
            <span class="min-w-0 flex-1">
              <span class="block truncate font-medium">{{ item.name }}</span>
              <span class="block font-mono text-xs text-ink-muted">{{
                item.number
              }}</span>
            </span>
            <span class="shrink-0 text-sm text-ink-muted"
              >{{ item.quantity }} {{ item.unit }}</span
            >
          </button>
        </li>
      </ul>
      <p
        v-else-if="searched && search.trim().length >= 2"
        class="mt-1 text-sm text-ink-muted"
      >
        Kein Mengenartikel gefunden.
        <button
          type="button"
          class="font-medium text-accent underline"
          @click="$emit('create', search)"
        >
          Neu anlegen
        </button>
      </p>
    </div>

    <UiStepper
      v-model="form.quantity"
      label="Menge"
      :min="1"
      :unit="chosen?.unit ?? null"
      required
      :error="form.errors.quantity"
    />
    <UiInput
      v-model="form.note"
      label="Notiz (optional)"
      placeholder="z. B. Bestellung Reichelt"
      :error="form.errors.note"
    />
    <UiButton
      type="submit"
      icon="truck-ramp-box"
      class="w-full"
      :disabled="form.processing || (!chosen && !search.trim())"
    >
      In den Eingang buchen
    </UiButton>
  </form>
</template>

<script setup lang="ts">
import { ref, watch } from "vue";
import { useForm } from "@inertiajs/vue3";

const { url } = useSurface();

export type BulkMatch = {
  id: number;
  number: string;
  name: string;
  unit: string | null;
  quantity: number;
  ean: string | null;
};

/**
 * "Mengenartikel nachbuchen" (documentation/INVENTORY.md#mengenartikel): find a bulk item by name,
 * number or barcode of the packaging (suggestions while typing, scan, camera) and book new pieces
 * into "Eingang". "item" chooses one beforehand (e.g. "Menge dort einbuchen" at a duplicate);
 * "create" asks the page to capture a new one with the typed name.
 */
const props = defineProps<{ item?: BulkMatch | null }>();
const emit = defineEmits<{ create: [name: string]; booked: [] }>();

const cameraOpen = ref(false);
const chosen = ref<BulkMatch | null>(props.item ?? null);
watch(
  () => props.item,
  (item) => (chosen.value = item ?? null),
);
const search = ref("");
const suggestions = ref<BulkMatch[]>([]);
const searched = ref(false);

const form = useForm({
  item_id: null as number | null,
  code: "",
  quantity: 1 as number | null,
  note: "",
});

// suggestions, a moment after the last key
let timer: ReturnType<typeof setTimeout> | undefined;
let asked = 0;
watch(search, (value) => {
  clearTimeout(timer);
  searched.value = false;
  if (value.trim().length < 2) {
    suggestions.value = [];
    return;
  }
  timer = setTimeout(async () => {
    const ask = ++asked;
    const response = await fetch(
      url(`/inventory/stock-in/search?q=${encodeURIComponent(value.trim())}`),
      { headers: { Accept: "application/json" } },
    );
    // an older answer that comes late does not replace a newer one
    if (ask === asked && response.ok) {
      suggestions.value = await response.json();
      searched.value = true;
    }
  }, 250);
});

const choose = (item: BulkMatch) => {
  chosen.value = item;
  suggestions.value = [];
  search.value = "";
};
const clear = () => {
  chosen.value = null;
  form.clearErrors();
};
// Enter or a scan: one exact hit is chosen, else the server looks the code up
const takeTyped = () => {
  if (suggestions.value.length === 1) {
    choose(suggestions.value[0]);
  }
};

const receive = () =>
  form
    .transform((data) => ({
      ...data,
      item_id: chosen.value?.id ?? null,
      code: chosen.value ? "" : search.value.trim(),
    }))
    .post(url("/inventory/stock-in"), {
      preserveScroll: true,
      onSuccess: () => {
        form.reset("quantity", "note");
        chosen.value = null;
        search.value = "";
        emit("booked");
      },
    });

// a hand scanner without a focused field, or the camera, fills in the code
useScannerInput((code) => {
  chosen.value = null;
  search.value = code;
});
const scanWithCamera = (code: string) => {
  chosen.value = null;
  search.value = code;
  cameraOpen.value = false;
};
</script>
