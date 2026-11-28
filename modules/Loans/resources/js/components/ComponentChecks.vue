<template>
  <div class="rounded-md bg-surface-muted p-2 sm:p-3">
    <!-- sets: only shown at the issue, "Es fehlen" at the return -->
    <template v-if="components.set">
      <p class="px-2 text-xs font-medium text-ink-muted">Bestandteile je Set</p>
      <ul class="mt-1 divide-y divide-line/60">
        <li
          v-for="component in components.list"
          :key="component.id"
          class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-2 py-2"
        >
          <span class="min-w-0 text-sm">
            <span class="tabular-nums text-ink-muted"
              >{{ component.quantity }} ×</span
            >
            {{ component.name }}
          </span>
          <UiNote
            v-if="phase === 'issue' && component.before > 0"
            tone="warning"
            size="xs"
            >fehlt insgesamt {{ component.before }}</UiNote
          >
          <UiStepper
            v-if="phase === 'return'"
            v-model="counts[component.id]"
            label="Es fehlen"
            inline
            :min="0"
            :max="component.max"
            @commit="save(component, $event ?? 0)"
          />
        </li>
      </ul>
    </template>

    <!-- single items and boxes: every component is ticked, what is not ticked counts as missing -->
    <template v-else>
      <div class="flex flex-wrap items-center justify-between gap-2 px-2">
        <p class="text-xs font-medium text-ink-muted">
          Bestandteile ({{ tickedCount }} von {{ components.list.length }}
          abgehakt)
        </p>
        <UiButton
          v-if="tickedCount < components.list.length"
          variant="ghost"
          size="sm"
          icon="check"
          @click="tickAll"
        >
          Alle abhaken
        </UiButton>
      </div>
      <div class="mt-1 space-y-1">
        <UiCheckRow
          v-for="component in components.list"
          :key="component.id"
          :model-value="component.missing !== null"
          :tone="(component.missing ?? 0) > 0 ? 'warning' : 'normal'"
          @update:model-value="
            save(component, $event ? component.before : null)
          "
        >
          <span class="tabular-nums text-ink-muted"
            >{{ component.quantity }} ×</span
          >
          {{ component.name }}
          <template v-if="component.before > 0" #description>
            fehlte {{ phase === "issue" ? "schon" : "bei der Ausgabe" }}:
            {{ component.before }}
          </template>
          <template v-if="component.missing !== null" #actions>
            <UiToggleButton
              :model-value="component.missing > 0"
              variant="warning"
              icon="triangle-exclamation"
              @update:model-value="
                save(component, $event ? Math.max(1, component.before) : 0)
              "
            >
              {{ component.quantity > 1 ? "fehlt etwas" : "fehlt" }}
            </UiToggleButton>
            <UiStepper
              v-if="component.quantity > 1 && component.missing > 0"
              v-model="counts[component.id]"
              label="Es fehlen"
              hide-label
              :min="1"
              :max="component.max"
              unit="fehlen"
              @commit="save(component, $event ?? 1)"
            />
            <UiBadge
              v-if="component.missing > component.before"
              variant="danger"
              >{{ component.missing - component.before }} neu</UiBadge
            >
          </template>
        </UiCheckRow>
      </div>
      <UiNote
        v-if="tickedCount < components.list.length"
        tone="warning"
        size="xs"
        class="mt-1 px-2"
        >Nicht abgehakte Bestandteile gelten als fehlend.</UiNote
      >
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed, reactive, watch } from "vue";

export type ComponentCheck = {
  id: number;
  name: string;
  quantity: number;
  // known missing before (at the issue: at the item, at the return: when it left)
  before: number;
  // ticked with what is missing; null: not ticked
  missing: number | null;
  max: number;
};
export type RowComponents = { set: boolean; list: ComponentCheck[] };

/**
 * Components ("Bestandteile") of a row at the issue or the return (documentation/LOANS.md):
 * single items and boxes are ticked one by one (UiCheckRow), "fehlt" marks what is missing (with a
 * stepper when there are several), sets show their list and get "Es fehlen" at the return. Every
 * change is emitted as missing per component id (null: untick).
 */
const props = defineProps<{
  components: RowComponents;
  phase: "issue" | "return";
}>();
const emit = defineEmits<{ save: [missing: Record<number, number | null>] }>();

// the numbers of the steppers, kept while the server answers
const counts = reactive<Record<number, number | null>>({});
watch(
  () => props.components.list,
  (list) =>
    list.forEach((component) => {
      counts[component.id] = component.missing ?? 0;
    }),
  { immediate: true },
);

const tickedCount = computed(
  () =>
    props.components.list.filter((component) => component.missing !== null)
      .length,
);
const save = (component: ComponentCheck, value: number | null) =>
  emit("save", {
    [component.id]:
      value === null ? null : Math.min(component.max, Math.max(0, value)),
  });
const tickAll = () =>
  emit(
    "save",
    Object.fromEntries(
      props.components.list
        .filter((component) => component.missing === null)
        .map((component) => [component.id, component.before]),
    ),
  );
</script>
