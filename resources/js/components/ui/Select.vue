<template>
  <div>
    <label v-if="label" :for="id" class="block text-sm font-medium"
      >{{ label }}<span v-if="required" class="text-red-600"> *</span></label
    >
    <select
      :id="id"
      v-model="model"
      :required="required"
      :aria-label="label ? undefined : ariaLabel"
      :aria-invalid="!!error"
      :aria-describedby="error || hint ? `${id}-help` : undefined"
      :class="[
        label ? 'mt-1' : '',
        'block',
        error ? 'ring-red-500' : 'ring-line',
      ]"
      class="w-full rounded-md border-0 bg-surface py-2 text-ink shadow-sm ring-1 ring-inset focus:ring-2 focus:ring-accent sm:text-sm"
    >
      <option v-if="placeholder !== null" :value="null">
        {{ placeholder }}
      </option>
      <option
        v-for="option in options"
        :key="option.value"
        :value="option.value"
      >
        {{ option.label }}
      </option>
      <optgroup v-for="group in groups" :key="group.title" :label="group.title">
        <option
          v-for="option in group.options"
          :key="option.value"
          :value="option.value"
          :disabled="option.disabled"
        >
          {{ option.label }}
        </option>
      </optgroup>
    </select>
    <p
      v-if="error || hint"
      :id="`${id}-help`"
      :class="['mt-1 text-sm', error ? 'text-red-600' : 'text-ink-muted']"
    >
      {{ error ?? hint }}
    </p>
  </div>
</template>

<script setup lang="ts">
import { useId, type PropType } from "vue";

/**
 * Select field with label and error message (e.g. form.errors.category_id of Inertia's useForm).
 */
defineProps({
  // without label (e.g. in a toolbar) the field needs an aria label
  label: { type: String, default: null },
  ariaLabel: { type: String, default: null },
  hint: { type: String, default: null },
  required: { type: Boolean, default: false },
  error: { type: String, default: null },
  options: { type: Array as PropType<Option[]>, default: () => [] },
  // options under headings (optgroup), after "options"; a disabled one is shown but cannot be chosen
  groups: {
    type: Array as PropType<
      { title: string; options: (Option & { disabled?: boolean })[] }[]
    >,
    default: () => [],
  },
  // entry for "nothing selected", null hides it
  placeholder: { type: String, default: "Alle" },
});

const model = defineModel<string | number | null>();
const id = useId();
</script>
