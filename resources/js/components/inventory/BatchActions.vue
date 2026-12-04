<template>
  <!-- on phones fixed above the bar at the bottom (the list leaves room for it), on wider screens
       above the list, sticking to the top while scrolling -->
  <div
    v-if="selected.length"
    role="region"
    aria-label="Auswahl"
    class="fixed inset-x-4 bottom-[calc(var(--bottom-bar)+env(safe-area-inset-bottom)+0.5rem)] z-10 space-y-2 rounded-lg bg-surface/95 p-3 shadow ring-1 ring-line backdrop-blur lg:sticky lg:inset-x-auto lg:top-4 lg:bottom-auto lg:mb-4"
  >
    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
      <span class="text-sm font-semibold" aria-live="polite"
        >{{ selected.length }} ausgewählt</span
      >
      <UiButton variant="ghost" size="sm" @click="selected = []">
        Auswahl aufheben
      </UiButton>
    </div>
    <div class="flex flex-wrap gap-2">
      <UiButton
        v-if="can('labels.print')"
        variant="secondary"
        size="sm"
        icon="tag"
        :href="`/labels/print?items=${selected.join(',')}`"
      >
        Etiketten drucken
      </UiButton>
      <UiButton
        v-if="canRelease"
        variant="secondary"
        size="sm"
        icon="globe"
        @click="$emit('release')"
      >
        Freigabe setzen
      </UiButton>
      <UiButton
        v-for="action in actions"
        :key="action.key"
        variant="secondary"
        size="sm"
        :icon="action.icon"
        @click="open(action.key)"
      >
        {{ action.label }}
      </UiButton>
    </div>
  </div>

  <UiModal v-if="current" :title="title" @close="current = null">
    <form class="space-y-5" @submit.prevent="submit()">
      <p class="text-sm text-ink-muted">
        Gilt für {{ selected.length }}
        {{ selected.length === 1 ? "Gegenstand" : "Gegenstände" }}. Was nicht
        geht, wird übersprungen und danach genannt.
      </p>

      <template v-if="current === 'duplicate'">
        <UiStepper
          v-model="form.copies"
          label="Kopien je Gegenstand"
          :min="1"
          :max="50"
          required
          :error="form.errors.copies"
        />
        <UiCheckbox
          v-model="form.number_names"
          label="Namen nummerieren"
          description="Je Gegenstand wie am Gegenstand selbst: das Original wird „Name 1“, die Kopien bekommen die freien Zahlen."
        />
        <UiCheckbox
          v-model="form.with_contents"
          label="Inhalt von Boxen mitkopieren"
          description="Ganz oder gar nicht; einzelne Teile abwählen geht am Gegenstand."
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
            />
          </div>
        </fieldset>
        <UiNote tone="info" icon="circle-info">
          Zustand wie das jeweilige Original, ohne Zustandsverlauf.
          Mengenartikel lassen sich nicht duplizieren.
        </UiNote>
      </template>

      <template v-else-if="current === 'move'">
        <InventoryMoveTargetSwitch v-model="form.mode" />
        <InventoryPlaceInput
          v-model="form.target_code"
          label="Ziel"
          required
          :error="form.errors.target_code ?? form.errors.mode"
        />
      </template>

      <UiSelect
        v-else-if="current === 'category'"
        v-model="form.category_id"
        label="Kategorie"
        :options="categories"
        placeholder="Keine Kategorie"
        :error="form.errors.category_id"
      />

      <template v-else-if="current === 'condition'">
        <UiSelect
          v-model="form.condition_id"
          label="Neuer Zustand"
          :options="conditions"
          :placeholder="null"
          :error="form.errors.condition_id"
        />
        <UiInput
          v-model="form.reason"
          label="Grund (für alle gleich)"
          required
          :error="form.errors.reason"
        />
      </template>

      <UiSegmented
        v-else-if="current === 'no-label'"
        v-model="form.no_label"
        label="Etikett"
        :options="[
          { value: 'on', label: 'Kein Etikett nötig' },
          { value: 'off', label: 'Braucht doch eins' },
        ]"
      />

      <template v-else-if="current === 'retire'">
        <UiSelect
          v-model="form.reason"
          label="Grund"
          :options="retireReasons"
          :placeholder="null"
          :error="form.errors.reason"
        />
        <UiInput
          v-model="form.note"
          label="Notiz (optional)"
          :error="form.errors.note"
        />
        <p class="text-xs text-ink-muted">
          Mengenartikel, Verliehenes, Gebuchtes und Boxen mit Inhalt werden
          übersprungen.
        </p>
      </template>

      <p v-else-if="current === 'delete'" class="text-sm">
        Gelöscht wird nur, was noch keine Geschichte hat (versehentlich
        angelegt). Alles andere bleibt und lässt sich nur ausmustern.
      </p>

      <UiAlert v-if="firstError" type="error" :message="firstError" />
      <UiButton
        v-if="form.errors.short"
        type="button"
        class="w-full"
        :disabled="form.processing"
        @click="submit(true)"
      >
        Trotzdem erstellen, Sollmenge festlegen
      </UiButton>
      <UiButton
        v-else
        type="submit"
        class="w-full"
        :variant="
          current === 'delete' || current === 'retire' ? 'danger' : 'primary'
        "
        :disabled="form.processing"
      >
        {{ submitLabel }}
      </UiButton>
    </form>
  </UiModal>
</template>

<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useForm, usePage } from "@inertiajs/vue3";

/**
 * Bar of the items chosen in the list with their actions (documentation/INVENTORY.md#mehrfachaktionen):
 * labels, release, duplicate, move, category, condition, "Kein Etikett nötig", retire, delete.
 * Each action goes to App\Http\Controllers\Inventory\ItemBatchController; what does not work for
 * an item is skipped and named in the message afterwards.
 */
type Action =
  | "duplicate"
  | "move"
  | "category"
  | "condition"
  | "no-label"
  | "retire"
  | "delete";

const props = defineProps<{
  categories: Option[];
  conditions: Option[];
  retireReasons: Option[];
  canRelease: boolean;
}>();
defineEmits<{ release: [] }>();
const selected = defineModel<number[]>("selected", { required: true });
const { can } = usePermissions();
const page = usePage();

const all: {
  key: Action;
  label: string;
  icon: string;
  permission: string;
}[] = [
  {
    key: "duplicate",
    label: "Duplizieren",
    icon: "copy",
    permission: "inventory.edit",
  },
  {
    key: "move",
    label: "Umlagern",
    icon: "right-left",
    permission: "inventory.move",
  },
  {
    key: "category",
    label: "Kategorie ändern",
    icon: "layer-group",
    permission: "inventory.edit",
  },
  {
    key: "condition",
    label: "Zustand ändern",
    icon: "triangle-exclamation",
    permission: "inventory.move",
  },
  {
    key: "no-label",
    label: "Kein Etikett nötig",
    icon: "tag",
    permission: "inventory.edit",
  },
  {
    key: "retire",
    label: "Ausmustern",
    icon: "box-archive",
    permission: "inventory.retire",
  },
  {
    key: "delete",
    label: "Löschen",
    icon: "trash",
    permission: "inventory.retire",
  },
];
const actions = computed(() => all.filter((action) => can(action.permission)));

const takeOptions = computed(() =>
  [
    { value: "place", label: "Ort" },
    { value: "home", label: "Stammplatz" },
    { value: "category", label: "Kategorie" },
    { value: "description", label: "Beschreibung" },
    { value: "notes", label: "Notizen" },
    { value: "label_hint", label: "Hinweis auf dem Etikett" },
    { value: "photos", label: "Fotos" },
    { value: "components", label: "Bestandteile" },
    { value: "ean", label: "EAN" },
    {
      value: "catalog",
      label: "Freigabe im Verleih",
      show: (page.props.modules as string[]).includes("catalog"),
    },
  ].filter((option) => option.show ?? true),
);

const fresh = () => ({
  copies: 1 as number | null,
  number_names: true,
  with_contents: true,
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
  mode: "place" as "place" | "home" | "both",
  target_code: "",
  category_id: null as number | null,
  condition_id: null as number | null,
  reason: "",
  note: "",
  // "on": "Kein Etikett nötig", "off": needs one again
  no_label: "on" as string,
});
const form = useForm(fresh());
const current = ref<Action | null>(null);
const open = (action: Action) => {
  form.defaults(fresh());
  form.reset();
  form.clearErrors();
  // a retire reason must be one of the list, the condition reason is free text
  form.reason = action === "retire" ? "defective" : "";
  // the select shows no empty choice: start with the first condition
  form.condition_id =
    (props.conditions[0]?.value as number | undefined) ?? null;
  current.value = action;
};

const title = computed(
  () => all.find((action) => action.key === current.value)?.label ?? "",
);
const submitLabel = computed(
  () =>
    ({
      duplicate: "Kopien anlegen",
      move: "Umlagern",
      category: "Speichern",
      condition: "Speichern",
      "no-label": "Speichern",
      retire: "Ausmustern",
      delete: "Löschen",
    })[current.value ?? "category"],
);
// fields that show their own error; any other error (also of a select, which shows none) goes
// to the alert, so a refused request never stays silent
const shown: Partial<Record<Action, string[]>> = {
  duplicate: ["copies"],
  move: ["target_code", "mode"],
  category: ["category_id"],
  condition: ["condition_id", "reason"],
  retire: ["reason", "note"],
};
const firstError = computed(() => {
  const errors = form.errors as Record<string, string | undefined>;
  const own = shown[current.value ?? "delete"] ?? [];
  return (
    errors.short ??
    errors.ids ??
    errors.item ??
    Object.entries(errors).find(([key]) => !own.includes(key))?.[1] ??
    null
  );
});

// a shortage confirmed for other numbers would book more than was shown
watch(
  () => [form.copies, form.with_contents],
  () => form.clearErrors("short"),
);

// only the fields of the action go to the server
const fields: Record<Action, string[]> = {
  duplicate: ["copies", "number_names", "with_contents", "take"],
  move: ["mode", "target_code"],
  category: ["category_id"],
  condition: ["condition_id", "reason"],
  "no-label": ["no_label"],
  retire: ["reason", "note"],
  delete: [],
};
const submit = (short = false) => {
  const action = current.value;
  if (!action) {
    return;
  }
  form
    .transform((data) => ({
      ids: selected.value,
      ...Object.fromEntries(
        fields[action].map((key) => [key, data[key as keyof typeof data]]),
      ),
      ...(action === "duplicate" ? { short } : {}),
      ...(action === "no-label" ? { no_label: data.no_label === "on" } : {}),
    }))
    .post(`/inventory/batch/${action}`, {
      preserveScroll: true,
      onSuccess: () => {
        current.value = null;
        selected.value = [];
      },
    });
};
</script>
