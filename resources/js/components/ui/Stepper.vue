<template>
  <div :class="inline ? 'flex flex-wrap items-center gap-x-3 gap-y-1' : ''">
    <label
      :for="id"
      :class="[
        'text-sm font-medium',
        hideLabel ? 'sr-only' : inline ? '' : 'mb-1 block',
      ]"
    >
      {{ label }}<span v-if="required" class="text-red-600"> *</span>
    </label>
    <div class="flex items-center gap-2">
      <div
        :class="[
          'inline-flex items-stretch overflow-hidden rounded-md bg-surface shadow-sm ring-1 ring-inset',
          error ? 'ring-red-500' : 'ring-line',
          disabled ? 'opacity-50' : '',
        ]"
      >
        <button
          type="button"
          :class="buttonClass"
          :disabled="disabled || atMin"
          :aria-label="`${label}: weniger`"
          @pointerdown.prevent="hold(-1)"
          @pointerup="release"
          @pointerleave="release"
          @pointercancel="release"
          @keydown.enter.prevent="nudge(-1)"
          @keydown.space.prevent="nudge(-1)"
        >
          <FontAwesomeIcon :icon="['fas', 'minus']" />
        </button>
        <input
          :id="id"
          :value="text"
          type="text"
          :inputmode="decimals ? 'decimal' : 'numeric'"
          autocomplete="off"
          :name="name"
          :required="required"
          :disabled="disabled"
          :aria-invalid="!!error"
          :aria-describedby="error || hint ? `${id}-help` : undefined"
          :class="[
            'border-0 border-x border-line bg-transparent px-1 text-center tabular-nums text-ink focus:ring-2 focus:ring-inset focus:ring-accent',
            size === 'lg'
              ? 'min-h-[44px] text-lg'
              : 'min-h-[44px] text-base [@media(pointer:fine)]:min-h-[36px] [@media(pointer:fine)]:text-sm',
          ]"
          :style="{ width: `${Math.max(3, width) + 1.5}ch` }"
          @input="typed(($event.target as HTMLInputElement).value)"
          @change="commitTyped(($event.target as HTMLInputElement).value)"
          @keydown.up.prevent="nudge(1)"
          @keydown.down.prevent="nudge(-1)"
          @focus="($event.target as HTMLInputElement).select()"
        />
        <button
          type="button"
          :class="buttonClass"
          :disabled="disabled || atMax"
          :aria-label="`${label}: mehr`"
          @pointerdown.prevent="hold(1)"
          @pointerup="release"
          @pointerleave="release"
          @pointercancel="release"
          @keydown.enter.prevent="nudge(1)"
          @keydown.space.prevent="nudge(1)"
        >
          <FontAwesomeIcon :icon="['fas', 'plus']" />
        </button>
      </div>
      <span v-if="unit" class="text-sm text-ink-muted">{{ unit }}</span>
    </div>
    <p
      v-if="error || hint"
      :id="`${id}-help`"
      :class="[
        'mt-1 w-full text-sm',
        error ? 'text-red-600' : 'text-ink-muted',
      ]"
    >
      {{ error ?? hint }}
    </p>
  </div>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, ref, useId, watch } from "vue";

/**
 * Number field for touch screens: "−" and "+" of at least 44 pixels around the number, which can be
 * typed as well (number pad on phones). Holding a button repeats. The model follows every step;
 * "commit" comes once the value rests (after the last tap, or when typing ends), so a page that
 * sends each change to the server sends one request for several taps.
 */
const props = withDefaults(
  defineProps<{
    label: string;
    // label only for screen readers (the context says what is counted)
    hideLabel?: boolean;
    // label left of the field instead of above it
    inline?: boolean;
    min?: number | null;
    max?: number | null;
    step?: number;
    unit?: string | null;
    name?: string | null;
    error?: string | null;
    hint?: string | null;
    required?: boolean;
    disabled?: boolean;
    // "lg": bigger number for the kiosk
    size?: "md" | "lg";
    // milliseconds without change before "commit"
    delay?: number;
  }>(),
  {
    hideLabel: false,
    inline: false,
    min: 0,
    max: null,
    step: 1,
    unit: null,
    name: null,
    error: null,
    hint: null,
    required: false,
    disabled: false,
    size: "md",
    delay: 600,
  },
);
const emit = defineEmits<{ commit: [value: number | null] }>();
const model = defineModel<number | null>({ default: null });
const id = useId();

const decimals = computed(() => !Number.isInteger(props.step));
const round = (value: number) =>
  decimals.value ? Math.round(value * 1000) / 1000 : Math.round(value);
const clamp = (value: number) => {
  let result = round(value);
  if (props.min !== null && result < props.min) {
    result = props.min;
  }
  if (props.max !== null && result > props.max) {
    result = props.max;
  }
  return result;
};

// the text in the field: what is typed, or the model
const text = ref(model.value === null ? "" : String(model.value));
// values set here; anything else came from outside (e.g. the server answered)
let own: number | null | undefined;
watch(model, (value) => {
  if (value !== own) {
    // a value from outside is the new base, going back to the old one sends again
    committed = value;
  }
  if (
    value === null
      ? text.value !== ""
      : Number(text.value.replace(",", ".")) !== value
  ) {
    text.value = value === null ? "" : String(value);
  }
});
const width = computed(() => String(props.max ?? text.value).length);
const atMin = computed(
  () => props.min !== null && model.value !== null && model.value <= props.min,
);
const atMax = computed(
  () => props.max !== null && model.value !== null && model.value >= props.max,
);

// one "commit" when the value rests
let timer: ReturnType<typeof setTimeout> | undefined;
let committed = model.value;
const commitSoon = () => {
  clearTimeout(timer);
  timer = setTimeout(commitNow, props.delay);
};
const commitNow = () => {
  clearTimeout(timer);
  if (model.value !== committed) {
    committed = model.value;
    emit("commit", model.value);
  }
};

const nudge = (direction: 1 | -1) => {
  // an empty field starts at its lower end ("+" on an empty minimum of 1 gives 1, not 2)
  const empty = props.min !== null && props.min > 0 ? props.min : props.step;
  model.value =
    model.value === null
      ? clamp(direction > 0 ? empty : (props.min ?? 0))
      : clamp(model.value + direction * props.step);
  own = model.value;
  text.value = String(model.value);
  commitSoon();
};

// holding a button: first step at once, then faster and faster
let repeat: ReturnType<typeof setTimeout> | undefined;
const hold = (direction: 1 | -1) => {
  nudge(direction);
  let wait = 400;
  const again = () => {
    nudge(direction);
    wait = Math.max(50, wait * 0.8);
    repeat = setTimeout(again, wait);
  };
  repeat = setTimeout(again, wait);
};
const release = () => clearTimeout(repeat);

const parse = (value: string): number | null => {
  const cleaned = value.trim().replace(",", ".");
  if (cleaned === "") {
    return null;
  }
  const number = Number(cleaned);
  return Number.isFinite(number) ? number : NaN;
};
const typed = (value: string) => {
  text.value = value;
  const number = parse(value);
  if (number !== null && !Number.isNaN(number)) {
    model.value = round(number);
    own = model.value;
  }
};
const commitTyped = (value: string) => {
  const number = parse(value);
  model.value =
    number === null
      ? props.required
        ? clamp(props.min ?? 0)
        : null
      : Number.isNaN(number)
        ? model.value
        : clamp(number);
  own = model.value;
  text.value = model.value === null ? "" : String(model.value);
  commitNow();
};

onBeforeUnmount(() => {
  clearTimeout(repeat);
  if (timer) {
    commitNow();
  }
});

const buttonClass = computed(() => [
  "flex shrink-0 select-none items-center justify-center text-ink-muted transition-colors hover:bg-surface-muted hover:text-ink focus:outline-none focus-visible:bg-surface-muted focus-visible:text-ink disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent touch-manipulation",
  props.size === "lg"
    ? "min-h-[52px] min-w-[52px] text-lg"
    : "min-h-[44px] min-w-[44px] [@media(pointer:fine)]:min-h-[36px] [@media(pointer:fine)]:min-w-[40px]",
]);
</script>
