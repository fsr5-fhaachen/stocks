<template>
  <UiCard title="Bestandteile">
    <template v-if="canCheck" #actions>
      <UiButton
        variant="secondary"
        size="sm"
        icon="list-check"
        @click="open = true"
      >
        {{ set ? "Fehlende eintragen" : "Prüfen" }}
      </UiButton>
    </template>
    <UiAlert v-if="!set && !complete" variant="warning" class="mb-4">
      {{
        missingTotal > 0
          ? "Es fehlen Teile."
          : "Seit dem letzten Fehlen nicht als vollständig geprüft."
      }}
    </UiAlert>
    <ul class="divide-y divide-line">
      <li
        v-for="component in components"
        :key="component.id"
        class="flex items-baseline justify-between gap-3 py-2 first:pt-0 last:pb-0"
      >
        <span class="min-w-0">
          <span class="tabular-nums text-ink-muted"
            >{{ component.quantity }} ×</span
          >
          {{ component.name }}
        </span>
        <span
          v-if="component.missing > 0"
          class="shrink-0 text-sm font-medium text-red-600"
        >
          {{ set ? "fehlt insgesamt" : "fehlt" }}: {{ component.missing }}
        </span>
      </li>
    </ul>
    <p v-if="set" class="mt-3 text-sm text-ink-muted">
      Gilt je Set. Fehlende Teile zählen über alle {{ quantity }} Sets.
    </p>
    <p v-else-if="checkedAt" class="mt-3 text-sm text-ink-muted">
      Zuletzt vollständig geprüft:
      <UiDateTime :value="checkedAt" />
    </p>
  </UiCard>

  <UiModal
    v-if="open"
    :title="set ? 'Fehlende Teile' : 'Bestandteile prüfen'"
    @close="open = false"
  >
    <form class="space-y-4" @submit.prevent="submit">
      <p class="text-sm text-ink-muted">
        {{
          set
            ? "Wie viele fehlen über alle Sets zusammen? 0, wenn wieder aufgefüllt."
            : "Was fehlt? Fehlt nichts, gilt der Gegenstand als vollständig geprüft."
        }}
      </p>
      <!-- per component: sets get a number, single items "fehlt" (with a number when there are several) -->
      <ul class="divide-y divide-line">
        <li
          v-for="component in components"
          :key="component.id"
          class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 py-2 first:pt-0 last:pb-0"
        >
          <span class="min-w-0 break-words">
            <span class="tabular-nums text-ink-muted"
              >{{ component.quantity }} ×</span
            >
            {{ component.name }}
            <span
              v-if="form.errors[`missing.${component.id}`]"
              class="block text-sm text-red-600"
            >
              {{ form.errors[`missing.${component.id}`] }}
            </span>
          </span>
          <UiStepper
            v-if="set"
            v-model="form.missing[component.id]"
            :label="`${component.name}: es fehlen insgesamt`"
            hide-label
            :min="0"
            :max="maxMissing(component)"
            unit="fehlen"
            required
          />
          <div v-else class="flex flex-wrap items-center gap-2">
            <UiToggleButton
              :model-value="(form.missing[component.id] ?? 0) > 0"
              variant="warning"
              icon="triangle-exclamation"
              @update:model-value="form.missing[component.id] = $event ? 1 : 0"
            >
              {{ component.quantity > 1 ? "fehlt etwas" : "fehlt" }}
            </UiToggleButton>
            <UiStepper
              v-if="
                component.quantity > 1 && (form.missing[component.id] ?? 0) > 0
              "
              v-model="form.missing[component.id]"
              :label="`${component.name}: es fehlen`"
              hide-label
              :min="1"
              :max="component.quantity"
              unit="fehlen"
              required
            />
          </div>
        </li>
      </ul>
      <div class="flex flex-wrap gap-2">
        <UiButton
          v-if="!set"
          type="button"
          variant="secondary"
          class="flex-1"
          :disabled="form.processing"
          @click="complete_()"
        >
          Vollständig
        </UiButton>
        <UiButton type="submit" class="flex-1" :disabled="form.processing">
          Speichern
        </UiButton>
      </div>
    </form>
  </UiModal>
</template>

<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import { computed, ref, watch } from "vue";

/**
 * Components ("Bestandteile") of an item on its page, with "Prüfen": single items and boxes are
 * complete only when nothing is missing and they were checked since; at bulk sets the missing
 * numbers count over all sets.
 */
const props = defineProps<{
  itemId: number;
  components: ItemComponentEntry[];
  // bulk item: a set, the list is one set
  set: boolean;
  quantity: number;
  complete: boolean;
  checkedAt: string | null;
  canCheck: boolean;
}>();

const { url } = useSurface();
const open = ref(false);
const missingTotal = computed(() =>
  props.components.reduce((sum, component) => sum + component.missing, 0),
);

const current = () =>
  Object.fromEntries(
    props.components.map((component) => [component.id, component.missing]),
  ) as Record<number, number | null>;
const form = useForm({ missing: current() });
// most that can be missing (App\Support\Inventory\ItemComponents::maxMissing): at a set over all sets
const maxMissing = (component: ItemComponentEntry) =>
  props.set ? component.quantity * props.quantity : component.quantity;
watch(open, (value) => {
  if (value) {
    form.missing = current();
    form.clearErrors();
  }
});

const submit = () =>
  form
    .transform((data) => ({
      missing: Object.fromEntries(
        Object.entries(data.missing).map(([id, value]) => [
          id,
          Number(value) || 0,
        ]),
      ),
    }))
    .post(url(`/inventory/items/${props.itemId}/components/check`), {
      preserveScroll: true,
      onSuccess: () => (open.value = false),
    });

const complete_ = () => {
  form.missing = Object.fromEntries(
    props.components.map((component) => [component.id, 0]),
  );
  submit();
};
</script>
