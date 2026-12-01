<template>
  <ul
    :class="[
      'space-y-1 text-sm',
      nested ? 'mt-1 border-l border-line pl-3' : '',
    ]"
  >
    <li v-for="(content, index) in contents" :key="index">
      <span class="tabular-nums text-ink-muted"
        >{{ content.quantity
        }}{{ content.unit ? ` ${content.unit}` : "×" }}</span
      >
      {{ content.name }}
      <CatalogBoxContents
        v-if="content.contents.length"
        :contents="content.contents"
        nested
      />
    </li>
  </ul>
</template>

<script setup lang="ts">
import CatalogBoxContents from "./BoxContents.vue";

/**
 * Contents of a box for guests, with the contents of boxes inside it.
 */
export type BoxContent = {
  name: string;
  quantity: number;
  unit: string | null;
  contents: BoxContent[];
};
defineProps<{ contents: BoxContent[]; nested?: boolean }>();
</script>
