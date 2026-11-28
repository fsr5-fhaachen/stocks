<template>
  <div class="space-y-2">
    <p class="text-sm font-medium">{{ label }}</p>
    <p v-if="hint" class="text-sm text-ink-muted">{{ hint }}</p>
    <!-- one line per component on wide screens; on phones the name on top, number and buttons below -->
    <ul v-if="rows.length" class="space-y-2">
      <li
        v-for="(row, index) in rows"
        :key="index"
        class="flex flex-wrap items-center gap-2 rounded-md bg-surface-muted p-2 sm:bg-transparent sm:p-0"
      >
        <UiStepper
          :model-value="Number(row.quantity) || 1"
          :label="`Anzahl ${index + 1}`"
          hide-label
          :min="1"
          required
          @update:model-value="row.quantity = $event ?? 1"
        />
        <span class="hidden text-ink-muted sm:inline">×</span>
        <input
          v-model="row.name"
          type="text"
          maxlength="100"
          placeholder="z. B. Hammer"
          :aria-label="`Bezeichnung ${index + 1}`"
          class="order-first min-h-[44px] w-full rounded-md border-0 bg-surface py-1.5 text-ink ring-1 ring-inset ring-line sm:order-none sm:w-auto sm:min-w-0 sm:flex-1 [@media(pointer:fine)]:min-h-[36px]"
        />
        <div class="ml-auto flex shrink-0 items-center">
          <UiButton
            type="button"
            variant="ghost"
            size="sm"
            icon="chevron-up"
            :class="touchButton"
            :disabled="index === 0"
            :aria-label="`${row.name || 'Zeile'} nach oben`"
            @click="move(index, -1)"
          />
          <UiButton
            type="button"
            variant="ghost"
            size="sm"
            icon="chevron-down"
            :class="touchButton"
            :disabled="index === rows.length - 1"
            :aria-label="`${row.name || 'Zeile'} nach unten`"
            @click="move(index, 1)"
          />
          <UiButton
            type="button"
            variant="ghost"
            size="sm"
            icon="xmark"
            :class="touchButton"
            :aria-label="`${row.name || 'Zeile'} entfernen`"
            @click="rows.splice(index, 1)"
          />
        </div>
        <p
          v-if="
            errors[`components.${index}.name`] ||
            errors[`components.${index}.quantity`]
          "
          class="w-full text-sm text-red-600"
        >
          {{
            errors[`components.${index}.name`] ??
            errors[`components.${index}.quantity`]
          }}
        </p>
      </li>
    </ul>
    <p v-if="errors.components" class="text-sm text-red-600">
      {{ errors.components }}
    </p>
    <UiButton
      type="button"
      variant="secondary"
      size="sm"
      icon="plus"
      @click="rows.push({ quantity: 1, name: '' })"
    >
      Bestandteil hinzufügen
    </UiButton>
  </div>
</template>

<script setup lang="ts">
/**
 * List of components ("Bestandteile") of an item: lines "quantity × name" to add, remove and
 * move. Changes the array of the form in place.
 */
const props = withDefaults(
  defineProps<{
    rows: { name: string; quantity: number | string }[];
    errors: Partial<Record<string, string>>;
    label?: string;
    hint?: string | null;
  }>(),
  { label: "Bestandteile", hint: null },
);

// buttons big enough for fingers, smaller with a mouse
const touchButton =
  "min-h-[44px] min-w-[44px] justify-center [@media(pointer:fine)]:min-h-0 [@media(pointer:fine)]:min-w-0";

const move = (index: number, step: number) => {
  const [row] = props.rows.splice(index, 1);
  props.rows.splice(index + step, 0, row);
};
</script>
