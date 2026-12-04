<template>
  <ul
    :class="[
      'space-y-1 text-sm',
      nested ? 'mt-1 border-l border-line pl-3' : '',
    ]"
  >
    <li v-for="content in contents" :key="`${content.kind}:${content.id}`">
      <!-- choosing parts: a box or a single item by a tick, pieces of a bulk item by a number -->
      <div
        v-if="picked"
        class="flex min-h-[44px] flex-wrap items-center justify-between gap-2"
      >
        <UiCheckbox
          v-if="content.kind !== 'bulk'"
          :model-value="(picked[content.id] ?? 0) > 0"
          :label="content.name"
          @update:model-value="
            (value: boolean) => $emit('pick', content.id, value ? 1 : 0)
          "
        />
        <template v-else>
          <span>{{ content.name }}</span>
          <UiStepper
            :model-value="picked[content.id] ?? 0"
            :label="`Menge ${content.name}`"
            hide-label
            :min="0"
            :max="content.quantity"
            :unit="content.unit"
            @update:model-value="
              (value: number) => $emit('pick', content.id, value)
            "
          />
        </template>
      </div>
      <template v-else>
        <span class="tabular-nums text-ink-muted"
          >{{ content.quantity
          }}{{ content.unit ? ` ${content.unit}` : "×" }}</span
        >
        {{ content.name }}
      </template>
      <p
        v-if="content.components.length"
        :class="['text-xs text-ink-muted', picked ? 'ml-7' : '']"
      >
        mit {{ content.components.join(", ") }}
      </p>
      <CatalogBoxContents
        v-if="content.contents.length"
        :contents="content.contents"
        :picked="picked"
        nested
        @pick="(id: number, quantity: number) => $emit('pick', id, quantity)"
      />
    </li>
  </ul>
</template>

<script setup lang="ts">
import CatalogBoxContents from "./BoxContents.vue";

/**
 * Contents of a box for guests, with the contents of boxes inside it. With "picked" (quantity by
 * item id) the parts can be chosen; components ("Bestandteile") are shown and always come along.
 */
export type BoxContent = {
  id: number;
  name: string;
  kind: "single" | "bulk" | "box";
  quantity: number;
  unit: string | null;
  components: string[];
  contents: BoxContent[];
};
defineProps<{
  contents: BoxContent[];
  nested?: boolean;
  picked?: Record<number, number>;
}>();
defineEmits<{ pick: [id: number, quantity: number] }>();
</script>
