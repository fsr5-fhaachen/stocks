<template>
  <UiModal title="Duplizieren" size="lg" @close="$emit('close')">
    <form class="space-y-5" @submit.prevent="submit()">
      <UiStepper
        v-model="form.copies"
        label="Anzahl Kopien"
        :min="1"
        :max="maxCopies"
        required
        :error="form.errors.copies"
      />

      <div class="space-y-2">
        <UiCheckbox v-model="form.number_names" label="Namen nummerieren" />
        <ul
          class="max-h-40 space-y-0.5 overflow-y-auto rounded-md bg-surface-muted px-3 py-2 text-sm"
          aria-live="polite"
        >
          <li v-if="preview?.names.original">
            <span class="text-ink-muted line-through">{{ item.name }}</span>
            → {{ preview.names.original }}
            <span class="text-ink-muted">· {{ item.number }}, Original</span>
          </li>
          <li v-else>
            {{ item.name }}
            <span class="text-ink-muted">· {{ item.number }}, Original</span>
          </li>
          <li v-for="(name, index) in preview?.names.copies ?? []" :key="index">
            {{ name }} <span class="text-ink-muted">· neue Nummer</span>
          </li>
        </ul>
        <p v-if="preview?.names.error" class="text-sm text-red-600">
          {{ preview.names.error }}
        </p>
        <p v-else-if="item.contents.length" class="text-xs text-ink-muted">
          Der Inhalt behält seine Namen.
        </p>
      </div>

      <UiSelect
        v-model="form.condition_id"
        label="Zustand der Kopien"
        :options="conditions"
        :placeholder="null"
        :error="form.errors.condition_id"
      />

      <fieldset class="space-y-2">
        <legend class="mb-1 text-sm font-medium">Was mitkommt</legend>
        <div class="grid gap-2 sm:grid-cols-2">
          <UiCheckbox
            v-for="option in takeOptions"
            :key="option.value"
            v-model="form.take"
            :value="option.value"
            :label="option.label"
            :description="option.description"
          />
        </div>
        <UiNote tone="info" icon="circle-info">
          Zustand und Fotos kommen mit, der Zustandsverlauf nicht. Nummer,
          Verlauf, Ausleihen und das Etikett bekommt jede Kopie neu.
        </UiNote>
      </fieldset>

      <fieldset v-if="item.contents.length" class="space-y-2">
        <legend class="mb-1 text-sm font-medium">Inhalt mitkopieren</legend>
        <div class="flex gap-2">
          <UiButton
            variant="secondary"
            size="sm"
            @click="form.contents = allKeys"
          >
            Alles
          </UiButton>
          <UiButton variant="secondary" size="sm" @click="form.contents = []">
            Nichts
          </UiButton>
        </div>
        <InventoryDuplicateTree
          v-model:selected="form.contents"
          :items="item.contents"
        />
        <p class="text-xs text-ink-muted">
          Einzelstücke und Boxen werden neu angelegt und liegen in der Kopie.
          Mengenartikel bleiben derselbe Artikel, die Kopie bekommt ihre Menge
          aus dem Eingang; Sollmengen kommen mit.
        </p>
      </fieldset>

      <UiAlert v-if="preview?.short.length" type="warning">
        Im Eingang liegt nicht genug:
        <span v-for="(entry, index) in preview.short" :key="entry.id">
          {{ index ? ", " : "" }}{{ entry.name }} braucht {{ entry.needed }}
          {{ entry.unit ?? "" }}, da sind {{ entry.incoming }}</span
        >. „Trotzdem erstellen“ bucht, was da ist, und setzt in den Kopien die
        Sollmenge. Danach zeigen sie „Mangel“ und „Auffüllen“.
      </UiAlert>
      <UiAlert v-if="tooMany" type="error">
        Das wären {{ preview?.items }} neue Gegenstände, höchstens
        {{ preview?.max_items }} gehen auf einmal.
      </UiAlert>
      <UiAlert v-if="firstError" type="error" :message="firstError" />
      <UiAlert
        v-else-if="previewError"
        type="warning"
        :message="previewError"
      />

      <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-ink-muted">
          Es entstehen <strong>{{ preview?.items ?? "…" }}</strong> neue
          Gegenstände, Mengenartikel zählen nicht mit.
        </p>
        <UiButton
          type="submit"
          :disabled="
            form.processing || loading || (!preview && !previewError) || tooMany
          "
        >
          {{
            preview?.short.length || form.errors.short
              ? "Trotzdem erstellen, Sollmenge festlegen"
              : form.copies === 1
                ? "Kopie anlegen"
                : `${form.copies} Kopien anlegen`
          }}
        </UiButton>
      </div>
    </form>
  </UiModal>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from "vue";
import { useForm, usePage } from "@inertiajs/vue3";

/**
 * "Duplizieren" of an item or a box: number of copies, numbered names, condition, data to take
 * over and the contents to copy (documentation/INVENTORY.md#duplizieren). The server works out
 * the names and what "Eingang" lacks, so the dialog shows the same as the result.
 */
const props = defineProps<{
  item: {
    id: number;
    number: string;
    name: string;
    condition_id: number;
    ean: string | null;
    components: unknown[];
    photos: unknown[];
    place: Place | null;
    home: Place | null;
    contents: ContentsItem[];
  };
  conditions: Option[];
}>();
const emit = defineEmits<{ close: []; done: [] }>();
const page = usePage();
const maxCopies = 50;

const keysOf = (entries: ContentsItem[]): string[] =>
  entries.flatMap((entry) => [entry.key, ...keysOf(entry.contents)]);
const allKeys = keysOf(props.item.contents);

const placeText = (place: Place | null) =>
  place ? [place.code, place.name].filter(Boolean).join(" · ") : undefined;
const takeOptions = computed(() =>
  [
    { value: "place", label: "Ort", description: placeText(props.item.place) },
    {
      value: "home",
      label: "Stammplatz",
      description: placeText(props.item.home),
    },
    { value: "category", label: "Kategorie" },
    { value: "description", label: "Beschreibung" },
    { value: "notes", label: "Notizen" },
    { value: "label_hint", label: "Hinweis auf dem Etikett" },
    {
      value: "photos",
      label: `Fotos (${props.item.photos.length})`,
      show: props.item.photos.length > 0,
    },
    {
      value: "components",
      label: `Bestandteile (${props.item.components.length})`,
      description: "nichts fehlt, gilt als geprüft",
      show: props.item.components.length > 0,
    },
    {
      value: "ean",
      label: "EAN",
      description: `${props.item.ean} · klebt meist am Original`,
      show: !!props.item.ean,
    },
    {
      value: "catalog",
      label: "Freigabe im Verleih",
      show: (page.props.modules as string[]).includes("catalog"),
    },
  ].filter((option) => option.show ?? true),
);

const form = useForm({
  copies: 1 as number | null,
  number_names: true,
  condition_id: props.item.condition_id as number | null,
  // everything but the EAN, which usually sticks to the original
  take: [
    "place",
    "home",
    "category",
    "description",
    "notes",
    "label_hint",
    "photos",
    "components",
    "catalog",
  ] as string[],
  contents: allKeys,
});

type Preview = {
  names: { original: string | null; copies: string[]; error?: string };
  items: number;
  short: {
    id: number;
    name: string;
    unit: string | null;
    needed: number;
    incoming: number;
  }[];
  max_items: number;
};
const preview = ref<Preview | null>(null);
const tooMany = computed(
  () => !!preview.value && preview.value.items > preview.value.max_items,
);
// the condition shows its own error, every other one goes to the alert
const firstError = computed(
  () =>
    form.errors.short ??
    Object.entries(form.errors as Record<string, string | undefined>).find(
      ([key]) => key !== "condition_id",
    )?.[1] ??
    null,
);

const xsrfToken = () =>
  decodeURIComponent(
    document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? "",
  );
let timer: ReturnType<typeof setTimeout> | undefined;
let request = 0;
// while a preview loads, the one shown may belong to other numbers: no submit until it is fresh
const loading = ref(true);
const previewError = ref<string | null>(null);
const loadPreview = () => {
  clearTimeout(timer);
  loading.value = true;
  // a shortage confirmed for other numbers would book more than was shown
  form.clearErrors("short");
  timer = setTimeout(async () => {
    const current = ++request;
    let response: Response | null = null;
    try {
      response = await fetch(
        `/inventory/items/${props.item.id}/duplicate/preview`,
        {
          method: "POST",
          headers: {
            Accept: "application/json",
            "Content-Type": "application/json",
            "X-XSRF-TOKEN": xsrfToken(),
          },
          body: JSON.stringify({
            copies: form.copies ?? 1,
            number_names: form.number_names,
            contents: props.item.contents.length ? form.contents : null,
          }),
        },
      );
    } catch {
      // no connection: handled like a refused answer below
    }
    // an older answer that comes late must not replace a newer one
    if (current !== request) {
      return;
    }
    loading.value = false;
    if (response?.ok) {
      preview.value = await response.json();
      previewError.value = null;
      return;
    }
    // without a preview the server still checks everything when creating
    preview.value = null;
    previewError.value =
      response?.status === 419 || response?.status === 401
        ? "Die Sitzung ist abgelaufen. Lade die Seite neu."
        : "Die Vorschau ließ sich nicht laden. Anlegen geht trotzdem, der Server prüft alles.";
  }, 250);
};
watch(() => [form.copies, form.number_names, form.contents], loadPreview, {
  immediate: true,
});
onBeforeUnmount(() => clearTimeout(timer));

const submit = () =>
  form
    .transform((data) => ({
      ...data,
      contents: props.item.contents.length ? data.contents : null,
      // the dialog showed what "Eingang" lacks for exactly these numbers: the button says "trotzdem"
      short:
        !loading.value &&
        ((preview.value?.short.length ?? 0) > 0 || !!form.errors.short),
    }))
    .post(`/inventory/items/${props.item.id}/duplicate`, {
      preserveScroll: true,
      onSuccess: () => emit("done"),
    });
</script>
