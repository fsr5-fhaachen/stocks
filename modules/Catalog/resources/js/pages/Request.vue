<template>
  <Head :title="`Anfrage – ${portal.label}`" />
  <div class="space-y-4">
    <UiLink :href="portal.path" variant="muted" class="text-sm">
      <FontAwesomeIcon icon="arrow-left" class="mr-1" />Zum Katalog
    </UiLink>
    <UiPageHeader
      :title="step === 0 ? 'Warenkorb' : 'Deine Angaben'"
      :description="
        step === 0
          ? 'Prüfe, was du ausgewählt hast. Danach gibst du deine Angaben ein und schickst die Anfrage ab.'
          : 'Wir melden uns, sobald wir deine Anfrage geprüft haben. Erst dann ist etwas für dich reserviert.'
      "
    />
    <UiSteps
      :steps="['Warenkorb', 'Deine Angaben']"
      :current="step"
      :reachable="canContinue ? 1 : 0"
      @select="goTo"
    />

    <form v-show="step === 0" class="space-y-4" @submit.prevent="goTo(1)">
      <UiCard title="Zeitraum">
        <div class="grid gap-4 sm:grid-cols-2">
          <UiInput
            v-model="pickup"
            label="Abholung"
            type="datetime-local"
            required
            :error="form.errors.pickup_at"
          />
          <UiInput
            v-model="giveBack"
            label="Rückgabe"
            type="datetime-local"
            required
            :error="form.errors.return_at"
          />
        </div>
      </UiCard>

      <UiCard title="Was du brauchst">
        <CatalogCart v-if="selection.items.length" :cart="cart" hide-title />
        <p v-else class="text-sm text-ink-muted">
          Du hast im Katalog noch nichts gewählt. Du kannst auch einfach unten
          beschreiben, was du brauchst.
        </p>
        <UiAlert
          v-if="itemsError"
          type="error"
          :message="itemsError"
          class="mt-3"
        />
        <div class="mt-4">
          <UiTextarea
            v-model="form.free_text"
            label="Was du sonst noch brauchst oder uns sagen willst"
            :rows="3"
            :error="form.errors.free_text"
          />
        </div>
      </UiCard>

      <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-between">
        <UiButton
          class="min-h-[44px] [@media(pointer:fine)]:min-h-[36px]"
          :href="portal.path"
          variant="secondary"
          icon="arrow-left"
          >Weiter stöbern</UiButton
        >
        <UiButton
          class="min-h-[44px] [@media(pointer:fine)]:min-h-[36px]"
          type="submit"
          icon="arrow-right"
          :disabled="!canContinue"
          >Weiter zu deinen Angaben</UiButton
        >
      </div>
      <p v-if="!canContinue" class="text-sm text-ink-muted sm:text-right">
        {{ missingForCart }}
      </p>
    </form>

    <form v-show="step === 1" class="space-y-4" @submit.prevent="submit">
      <UiCard title="Deine Anfrage">
        <dl class="space-y-2 text-sm">
          <div v-if="selection.from && selection.to">
            <dt class="text-ink-muted">Zeitraum</dt>
            <dd>{{ formatSpan(selection.from, selection.to) }}</dd>
          </div>
          <div v-if="selection.items.length">
            <dt class="text-ink-muted">Gegenstände</dt>
            <dd>
              <ul>
                <li
                  v-for="group in cart.groups.value"
                  :key="`${group.line.box ?? 'entry'}:${group.line.id}`"
                >
                  {{ group.line.quantity }} × {{ group.line.name }}
                  <ul v-if="group.children.length" class="ml-4 text-ink-muted">
                    <li
                      v-for="child in group.children"
                      :key="`${child.box ?? 'entry'}:${child.id}`"
                    >
                      darin: {{ child.quantity }} × {{ child.name }}
                    </li>
                  </ul>
                </li>
              </ul>
            </dd>
          </div>
          <div v-if="form.free_text.trim()">
            <dt class="text-ink-muted">Sonst noch</dt>
            <dd class="whitespace-pre-line">{{ form.free_text }}</dd>
          </div>
        </dl>
        <UiButton
          variant="secondary"
          icon="pen"
          class="min-h-[44px] [@media(pointer:fine)]:min-h-[36px] mt-3"
          @click="goTo(0)"
          >Warenkorb ändern</UiButton
        >
      </UiCard>

      <UiCard title="Über dich">
        <div class="space-y-4">
          <UiInput
            v-model="form.name"
            label="Name"
            autocomplete="name"
            required
            :error="form.errors.name"
          />
          <div class="grid gap-4 sm:grid-cols-2">
            <UiInput
              v-model="form.email"
              label="E-Mail"
              type="email"
              autocomplete="email"
              required
              :error="form.errors.email"
            />
            <UiInput
              v-model="form.phone"
              label="Telefon"
              type="tel"
              autocomplete="tel"
              required
              :error="form.errors.phone"
            />
          </div>
          <UiInput
            v-model="form.purpose"
            label="Wofür brauchst du es?"
            placeholder="z. B. Grillfest der Fachschaft"
            required
            :error="form.errors.purpose"
          />
          <template v-if="portal.key === 'public'">
            <UiCheckbox
              v-model="form.is_external"
              label="Ich gehöre zu keiner Fachschaft (extern)"
            />
            <div v-if="!form.is_external">
              <UiSelect
                v-model="form.faculty_id"
                label="Fachschaft"
                :options="faculties"
                placeholder="Bitte wählen"
              />
              <p
                v-if="form.errors.faculty_id"
                class="mt-1 text-sm text-red-600"
              >
                {{ form.errors.faculty_id }}
              </p>
            </div>
          </template>
          <div v-else>
            <UiSelect
              v-model="form.council_id"
              label="Fachschaftsrat"
              :options="councils"
              placeholder="Bitte wählen"
            />
            <p v-if="form.errors.council_id" class="mt-1 text-sm text-red-600">
              {{ form.errors.council_id }}
            </p>
          </div>
        </div>
      </UiCard>

      <!-- people leave this field empty; bots fill it in -->
      <div
        class="absolute -left-[9999px] h-px w-px overflow-hidden"
        aria-hidden="true"
      >
        <label for="catalog-website">Webseite</label>
        <input
          id="catalog-website"
          v-model="form.website"
          type="text"
          name="website"
          tabindex="-1"
          autocomplete="off"
        />
      </div>

      <UiCard>
        <div class="space-y-4">
          <UiCheckbox
            v-model="form.privacy"
            label="Ich stimme der Datenschutzerklärung zu."
          >
          </UiCheckbox>
          <p class="text-sm text-ink-muted">
            Wir speichern deine Angaben, um die Anfrage zu bearbeiten.
            <UiLink v-if="privacyUrl" :href="privacyUrl"
              >Datenschutzerklärung lesen</UiLink
            >
          </p>
          <p v-if="form.errors.privacy" class="text-sm text-red-600">
            {{ form.errors.privacy }}
          </p>
          <UiButton
            type="submit"
            icon="paper-plane"
            class="min-h-[44px] [@media(pointer:fine)]:min-h-[36px] w-full"
            :disabled="!form.privacy || form.processing"
            >Anfrage senden</UiButton
          >
          <p class="text-center text-sm text-ink-muted">
            Du bekommst gleich eine Mail. Erst mit dem Link darin kommt die
            Anfrage bei uns an.
          </p>
        </div>
      </UiCard>
    </form>
  </div>
</template>

<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { Head, useForm } from "@inertiajs/vue3";
import PublicLayout from "@/layouts/PublicLayout.vue";
import type { PortalInfo } from "../http";
import { useCart } from "../cart";
import CatalogCart from "../components/Cart.vue";
import { formatSpan, fromLocalInput, toLocalInput } from "../selection";

/**
 * Request of a portal in two steps like a shop: first the cart (time, positions from the catalog
 * in sessionStorage, free text), then contact details, faculty or "extern" (public) or the
 * council (council portal), privacy and sending.
 */
defineOptions({ layout: PublicLayout });
const props = defineProps<{
  portal: PortalInfo;
  faculties: Option[];
  councils: Option[];
  privacyUrl: string | null;
  started: string;
}>();

const cart = useCart(props.portal);
const selection = cart.selection;
const pickup = ref(toLocalInput(selection.value.from));
const giveBack = ref(toLocalInput(selection.value.to));
watch([pickup, giveBack], ([from, to]) => {
  selection.value.from = fromLocalInput(from);
  selection.value.to = fromLocalInput(to);
});

const form = useForm({
  name: "",
  email: "",
  phone: "",
  purpose: "",
  free_text: "",
  is_external: false,
  faculty_id: null as number | null,
  council_id: null as number | null,
  privacy: false,
  website: "",
});

// 0 = cart, 1 = details; errors of the cart lead back to it
const step = ref(0);
const canContinue = computed(
  () =>
    Boolean(selection.value.from && selection.value.to) &&
    (selection.value.items.length > 0 || form.free_text.trim() !== "") &&
    !cart.blocked.value,
);
const missingForCart = computed(() =>
  !selection.value.from || !selection.value.to
    ? "Wähle zuerst den Zeitraum."
    : cart.blocked.value
      ? "Entferne zuerst, was nicht mehr im Verleih ist."
      : "Wähle im Katalog etwas aus oder beschreib unten, was du brauchst.",
);
const goTo = (index: number) => {
  if (index === 1 && !canContinue.value) {
    return;
  }
  step.value = index;
  window.scrollTo({ top: 0 });
};
const cartFields = ["pickup_at", "return_at", "free_text", "items"];

// errors of single rows ("items.2"): the check of the cart shows the reason at the row
const rowErrors = computed(() =>
  Object.entries(form.errors as Record<string, string>)
    .filter(([key]) => /^items\.\d+$/.test(key))
    .map(([, message]) => message),
);

// errors of single positions ("items.0.id") as one message
const itemsError = computed(
  () =>
    (form.errors as Record<string, string>).items ?? rowErrors.value[0] ?? null,
);

const submit = () =>
  form
    .transform((data) => ({
      ...data,
      started: props.started,
      pickup_at: selection.value.from,
      return_at: selection.value.to,
      items: selection.value.items.map((item) => ({
        id: item.id,
        quantity: item.quantity,
        box: item.box ?? null,
      })),
      ...(props.portal.key === "public"
        ? {
            council_id: undefined,
            faculty_id: data.is_external ? null : data.faculty_id,
          }
        : { is_external: undefined, faculty_id: undefined }),
    }))
    .post(`${props.portal.path}/anfrage`, {
      onError: (errors) => {
        if (
          Object.keys(errors).some((key) =>
            cartFields.includes(key.split(".")[0]),
          )
        ) {
          goTo(0);
        }
      },
      onSuccess: () => {
        selection.value.items = [];
      },
    });
</script>
