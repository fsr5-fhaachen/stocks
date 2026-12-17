<template>
  <Combobox v-slot="{ open }" v-model="model" as="div" nullable>
    <ComboboxLabel class="block text-sm font-medium">{{ label }}</ComboboxLabel>
    <div class="relative mt-1">
      <ComboboxInput
        :class="[
          'w-full rounded-md border-0 bg-surface py-2 pl-3 pr-16 text-ink shadow-sm ring-1 ring-inset placeholder:text-ink-muted focus:ring-2 focus:ring-inset focus:ring-accent sm:text-sm',
          error ? 'ring-red-500' : 'ring-line',
        ]"
        :display-value="(value) => labelOf(value as Value | null)"
        :placeholder="placeholder"
        :aria-describedby="error || hint ? `${id}-help` : undefined"
        autocomplete="off"
        @change="query = $event.target.value"
        @click="!open && openButton?.$el.click()"
      />
      <button
        v-if="model !== null"
        type="button"
        class="absolute inset-y-0 right-8 grid w-8 place-items-center text-ink-muted hover:text-ink"
        :aria-label="`${label} leeren`"
        @click="model = null"
      >
        <FontAwesomeIcon :icon="['fas', 'xmark']" />
      </button>
      <ComboboxButton
        ref="openButton"
        class="absolute inset-y-0 right-0 grid w-9 place-items-center text-ink-muted"
        :aria-label="`${label} öffnen`"
      >
        <FontAwesomeIcon :icon="['fas', 'chevron-down']" class="h-3 w-3" />
      </ComboboxButton>
    </div>
    <!-- in the flow of the page, not floating: windows (UiModal) cut off what sticks out -->
    <ComboboxOptions
      class="mt-1 max-h-60 overflow-y-auto rounded-md bg-surface py-1 text-sm shadow-sm ring-1 ring-line focus:outline-none"
    >
      <p
        v-if="searching || !shown.length"
        class="px-3 py-2 text-ink-muted"
        aria-live="polite"
      >
        {{ searching ? "Sucht …" : emptyText }}
      </p>
      <p
        v-else-if="!query.trim() && search"
        class="px-3 pb-1 pt-1 text-xs text-ink-muted"
      >
        Vorschläge. Tippe, um alle zu durchsuchen.
      </p>
      <ComboboxOption
        v-for="option in shown"
        :key="option.value"
        v-slot="{ active, selected }"
        :value="option.value"
        as="template"
      >
        <li
          :class="[
            'flex cursor-pointer items-center justify-between gap-2 px-3 py-2',
            active ? 'bg-surface-muted' : '',
          ]"
        >
          <span class="min-w-0">{{ option.label }}</span>
          <FontAwesomeIcon
            v-if="selected"
            :icon="['fas', 'check']"
            class="shrink-0 text-accent"
          />
        </li>
      </ComboboxOption>
    </ComboboxOptions>
    <p
      v-if="error || hint"
      :id="`${id}-help`"
      :class="['mt-1 text-sm', error ? 'text-red-600' : 'text-ink-muted']"
    >
      {{ error ?? hint }}
    </p>
  </Combobox>
</template>

<script setup lang="ts">
import { computed, ref, useId, watch } from "vue";
import {
  Combobox,
  ComboboxButton,
  ComboboxInput,
  ComboboxLabel,
  ComboboxOption,
  ComboboxOptions,
} from "@headlessui/vue";

type Value = Option["value"];

/**
 * Choice from a list that may grow without end (e.g. earlier events): a text field that offers
 * "options" as suggestions and, while typing, asks "search" (usually the server) for matches.
 * Without "search" it filters the options itself. The list sits in the flow of the page, so it
 * also works at the bottom of a window.
 */
const props = withDefaults(
  defineProps<{
    label: string;
    options: Option[];
    search?: ((query: string) => Promise<Option[]>) | null;
    placeholder?: string;
    hint?: string | null;
    error?: string | null;
    emptyText?: string;
  }>(),
  {
    search: null,
    placeholder: "Suchen …",
    hint: null,
    error: null,
    emptyText: "Nichts gefunden.",
  },
);

const model = defineModel<Value | null>({ default: null });
const id = useId();
const query = ref("");
// a tap into the field shows the suggestions, not only the arrow
const openButton = ref<{ $el: HTMLElement } | null>(null);
const found = ref<Option[]>([]);
const searching = ref(false);
// labels of every option seen, so the chosen one keeps its label after a new search
const known = new Map<Value, string>();
const remember = (options: Option[]) =>
  options.forEach((option) => known.set(option.value, option.label));
remember(props.options);

const labelOf = (value: Value | null) =>
  value === null ? "" : (known.get(value) ?? "");

const shown = computed(() => {
  const text = query.value.trim().toLowerCase();
  if (!text) {
    return props.options;
  }
  return props.search
    ? found.value
    : props.options.filter((option) =>
        option.label.toLowerCase().includes(text),
      );
});

let timer: number | undefined;
let asked = 0;
watch(query, (text) => {
  window.clearTimeout(timer);
  if (!props.search || !text.trim()) {
    searching.value = false;
    return;
  }
  searching.value = true;
  timer = window.setTimeout(async () => {
    const ticket = ++asked;
    const options = await props.search!(text.trim());
    // an older answer that arrives late must not replace the newer one
    if (ticket === asked) {
      remember(options);
      found.value = options;
      searching.value = false;
    }
  }, 250);
});
</script>
