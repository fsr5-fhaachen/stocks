<template>
  <ul
    :class="depth ? 'ml-6 border-l border-line pl-3' : 'divide-y divide-line'"
  >
    <li v-for="item in items" :key="item.number" class="py-2">
      <label class="flex cursor-pointer items-center gap-3">
        <input
          type="checkbox"
          class="h-6 w-6 shrink-0 rounded border-line text-accent focus:ring-accent"
          :checked="checked.includes(item.number)"
          @change="$emit('toggle', item.number)"
        />
        <img
          v-if="item.photo_url"
          :src="item.photo_url"
          alt=""
          class="h-12 w-12 shrink-0 rounded object-cover"
        />
        <span class="min-w-0 flex-1">
          <span
            :class="[
              'block font-medium',
              checked.includes(item.number)
                ? 'text-ink-muted line-through'
                : '',
            ]"
          >
            {{ item.name }}
          </span>
          <span class="block font-mono text-xs text-ink-muted">{{
            item.number
          }}</span>
        </span>
        <!-- bulk pieces: the quantity in this box, with its target ("6 von 8") -->
        <span
          :class="[
            'shrink-0 text-sm font-semibold',
            item.stock?.short ? 'text-red-600' : '',
          ]"
        >
          {{
            item.kind === "bulk"
              ? item.stock?.target_quantity
                ? `${item.quantity} von ${item.stock.target_quantity} ${item.unit ?? ""}`
                : `${item.quantity} ${item.unit ?? ""}`
              : "1"
          }}
        </span>
      </label>
      <!-- components, before the contents of a box -->
      <ul
        v-if="item.components?.length"
        class="ml-9 mt-1 space-y-0.5 text-sm text-ink-muted"
      >
        <li v-for="(component, index) in item.components" :key="index">
          <!-- single items: every component is ticked as well (key "number#index") -->
          <label
            v-if="item.kind !== 'bulk'"
            class="flex cursor-pointer items-center gap-2"
          >
            <input
              type="checkbox"
              class="h-5 w-5 shrink-0 rounded border-line text-accent focus:ring-accent"
              :checked="checked.includes(`${item.number}#${index}`)"
              @change="$emit('toggle', `${item.number}#${index}`)"
            />
            <span
              :class="
                checked.includes(`${item.number}#${index}`)
                  ? 'line-through'
                  : ''
              "
              >{{ component.quantity }} × {{ component.name }}</span
            >
          </label>
          <template v-else
            >{{ component.quantity }} × {{ component.name }}</template
          >
        </li>
        <li v-if="item.kind === 'bulk'" class="text-xs">je Set</li>
      </ul>
      <LabelsPublicContents
        v-if="item.contents.length"
        :items="item.contents"
        :checked="checked"
        :depth="depth + 1"
        class="mt-2"
        @toggle="$emit('toggle', $event)"
      />
    </li>
  </ul>
</template>

<script setup lang="ts">
export type PublicItem = {
  key?: string;
  stock?: StockMark | null;
  number: string;
  name: string;
  quantity: number;
  unit: string | null;
  kind: "single" | "bulk";
  is_container: boolean;
  photo_url: string | null;
  components?: { name: string; quantity: number }[];
  contents: PublicItem[];
};

/**
 * Contents of a box in the public view, every row can be ticked off (only on this device), the
 * components of single items below them as well; sets only show theirs.
 */
withDefaults(
  defineProps<{ items: PublicItem[]; checked: string[]; depth?: number }>(),
  { depth: 0 },
);
defineEmits<{ toggle: [number: string] }>();
</script>
