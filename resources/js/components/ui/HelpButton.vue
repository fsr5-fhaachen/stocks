<template>
  <button
    type="button"
    class="inline-flex min-h-[44px] min-w-[44px] shrink-0 items-center justify-center rounded-full text-lg text-ink-muted transition-colors touch-manipulation hover:bg-surface-muted hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-accent [@media(pointer:fine)]:min-h-[32px] [@media(pointer:fine)]:min-w-[32px]"
    :aria-label="`Hilfe: ${title}`"
    :title="`Hilfe: ${title}`"
    @click="open = true"
  >
    <FontAwesomeIcon :icon="['fas', 'circle-question']" />
  </button>

  <UiModal
    v-if="open"
    :title="title"
    size="xl"
    dismissible
    @close="open = false"
  >
    <p v-if="intro" class="text-sm text-ink-muted">{{ intro }}</p>
    <section v-for="group in groups" :key="group.name" class="mt-4">
      <h3
        v-if="group.name"
        class="mb-2 text-xs font-semibold uppercase tracking-wide text-ink-muted"
      >
        {{ group.name }}
      </h3>
      <!-- two columns from tablets on, so the window stays short -->
      <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
        <div
          v-for="entry in group.entries"
          :key="entry.label"
          class="flex gap-3"
        >
          <dt
            class="flex h-8 min-w-[2rem] shrink-0 items-center justify-center rounded-md bg-surface-muted px-1.5 text-sm text-ink-muted ring-1 ring-inset ring-line"
          >
            <FontAwesomeIcon
              v-if="entry.icon"
              :icon="['fas', entry.icon]"
              aria-hidden="true"
            />
            <span v-else class="whitespace-nowrap text-xs font-semibold">{{
              entry.mark
            }}</span>
          </dt>
          <dd class="min-w-0 text-sm leading-snug">
            <span class="block font-medium">{{ entry.label }}</span>
            <span class="block text-ink-muted">{{ entry.text }}</span>
          </dd>
        </div>
      </dl>
    </section>
    <slot />
    <div class="mt-5 flex justify-end">
      <UiButton @click="open = false">Verstanden</UiButton>
    </div>
  </UiModal>
</template>

<script setup lang="ts">
import { computed, ref } from "vue";

export type HelpEntry = {
  // icon of the control (icons.ts), or a short text mark instead (e.g. "6 / 8")
  icon?: string;
  mark?: string;
  label: string;
  text: string;
  // heading the entry is listed under, e.g. "Knöpfe oben"; entries keep their order
  group?: string;
};

/**
 * "?" button for a card or page: opens a window that explains the icons and buttons there, one
 * entry per control (icon, name, what it does and what it is for), grouped under headings and in
 * two columns from tablets on. Big enough for fingers.
 */
const props = withDefaults(
  defineProps<{ title: string; intro?: string | null; entries: HelpEntry[] }>(),
  { intro: null },
);
const open = ref(false);
const groups = computed(() => {
  const result: { name: string; entries: HelpEntry[] }[] = [];
  for (const entry of props.entries) {
    const name = entry.group ?? "";
    const group = result.find((candidate) => candidate.name === name);
    if (group) {
      group.entries.push(entry);
    } else {
      result.push({ name, entries: [entry] });
    }
  }
  return result;
});
</script>
