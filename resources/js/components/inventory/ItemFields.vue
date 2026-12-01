<template>
  <div class="grid gap-5 sm:grid-cols-2">
    <UiInput
      v-model="form.name"
      label="Name"
      required
      class="sm:col-span-2"
      :error="errors.name"
    />
    <UiSelect
      v-model="form.category_id"
      label="Kategorie"
      :options="categories"
      placeholder="keine"
    />
    <UiSelect
      v-model="form.kind"
      label="Art"
      :options="kinds"
      :placeholder="null"
    />
    <template v-if="form.kind === 'bulk'">
      <UiStepper
        :model-value="asNumber(form.quantity)"
        label="Menge"
        required
        :disabled="quantityLocked"
        :unit="unitLabel"
        :hint="quantityHint"
        :error="errors.quantity"
        @update:model-value="form.quantity = $event"
      />
      <div>
        <UiSelect
          v-model="form.unit"
          label="Einheit"
          :options="units"
          :placeholder="null"
        />
        <p v-if="errors.unit" class="mt-1 text-sm text-red-600">
          {{ errors.unit }}
        </p>
      </div>
      <UiStepper
        :model-value="asNumber(form.min_quantity)"
        label="Mindestbestand (optional)"
        :min="1"
        :unit="unitLabel"
        hint="Fällt der Gesamtbestand darunter, gilt der Artikel als Mangel. Leer: kein Mindestbestand."
        :error="errors.min_quantity"
        @update:model-value="form.min_quantity = $event"
      />
    </template>
    <!-- components ("Bestandteile"): single items and boxes with the switch, sets by their unit -->
    <div v-if="form.components" class="space-y-3 sm:col-span-2">
      <UiCheckbox
        v-if="form.kind !== 'bulk'"
        v-model="form.has_components"
        label="Hat Bestandteile"
        description="Eine Liste der Teile, die dazugehören, z. B. Werkzeugkoffer oder Kamera mit Akku und Ladegerät. Beim Ausgeben und Zurücknehmen werden sie abgehakt."
      />
      <InventoryComponentsEditor
        v-if="showComponents(form, componentUnits)"
        :rows="form.components"
        :errors="errors"
        :label="
          form.kind === 'bulk' ? 'Bestandteile eines Sets' : 'Bestandteile'
        "
        :hint="
          form.kind === 'bulk'
            ? 'Was zu einem Set gehört. Fehlende Teile werden über alle Sets zusammengezählt.'
            : null
        "
      />
    </div>
    <!-- e.g. "Anzahl gleicher Stücke" of the guided capture -->
    <slot name="kind" />
    <UiSelect
      v-if="conditions"
      v-model="form.condition_id"
      label="Zustand"
      :options="conditions"
      :placeholder="null"
    />

    <!-- release for the public page, only while its module is active -->
    <fieldset v-if="catalogShown" class="space-y-2 sm:col-span-2">
      <legend class="text-sm font-medium">Im Verleih zeigen</legend>
      <UiCheckbox
        v-model="form.catalog_public"
        label="Öffentlich"
        description="Im öffentlichen Verleih auf der Startseite, mit Foto und freien Zeiten."
      />
      <UiCheckbox
        v-model="form.catalog_councils"
        label="Für Fachschaftsräte"
        description="Im Verleih für Fachschaftsräte (mit Passwort). Öffentliches sehen sie ohnehin."
      />
    </fieldset>

    <!-- the guided capture keeps the rarely used fields behind "Mehr" -->
    <div v-if="collapsible" class="sm:col-span-2">
      <button
        type="button"
        class="flex items-center gap-2 text-sm font-medium text-ink-muted hover:text-ink"
        :aria-expanded="moreOpen"
        @click="moreOpen = !moreOpen"
      >
        <FontAwesomeIcon
          :icon="['fas', 'chevron-down']"
          :class="['transition-transform', moreOpen ? 'rotate-180' : '']"
        />
        Mehr
      </button>
    </div>
    <template v-if="!collapsible || moreOpen">
      <UiTextarea
        v-model="form.description"
        label="Beschreibung"
        class="sm:col-span-2"
        :error="errors.description"
      />
      <UiTextarea
        v-model="form.notes"
        label="Notiz"
        class="sm:col-span-2"
        :rows="2"
        :error="errors.notes"
      />
      <slot name="more" />
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { usePage } from "@inertiajs/vue3";
import { showComponents } from "../../composables/useItemComponents";

/**
 * Fields of an item shared by the item form and the guided capture: name, category, kind with
 * quantity and unit, condition (new items), release for the public page, description and notes.
 */
export type ItemFieldsForm = {
  name: string;
  category_id: number | string | null;
  kind: string;
  quantity: number | string | null;
  unit: string | number | null;
  // bulk items: minimum stock ("Mindestbestand")
  min_quantity?: number | string | null;
  condition_id: number | string | null;
  description: string;
  notes: string;
  // release for the public page (module "catalog"); without them the fields show none
  catalog_public?: boolean;
  catalog_councils?: boolean;
  // components ("Bestandteile"); without the list the fields show none
  has_components?: boolean;
  components?: { name: string; quantity: number | string }[];
};

const props = withDefaults(
  defineProps<{
    errors: Partial<Record<string, string>>;
    categories: Option[];
    kinds: Option[];
    units: Option[];
    // only for new items; existing ones change it with "Zustand ändern"
    conditions?: Option[] | null;
    quantityHint?: string | null;
    // existing bulk item: the quantity follows its places, not the form
    quantityLocked?: boolean;
    // description and notes behind "Mehr"
    collapsible?: boolean;
    // units whose bulk items are sets with components
    componentUnits?: string[];
  }>(),
  {
    componentUnits: () => [],
    conditions: null,
    quantityHint: null,
    quantityLocked: false,
    collapsible: false,
  },
);

// the form object of the page; the fields change it in place (the page passes it with :form)
const form = defineModel<ItemFieldsForm>("form", { required: true });

// the steppers take numbers; older forms (sessionStorage, server) may still hold text
const asNumber = (value: number | string | null | undefined) =>
  value === null || value === undefined || value === "" ? null : Number(value);
// the chosen unit beside the numbers ("Stück", "m")
const unitLabel = computed(
  () =>
    props.units.find(
      (option) => String(option.value) === String(form.value.unit),
    )?.label ?? null,
);

const page = usePage<SharedProps>();
const catalogShown = computed(
  () =>
    form.value.catalog_public !== undefined &&
    (page.props.modules ?? []).includes("catalog"),
);

// open from the start if something hidden is already filled in or wrong
const moreOpen = ref(
  !!(form.value.description || form.value.notes) ||
    !!(props.errors.description || props.errors.notes),
);
// e.g. a description taken from a product database is shown, not hidden
watch(
  () => form.value.description,
  (value) => {
    if (value) {
      moreOpen.value = true;
    }
  },
);
</script>
