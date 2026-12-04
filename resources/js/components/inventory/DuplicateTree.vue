<template>
  <ul :class="['space-y-1', nested ? 'ml-6 mt-1' : '']">
    <li v-for="entry in items" :key="entry.key">
      <label class="flex cursor-pointer items-start gap-3 text-sm">
        <input
          type="checkbox"
          :checked="selected.includes(entry.key)"
          class="mt-0.5 h-4 w-4 rounded border-line bg-surface text-accent focus:ring-accent"
          @change="toggle(entry, ($event.target as HTMLInputElement).checked)"
        />
        <span class="min-w-0">
          <span class="font-medium">{{ entry.name }}</span>
          <span class="ml-2 text-ink-muted">{{ entry.number }}</span>
          <UiBadge v-if="entry.kind === 'bulk'" class="ml-2">
            {{ entry.quantity }} {{ entry.unit ?? "" }} aus dem Eingang
          </UiBadge>
          <UiBadge v-else-if="entry.is_container" class="ml-2">Box</UiBadge>
        </span>
      </label>
      <InventoryDuplicateTree
        v-if="entry.contents.length"
        v-model:selected="selected"
        :items="entry.contents"
        :parents="[...parents, entry.key]"
        nested
      />
    </li>
  </ul>
</template>

<script setup lang="ts">
/**
 * Contents of a box with a tick per entry, for duplicating: a box left out takes its contents
 * with it, a box ticked again takes them back. Ticking a part ticks the boxes around it, since
 * the contents of a box left out are not copied.
 */
const props = withDefaults(
  defineProps<{
    items: ContentsItem[];
    nested?: boolean;
    parents?: string[];
  }>(),
  { nested: false, parents: () => [] },
);
const selected = defineModel<string[]>("selected", { required: true });

const keysOf = (entry: ContentsItem): string[] => [
  entry.key,
  ...entry.contents.flatMap(keysOf),
];
const toggle = (entry: ContentsItem, checked: boolean) => {
  const keys = keysOf(entry);
  // a new array: the parent's ref keeps its old value until it renders again (CLAUDE.md)
  selected.value = checked
    ? [...new Set([...selected.value, ...props.parents, ...keys])]
    : selected.value.filter((key) => !keys.includes(key));
};
</script>
