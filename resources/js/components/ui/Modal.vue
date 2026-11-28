<template>
  <div>
    <TransitionRoot as="template" :show="true">
      <Dialog as="div" class="relative z-10" @close="close">
        <TransitionChild
          as="template"
          enter="ease-out duration-300"
          enter-from="opacity-0"
          enter-to="opacity-100"
          leave="ease-in duration-200"
          leave-from="opacity-100"
          leave-to="opacity-0"
        >
          <div class="fixed inset-0 bg-gray-900/60 transition-opacity" />
        </TransitionChild>

        <div class="fixed inset-0 z-10 w-screen overflow-y-auto">
          <div
            class="flex min-h-full items-center justify-center p-4 text-center sm:p-0"
          >
            <TransitionChild
              as="template"
              enter="ease-out duration-300"
              enter-from="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
              enter-to="opacity-100 translate-y-0 sm:scale-100"
              leave="ease-in duration-200"
              leave-from="opacity-100 translate-y-0 sm:scale-100"
              leave-to="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
            >
              <DialogPanel
                :class="widths[size as keyof typeof widths] ?? widths.sm"
                class="relative w-full transform overflow-hidden rounded-lg bg-surface px-4 pb-4 pt-5 text-left text-ink shadow-xl transition-all sm:my-8 sm:w-full sm:p-6"
              >
                <div class="mb-6 flex items-start justify-between gap-4">
                  <DialogTitle as="div">
                    <h2 class="text-lg font-semibold">{{ title }}</h2>
                  </DialogTitle>
                  <button
                    type="button"
                    class="rounded-md p-1 text-ink-muted hover:text-ink focus:outline-none focus:ring-2 focus:ring-accent"
                    @click="close"
                  >
                    <span class="sr-only">Schließen</span>
                    <FontAwesomeIcon class="h-4 w-4" :icon="['fas', 'xmark']" />
                  </button>
                </div>

                <slot />
              </DialogPanel>
            </TransitionChild>
          </div>
        </div>
      </Dialog>
    </TransitionRoot>
  </div>
</template>

<script setup lang="ts">
import {
  Dialog,
  DialogPanel,
  DialogTitle,
  TransitionChild,
  TransitionRoot,
} from "@headlessui/vue";

defineProps({
  title: {
    type: String,
    required: true,
  },
  size: {
    type: String,
    default: "sm",
    // "xl": wide windows with two columns, e.g. the help of UiHelpButton
    validator: (value: string) => ["sm", "lg", "xl"].includes(value),
  },
});

const widths = {
  sm: "sm:max-w-sm",
  lg: "sm:max-w-lg",
  xl: "sm:max-w-3xl",
};

const emits = defineEmits<{
  close: [];
}>();

const close = () => {
  emits("close");
};
</script>
