<template>
  <div
    :class="[
      'flex flex-wrap items-center gap-x-3 gap-y-2 rounded-md px-2 py-1.5 transition-colors',
      tone === 'warning'
        ? 'bg-yellow-50 dark:bg-yellow-950/40'
        : model
          ? 'bg-green-50 dark:bg-green-950/30'
          : '',
    ]"
  >
    <!-- the whole text is the touch target of the box -->
    <label
      :class="[
        'flex min-h-[44px] min-w-0 grow basis-48 items-center gap-3 [@media(pointer:fine)]:min-h-[32px]',
        disabled ? 'cursor-not-allowed opacity-50' : 'cursor-pointer',
      ]"
    >
      <input
        v-model="model"
        type="checkbox"
        :disabled="disabled"
        class="h-6 w-6 shrink-0 rounded border-line bg-surface text-accent focus:ring-accent [@media(pointer:fine)]:h-5 [@media(pointer:fine)]:w-5"
      />
      <span class="min-w-0 flex-1">
        <span
          :class="['block break-words', model ? 'text-ink-muted' : 'text-ink']"
        >
          <slot>{{ label }}</slot>
        </span>
        <span
          v-if="description || $slots.description"
          class="block text-xs text-ink-muted"
        >
          <slot name="description">{{ description }}</slot>
        </span>
      </span>
    </label>
    <!-- actions (e.g. "fehlt"): beside the text when there is room, below it on narrow screens -->
    <div
      v-if="$slots.actions"
      class="flex flex-wrap items-center gap-2 pl-9 sm:pl-0"
    >
      <slot name="actions" />
    </div>
  </div>
</template>

<script setup lang="ts">
/**
 * Row to tick off a sub point (components, lists to pack): the whole text is the tap target, the
 * box is big enough for fingers, and actions wrap below the text on narrow screens instead of
 * squeezing it. "tone" marks a row that needs attention.
 */
withDefaults(
  defineProps<{
    label?: string;
    description?: string | null;
    disabled?: boolean;
    tone?: "normal" | "warning";
  }>(),
  { label: "", description: null, disabled: false, tone: "normal" },
);
const model = defineModel<boolean>({ default: false });
</script>
