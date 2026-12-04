<template>
  <UiPageHeader
    title="Fachschaftsräte und Fachschaften"
    description="Kontakte gehören zu einer Fachschaft, direkt zu einem Fachschaftsrat oder sind privat. Jede Fachschaft gehört zu genau einem Fachschaftsrat."
  />

  <UiAlert
    v-if="page.props.errors.council || page.props.errors.faculty"
    type="error"
    :message="page.props.errors.council ?? page.props.errors.faculty"
    class="mb-6"
  />

  <div class="grid gap-6 lg:grid-cols-2">
    <UiCard title="Fachschaftsräte" flush>
      <ul class="divide-y divide-line">
        <li
          v-for="council in councils"
          :key="council.id"
          class="flex flex-wrap items-center justify-between gap-2 px-4 py-2 sm:px-6"
        >
          <span>
            <span :class="council.is_active ? '' : 'text-ink-muted'">{{
              council.name
            }}</span>
            <UiBadge v-if="!council.is_active" class="ml-2">inaktiv</UiBadge>
            <span class="block text-xs text-ink-muted"
              >{{
                count(council.faculties_count, "Fachschaft", "Fachschaften")
              }}
              · {{ count(council.contacts_count, "Kontakt", "Kontakte") }}</span
            >
          </span>
          <span class="flex gap-1">
            <UiButton
              variant="ghost"
              size="sm"
              icon="pen"
              :aria-label="`${council.name} bearbeiten`"
              @click="editCouncil(council)"
            />
            <UiButton
              v-if="!council.contacts_count && !council.faculties_count"
              variant="ghost"
              size="sm"
              icon="trash"
              :aria-label="`${council.name} löschen`"
              @click="
                router.delete(`/loans/councils/${council.id}`, {
                  preserveScroll: true,
                })
              "
            />
          </span>
        </li>
      </ul>
      <div class="border-t border-line p-4 sm:px-6">
        <UiButton icon="plus" @click="editCouncil(null)"
          >Fachschaftsrat</UiButton
        >
      </div>
    </UiCard>

    <UiCard title="Fachschaften" flush>
      <p
        v-if="!faculties.length"
        class="px-4 py-3 text-sm text-ink-muted sm:px-6"
      >
        Noch keine Fachschaften. Lege sie an, damit Anfragen der öffentlichen
        Seite und Kontakte ihre Fachschaft wählen können.
      </p>
      <ul class="divide-y divide-line">
        <li
          v-for="faculty in faculties"
          :key="faculty.id"
          class="flex flex-wrap items-center justify-between gap-2 px-4 py-2 sm:px-6"
        >
          <span>
            <span :class="faculty.is_active ? '' : 'text-ink-muted'">{{
              faculty.name
            }}</span>
            <UiBadge v-if="!faculty.is_active" class="ml-2">inaktiv</UiBadge>
            <span class="block text-xs text-ink-muted"
              >{{ faculty.council }} ·
              {{ count(faculty.contacts_count, "Kontakt", "Kontakte") }}</span
            >
          </span>
          <span class="flex gap-1">
            <UiButton
              variant="ghost"
              size="sm"
              icon="pen"
              :aria-label="`${faculty.name} bearbeiten`"
              @click="editFaculty(faculty)"
            />
            <UiButton
              v-if="!faculty.contacts_count"
              variant="ghost"
              size="sm"
              icon="trash"
              :aria-label="`${faculty.name} löschen`"
              @click="
                router.delete(`/loans/faculties/${faculty.id}`, {
                  preserveScroll: true,
                })
              "
            />
          </span>
        </li>
      </ul>
      <div class="border-t border-line p-4 sm:px-6">
        <UiButton icon="plus" @click="editFaculty(null)">Fachschaft</UiButton>
      </div>
    </UiCard>
  </div>

  <UiModal
    v-if="councilEditing !== undefined"
    :title="
      councilEditing ? 'Fachschaftsrat bearbeiten' : 'Fachschaftsrat anlegen'
    "
    @close="councilEditing = undefined"
  >
    <form class="space-y-4" @submit.prevent="saveCouncil">
      <UiStepper
        v-model="councilForm.number"
        label="Nummer"
        :min="1"
        :max="999"
        :error="councilForm.errors.number"
      />
      <UiInput
        v-model="councilForm.name"
        label="Name"
        placeholder="FSR 5"
        required
        :error="councilForm.errors.name"
      />
      <UiCheckbox
        v-model="councilForm.is_active"
        label="Aktiv"
        description="Nur aktive Fachschaftsräte lassen sich auswählen."
      />
      <UiButton type="submit" class="w-full" :disabled="councilForm.processing"
        >Speichern</UiButton
      >
    </form>
  </UiModal>

  <UiModal
    v-if="facultyEditing !== undefined"
    :title="facultyEditing ? 'Fachschaft bearbeiten' : 'Fachschaft anlegen'"
    @close="facultyEditing = undefined"
  >
    <form class="space-y-4" @submit.prevent="saveFaculty">
      <UiInput
        v-model="facultyForm.name"
        label="Name"
        placeholder="Elektrotechnik und Informationstechnik"
        required
        :error="facultyForm.errors.name"
      />
      <div>
        <UiSelect
          v-model="facultyForm.council_id"
          label="Fachschaftsrat"
          :options="councilOptions"
          placeholder="Bitte wählen"
        />
        <p
          v-if="facultyForm.errors.council_id"
          class="mt-1 text-sm text-red-600"
        >
          {{ facultyForm.errors.council_id }}
        </p>
      </div>
      <UiCheckbox
        v-model="facultyForm.is_active"
        label="Aktiv"
        description="Nur aktive Fachschaften lassen sich auswählen."
      />
      <UiButton type="submit" class="w-full" :disabled="facultyForm.processing"
        >Speichern</UiButton
      >
    </form>
  </UiModal>
</template>

<script setup lang="ts">
import { computed, ref } from "vue";
import { router, useForm, usePage } from "@inertiajs/vue3";

type Council = {
  id: number;
  number: number;
  name: string;
  is_active: boolean;
  contacts_count: number;
  faculties_count: number;
};
type Faculty = {
  id: number;
  name: string;
  council_id: number;
  council: string;
  is_active: boolean;
  contacts_count: number;
};

/**
 * Councils ("Fachschaftsräte") and their faculties ("Fachschaften") of the contacts.
 */
const props = defineProps<{ councils: Council[]; faculties: Faculty[] }>();
const page = usePage<SharedProps>();

const count = (value: number, one: string, many: string) =>
  `${value} ${value === 1 ? one : many}`;

// undefined: dialog closed, null: new entry
const councilEditing = ref<Council | null | undefined>(undefined);
const councilForm = useForm({
  number: null as number | null,
  name: "",
  is_active: true,
});
const editCouncil = (council: Council | null) => {
  councilForm.clearErrors();
  councilForm.number = council?.number ?? null;
  councilForm.name = council?.name ?? "";
  councilForm.is_active = council?.is_active ?? true;
  councilEditing.value = council;
};
const saveCouncil = () => {
  const options = {
    preserveScroll: true,
    onSuccess: () => (councilEditing.value = undefined),
  };
  if (councilEditing.value) {
    councilForm.put(`/loans/councils/${councilEditing.value.id}`, options);
  } else {
    councilForm.post("/loans/councils", options);
  }
};

const councilOptions = computed<Option[]>(() =>
  props.councils.map((council) => ({
    value: council.id,
    label: council.is_active ? council.name : `${council.name} (inaktiv)`,
  })),
);
const facultyEditing = ref<Faculty | null | undefined>(undefined);
const facultyForm = useForm({
  name: "",
  council_id: null as number | null,
  is_active: true,
});
const editFaculty = (faculty: Faculty | null) => {
  facultyForm.clearErrors();
  facultyForm.name = faculty?.name ?? "";
  facultyForm.council_id = faculty?.council_id ?? null;
  facultyForm.is_active = faculty?.is_active ?? true;
  facultyEditing.value = faculty;
};
const saveFaculty = () => {
  const options = {
    preserveScroll: true,
    onSuccess: () => (facultyEditing.value = undefined),
  };
  if (facultyEditing.value) {
    facultyForm.put(`/loans/faculties/${facultyEditing.value.id}`, options);
  } else {
    facultyForm.post("/loans/faculties", options);
  }
};
</script>
