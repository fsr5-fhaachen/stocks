<template>
  <div class="flex gap-3">
    <div
      :class="[
        'shrink-0 overflow-hidden rounded bg-surface-muted ring-1 ring-line',
        small ? 'h-9 w-9' : 'h-12 w-12',
      ]"
    >
      <img
        v-if="line.photo && !broken"
        :src="line.photo"
        alt=""
        loading="lazy"
        class="h-full w-full object-cover"
        @error="broken = true"
      />
      <div
        v-else
        class="flex h-full items-center justify-center text-ink-muted"
      >
        <FontAwesomeIcon :icon="line.kind === 'box' ? 'box' : 'cubes'" />
      </div>
    </div>
    <div class="min-w-0 flex-1 space-y-1">
      <div class="flex items-start justify-between gap-2">
        <p :class="['min-w-0 break-words', small ? 'text-sm' : 'font-medium']">
          {{ name }}
        </p>
        <button
          type="button"
          class="-m-2 flex h-11 w-11 shrink-0 items-center justify-center rounded text-ink-muted hover:bg-surface-muted hover:text-ink [@media(pointer:fine)]:h-8 [@media(pointer:fine)]:w-8 [@media(pointer:fine)]:m-0"
          :aria-label="`${name} entfernen`"
          @click="$emit('remove')"
        >
          <FontAwesomeIcon icon="trash" />
        </button>
      </div>
      <UiStepper
        v-if="editable"
        :model-value="line.quantity"
        :label="line.from_boxes.length ? 'Einzeln dazu' : `Menge ${name}`"
        :hide-label="!line.from_boxes.length"
        :min="1"
        :max="Math.max(1, line.max)"
        :unit="line.kind === 'bulk' ? (line.unit ?? 'Stück') : null"
        @update:model-value="(value: number) => $emit('quantity', value)"
      />
      <p v-else-if="!line.gone" class="text-sm text-ink-muted">
        {{ line.quantity }} {{ line.unit ?? "Stück" }}
      </p>
      <details
        v-if="line.contents.length"
        class="text-xs text-ink-muted"
        :open="!small"
      >
        <summary class="cursor-pointer select-none">
          Inhalt ({{ line.contents.length }})
        </summary>
        <CatalogBoxContents :contents="line.contents" class="mt-1" />
      </details>
      <ul v-if="line.notes.length" class="space-y-1">
        <li v-for="note in line.notes" :key="note.text" class="text-xs">
          <UiBadge
            v-if="note.type !== 'covered'"
            :variant="note.type === 'partial' ? 'warning' : 'danger'"
            >{{ note.text }}</UiBadge
          >
          <span v-else class="text-ink-muted">
            <FontAwesomeIcon icon="box" class="mr-1" />{{ note.text }}
          </span>
        </li>
      </ul>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, ref } from "vue";
import type { CartLine } from "../http";
import CatalogBoxContents from "./BoxContents.vue";

/**
 * One line of the cart: preview (an icon if there is none or the link expired), name, quantity
 * and notes. Lines that come with a chosen box or are gone have no quantity to change. When chosen
 * boxes bring pieces of the entry too, the quantity is what comes on top ("Einzeln dazu") and a
 * note shows the sum. A box shows what is in it (only with public contents).
 */
const props = defineProps<{ line: CartLine; name: string; small?: boolean }>();
defineEmits<{ quantity: [value: number]; remove: [] }>();

const broken = ref(false);
const editable = computed(
  () =>
    !props.line.gone &&
    props.line.covered_by === null &&
    props.line.kind !== "box" &&
    Math.max(props.line.total, props.line.max) > 1,
);
</script>
