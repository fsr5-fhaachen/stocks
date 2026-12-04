<template>
  <section class="flex min-h-0 flex-col" aria-label="Warenkorb">
    <div class="flex items-baseline justify-between gap-2">
      <h2 :class="['font-semibold', hideTitle ? 'sr-only' : '']">
        Warenkorb<span v-if="cart.count.value" class="text-ink-muted">
          ({{ cart.count.value }})</span
        >
      </h2>
      <p v-if="span" class="truncate text-xs text-ink-muted">{{ span }}</p>
    </div>

    <p
      v-if="!cart.count.value"
      class="mt-3 rounded-md bg-surface-muted p-3 text-sm text-ink-muted"
    >
      Noch nichts gewählt. Tippe im Katalog auf „+“.
    </p>

    <!-- checked lines; while the first check runs, the names from the browser -->
    <ul
      v-else-if="cart.lines.value"
      class="mt-2 min-h-0 flex-1 divide-y divide-line overflow-y-auto"
    >
      <li
        v-for="group in cart.groups.value"
        :key="key(group.line)"
        class="py-2"
      >
        <CatalogCartLine
          :line="group.line"
          :name="nameOf(group.line)"
          @quantity="(value) => cart.set(group.line.id, group.line.box, value)"
          @remove="cart.remove(group.line.id, group.line.box)"
        />
        <ul
          v-if="group.children.length"
          class="ml-6 mt-2 space-y-2 border-l border-line pl-3"
          :aria-label="`Kommt mit ${nameOf(group.line)}`"
        >
          <li v-for="child in group.children" :key="key(child)">
            <CatalogCartLine
              :line="child"
              :name="nameOf(child)"
              small
              @quantity="(value) => cart.set(child.id, child.box, value)"
              @remove="cart.remove(child.id, child.box)"
            />
          </li>
        </ul>
      </li>
    </ul>
    <ul v-else class="mt-2 space-y-2" aria-busy="true">
      <li
        v-for="item in cart.selection.value.items"
        :key="cart.keyOf(item)"
        class="flex items-center gap-3"
      >
        <span class="h-12 w-12 animate-pulse rounded bg-surface-muted" />
        <span class="text-sm">{{ item.quantity }} × {{ item.name }}</span>
      </li>
    </ul>

    <p v-if="cart.failed.value" class="mt-2 text-xs text-ink-muted">
      Der Warenkorb ließ sich gerade nicht prüfen. Deine Auswahl bleibt
      erhalten.
    </p>
    <p v-if="cart.count.value >= MAX_LINES" class="mt-2 text-xs text-ink-muted">
      Mehr als {{ MAX_LINES }} Zeilen passen nicht in eine Anfrage.
    </p>

    <div v-if="$slots.default" class="mt-3">
      <slot />
    </div>
  </section>
</template>

<script setup lang="ts">
import { computed } from "vue";
import type { Cart } from "../cart";
import { MAX_LINES } from "../cart";
import type { CartLine } from "../http";
import { formatSpan } from "../selection";
import CatalogCartLine from "./CartLine.vue";

/**
 * The cart of a portal (sidebar of the catalog and of an entry, window on the phone, first step
 * of the request): preview, name, quantity, notes; what comes with a chosen box stands under it.
 */
const props = defineProps<{ cart: Cart; hideTitle?: boolean }>();

const span = computed(() => {
  const { from, to } = props.cart.selection.value;
  return from && to ? formatSpan(from, to) : null;
});

const key = (line: CartLine) => `${line.box ?? "entry"}:${line.id}`;

// a line the server no longer knows keeps the name from the browser
const nameOf = (line: CartLine) =>
  line.name ??
  props.cart.selection.value.items.find(
    (item) =>
      line.asked_ids.includes(item.id) && (item.box ?? null) === line.box,
  )?.name ??
  "Gegenstand";
</script>
