<template>
  <div
    class="flex flex-col overflow-hidden rounded-lg bg-surface ring-1 ring-line"
  >
    <Link :href="href" class="block aspect-[4/3] bg-surface-muted">
      <img
        v-if="entry.photo"
        :src="entry.photo"
        :alt="entry.name"
        loading="lazy"
        class="h-full w-full object-cover"
      />
      <div
        v-else
        class="flex h-full items-center justify-center text-ink-muted"
      >
        <FontAwesomeIcon
          :icon="entry.kind === 'box' ? 'box' : 'cubes'"
          size="2x"
        />
      </div>
    </Link>
    <div class="flex flex-1 flex-col gap-2 p-3">
      <div class="min-w-0 flex-1">
        <Link :href="href" class="line-clamp-2 font-medium hover:underline">{{
          entry.name
        }}</Link>
        <p v-if="entry.category" class="truncate text-xs text-ink-muted">
          {{ entry.category }}
        </p>
      </div>
      <div class="flex items-center justify-between gap-2">
        <UiBadge :variant="badgeVariant">{{ amount }}</UiBadge>
        <button
          type="button"
          class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-accent text-white hover:bg-accent-hover disabled:opacity-40"
          :aria-label="`${entry.name} zur Anfrage hinzufügen`"
          :disabled="entry.free === 0 || chosen >= max"
          @click="$emit('add')"
        >
          <FontAwesomeIcon icon="plus" />
          <span v-if="chosen" class="sr-only">, {{ chosen }} gewählt</span>
        </button>
      </div>
      <p v-if="chosen" class="text-xs text-accent">
        {{ chosen }} in der Anfrage
      </p>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed } from "vue";
import { Link } from "@inertiajs/vue3";
import type { CatalogEntry } from "../http";

/**
 * Card of an entry in the catalog: photo, name, category, how much is free in the chosen time
 * and a big "+" that adds it to the request.
 */
const props = defineProps<{
  entry: CatalogEntry;
  href: string;
  chosen: number;
}>();
defineEmits<{ add: [] }>();

const max = computed(() => props.entry.free ?? props.entry.total);
const unit = computed(() => props.entry.unit ?? "Stück");

const amount = computed(() =>
  props.entry.free === null
    ? `${props.entry.total} ${unit.value}`
    : props.entry.free === 0
      ? "Belegt"
      : `${props.entry.free} von ${props.entry.total} frei`,
);
const badgeVariant = computed(() =>
  props.entry.free === null
    ? "neutral"
    : props.entry.free === 0
      ? "danger"
      : props.entry.free < props.entry.total
        ? "warning"
        : "success",
);
</script>
