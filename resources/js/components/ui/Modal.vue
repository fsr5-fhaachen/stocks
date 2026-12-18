<template>
  <div>
    <!-- z-50 of the Dialog: above the bars (z-10), the sidebar (z-20) and the filter sheet (z-40),
         below the file viewer (z-[60]). No comment inside TransitionRoot: with as="template" it
         needs exactly one child, and the dev build keeps comments as nodes. -->
    <TransitionRoot as="template" :show="true">
      <Dialog as="div" class="relative z-50" @close="dismiss">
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
import { onBeforeUnmount, onMounted } from "vue";
import {
  Dialog,
  DialogPanel,
  DialogTitle,
  TransitionChild,
  TransitionRoot,
} from "@headlessui/vue";

/**
 * Window above the page. It closes with its X, with Escape and with the buttons of its content. A
 * click beside it closes it only with "dismissible": windows with a form would lose their input,
 * e.g. when a tap meant to close the date picker of the browser lands on the backdrop.
 */
const props = defineProps({
  title: {
    type: String,
    required: true,
  },
  // a click beside the window closes it too: only for windows without input (help, info, menu)
  dismissible: {
    type: Boolean,
    default: false,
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

// The Dialog reports Escape and a click beside the window with the same event. Headless UI closes
// on keydown of Escape (window, bubbling) in the same dispatch, so the key is noted here on its way
// down (document, capturing) and forgotten in the next task; the Dialog still decides whether the
// key is meant for this window (not for a window above it, not when something prevented it).
let escapePressed = false;
const noteEscape = (event: KeyboardEvent) => {
  if (event.key !== "Escape") {
    return;
  }
  escapePressed = true;
  window.setTimeout(() => (escapePressed = false));
};
onMounted(() => document.addEventListener("keydown", noteEscape, true));
onBeforeUnmount(() =>
  document.removeEventListener("keydown", noteEscape, true),
);

const dismiss = () => {
  if (props.dismissible || escapePressed) {
    close();
  }
};
</script>
