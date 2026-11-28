<template>
  <UiPageHeader
    :title="form.name || 'Vorlage'"
    :description="`Etikettenvorlage · ${targetLabel}`"
  >
    <UiButton variant="secondary" icon="chevron-left" href="/labels/templates">
      Alle Vorlagen
    </UiButton>
    <UiButton icon="check" :disabled="form.processing" @click="save"
      >Speichern</UiButton
    >
  </UiPageHeader>

  <UiAlert v-if="errorList.length" type="error" class="mb-4">
    {{ errorList.join(" ") }}
  </UiAlert>

  <LabelsEditor
    v-model="design"
    :data="samples[form.target]"
    :variables="variables[form.target]"
    :logo-url="logoUrl"
    :printer="printer"
    can-upload
  >
    <template #aside>
      <UiCard title="Vorlage">
        <div class="space-y-4">
          <UiInput
            v-model="form.name"
            label="Name"
            required
            :error="form.errors.name"
          />
          <UiSelect
            v-model="form.target"
            label="Art"
            :options="targets"
            :placeholder="null"
            hint="Die Art bestimmt, welche Variablen es gibt."
          />
          <UiSelect
            v-if="sizes.length"
            v-model="sizeChoice"
            label="Etikettengröße"
            :options="sizeOptions"
            placeholder="Eigene Größe"
          />
          <div
            class="grid grid-cols-[repeat(auto-fill,minmax(9rem,1fr))] gap-3"
          >
            <UiStepper
              :model-value="design.width_mm"
              label="Breite"
              unit="mm"
              :min="5"
              :step="0.5"
              required
              :error="form.errors.width_mm"
              @update:model-value="design.width_mm = $event || design.width_mm"
            />
            <UiStepper
              :model-value="design.height_mm"
              label="Höhe"
              unit="mm"
              :min="5"
              :step="0.5"
              required
              :error="form.errors.height_mm"
              @update:model-value="
                design.height_mm = $event || design.height_mm
              "
            />
          </div>
          <UiCheckbox
            v-model="form.is_default"
            label="Standard"
            :description="`Beim Drucken für „${targetLabel}“ vorausgewählt.`"
          />
          <UiSelect
            v-model="printerId"
            label="Vorschau und Testdruck für"
            :options="printerOptions"
            placeholder="Bildschirm"
          />
          <p class="text-sm text-ink-muted">
            Beispiel: {{ samples[form.target].title }}. Ein Element auswählen,
            um es zu bearbeiten.
          </p>
        </div>
      </UiCard>
      <!-- test print of the unsaved template with invented data, nothing counts as printed -->
      <UiCard title="Testdruck">
        <div class="space-y-3">
          <p class="text-sm text-ink-muted">
            Druckt die Vorlage, wie sie gerade in der Vorschau steht, mit
            erfundenen Daten (Code TEST). Nichts wird als gedruckt vermerkt.
          </p>
          <p v-if="!printer" class="text-sm text-ink-muted">
            Erst oben einen Drucker wählen.
          </p>
          <template v-else-if="printer.driver === 'niimbot'">
            <template v-if="connections.length">
              <UiButton
                v-for="connection in connections"
                v-show="!connected"
                :key="connection"
                variant="secondary"
                class="w-full"
                :disabled="busy"
                @click="connectPrinter(connection)"
              >
                {{
                  connection === "bluetooth"
                    ? "Per Bluetooth verbinden"
                    : "Per USB verbinden"
                }}
              </UiButton>
              <UiButton
                v-if="connected"
                class="w-full"
                icon="print"
                :disabled="busy"
                @click="printNiimbot"
              >
                Testdruck
              </UiButton>
            </template>
            <LabelsDirectPrintHint v-else />
            <UiButton
              :variant="connections.length ? 'secondary' : 'primary'"
              class="w-full"
              icon="download"
              :disabled="busy"
              @click="downloadPng"
            >
              Testetikett als Bild
            </UiButton>
          </template>
          <UiButton
            v-else
            class="w-full"
            icon="print"
            :disabled="busy"
            @click="printOnPaper"
          >
            Testdruck
          </UiButton>
          <p v-if="printError" class="text-sm text-red-600">
            {{ printError }}
          </p>
          <p v-if="printed" class="text-sm text-green-700 dark:text-green-400">
            {{ printed }}
          </p>
        </div>
      </UiCard>
    </template>
  </LabelsEditor>
</template>

<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useForm, usePage } from "@inertiajs/vue3";

/**
 * Editor of a label template. A sample of the inventory fills the variables, so long names show
 * whether they fit. "Testdruck" prints the unsaved template with invented data on the chosen
 * printer, the same ways as the print page (useLabelPrinting).
 */
const props = defineProps<{
  template: LabelTemplate;
  targets: { value: LabelTargetName; label: string }[];
  variables: Record<LabelTargetName, string[]>;
  sizes: { label: string; width: number; height: number }[];
  samples: Record<LabelTargetName, LabelData>;
  // invented, code TEST
  testSamples: Record<LabelTargetName, LabelData>;
  printers: PrinterData[];
  logoUrl: string | null;
}>();

const page = usePage<SharedProps>();

const design = ref({
  width_mm: props.template.width_mm,
  height_mm: props.template.height_mm,
  elements: JSON.parse(JSON.stringify(props.template.elements)),
});
const form = useForm({
  name: props.template.name,
  target: props.template.target,
  is_default: props.template.is_default,
});

const targetLabel = computed(
  () =>
    props.targets.find((target) => target.value === form.target)?.label ?? "",
);

// sizes of the printers
const sizeOptions = computed(() =>
  props.sizes.map((entry, index) => ({ value: index, label: entry.label })),
);
const sizeChoice = ref<number | null>(
  props.sizes.findIndex(
    (entry) =>
      entry.width === design.value.width_mm &&
      entry.height === design.value.height_mm,
  ),
);
if (sizeChoice.value === -1) {
  sizeChoice.value = null;
}
watch(sizeChoice, (index) => {
  if (index !== null && props.sizes[index]) {
    design.value.width_mm = props.sizes[index].width;
    design.value.height_mm = props.sizes[index].height;
  }
});

// preview in black and white of a niimbot printer
const printerOptions = computed(() =>
  props.printers.map((printer) => ({ value: printer.id, label: printer.name })),
);
const printerId = ref<number | null>(null);
const printer = computed(
  () => props.printers.find((entry) => entry.id === printerId.value) ?? null,
);

const {
  busy,
  printError,
  printed,
  printOnPaper,
  downloadPng,
  connections,
  connected,
  connectPrinter,
  printNiimbot,
} = useLabelPrinting(
  printer,
  () => props.logoUrl,
  () => [
    {
      template: design.value,
      data: props.testSamples[form.target],
      name: "TEST",
    },
  ],
  () => 1,
);

const errorList = computed(() =>
  Object.entries(page.props.errors ?? {})
    .filter(([key]) => key.startsWith("elements"))
    .map(([, message]) => message),
);

const save = () =>
  form
    .transform((data) => ({ ...data, ...design.value }))
    .put(`/labels/templates/${props.template.id}`, {
      preserveScroll: true,
      preserveState: true,
    });
</script>
