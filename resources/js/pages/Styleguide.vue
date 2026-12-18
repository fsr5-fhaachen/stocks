<template>
  <UiPageHeader
    title="Styleguide"
    description="Alle Basiskomponenten aus resources/js/components/ui. Mit dem Mond- oder Sonnen-Symbol zwischen hell und dunkel wechseln."
  >
    <UiColorModeButton />
  </UiPageHeader>

  <div class="space-y-6">
    <UiCard title="Farben" description="Tokens aus resources/css/app.css">
      <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
        <div v-for="color in colors" :key="color.name" class="space-y-1">
          <div :class="['h-12 rounded-md ring-1 ring-line', color.class]" />
          <p class="text-sm font-medium">{{ color.name }}</p>
        </div>
      </div>
    </UiCard>

    <UiCard title="Schrift">
      <div class="space-y-2">
        <p class="text-3xl font-bold tracking-tight">Seitentitel</p>
        <p class="text-base font-semibold">Kartentitel</p>
        <p>Fließtext in Inter.</p>
        <p class="text-sm text-ink-muted">Nebentext</p>
        <p class="text-xs font-semibold uppercase tracking-wide text-ink-muted">
          Menübereich
        </p>
      </div>
    </UiCard>

    <UiCard title="Button">
      <div class="flex flex-wrap items-center gap-3">
        <UiButton>Primär</UiButton>
        <UiButton variant="secondary">Sekundär</UiButton>
        <UiButton variant="danger" icon="trash">Löschen</UiButton>
        <UiButton variant="ghost">Dezent</UiButton>
        <UiButton disabled>Gesperrt</UiButton>
        <UiButton size="sm">Klein</UiButton>
        <UiButton size="lg" icon="lock">Kiosk</UiButton>
      </div>
    </UiCard>

    <UiCard title="Link, Badge, Avatar, Datum">
      <div class="flex flex-wrap items-center gap-4">
        <UiLink href="/styleguide">Link</UiLink>
        <UiLink href="/styleguide" variant="muted">Dezenter Link</UiLink>
        <UiBadge>neutral</UiBadge>
        <UiBadge variant="accent">Rolle</UiBadge>
        <UiBadge variant="success">verfügbar</UiBadge>
        <UiBadge variant="warning">ungeprüft</UiBadge>
        <UiBadge variant="danger">überfällig</UiBadge>
        <UiAvatar firstname="Ada" lastname="Lovelace" />
        <UiAvatar firstname="Ada" lastname="Lovelace" size="lg" />
        <UiDateTime value="2026-11-09T14:30:00+01:00" />
      </div>
    </UiCard>

    <UiCard title="Hinweise">
      <div class="space-y-3">
        <UiAlert type="info" message="Information" />
        <UiAlert type="success" message="Gespeichert" />
        <UiAlert type="warning" message="Inhalt nicht geprüft" />
        <UiAlert type="error" message="Fehler" />
      </div>
    </UiCard>

    <UiCard title="Formular">
      <div class="grid gap-5 sm:grid-cols-2">
        <UiInput v-model="text" label="Textfeld" hint="Mit Hinweis" />
        <UiInput
          v-model="text"
          label="Mit Fehler"
          error="Bitte ausfüllen."
          required
        />
        <UiSelect v-model="choice" label="Auswahl" :options="options" />
        <div class="space-y-3">
          <UiCheckbox
            v-model="checked"
            label="Checkbox"
            description="Mit Beschreibung"
          />
          <UiCheckbox label="Gesperrt" disabled />
        </div>
      </div>
    </UiCard>

    <UiCard title="Dialoge, Leerzustand, PIN">
      <div class="flex flex-wrap gap-3">
        <UiButton variant="secondary" @click="modalOpen = true"
          >Dialog öffnen</UiButton
        >
        <UiButton variant="secondary" @click="confirmOpen = true"
          >Rückfrage öffnen</UiButton
        >
      </div>
      <UiEmptyState
        icon="house"
        title="Leerzustand"
        description="Erscheint statt einer leeren Liste."
      />
      <div class="mx-auto max-w-xs"><UiPinPad /></div>
    </UiCard>

    <UiCard
      title="Reiter, Tage, Tageskalender"
      description="UiTabs (Reiter als Links), UiDayTabs (Tage, auch Ablageziel), UiTimeGrid (Blöcke ziehen, Ränder ziehen, in leere Fläche klicken; Alt: 5 Minuten)"
    >
      <div class="space-y-4">
        <UiTabs
          :tabs="[
            { key: 'a', title: 'Übersicht', href: '#', icon: 'circle-info' },
            {
              key: 'b',
              title: 'Schichtplan',
              href: '#',
              icon: 'clock',
              count: 3,
            },
          ]"
          current="a"
          label="Beispiel"
        />
        <UiDayTabs v-model="gridDay" :days="gridDays" drop-key="styleguide" />
        <UiTimeGrid
          :columns="gridColumns"
          :items="gridItems"
          :window-start="600"
          :window-end="960"
          :slot-minutes="45"
          drop-key="styleguide"
          @create="
            (value) =>
              gridItems.push({
                id: Date.now(),
                column: value.column,
                start: value.start,
                end: value.end,
                label: 'Neu',
              })
          "
          @move="moveGridItem"
          @resize="moveGridItem"
        />
      </div>
    </UiCard>

    <UiCard
      title="Auswahl aus langer Liste"
      description="UiSearchSelect: Vorschläge ohne Eingabe, Tippen sucht (hier in den Vorschlägen, sonst über search)"
    >
      <UiSearchSelect
        v-model="earlier"
        label="Wie letztes Mal"
        placeholder="Leer anfangen"
        :options="[
          { value: 1, label: 'Sommerfest (24.06.2026, 12 Schichten)' },
          { value: 2, label: 'Erstiwoche (28.09.2026, 30 Schichten)' },
          { value: 3, label: 'Grillfest (14.05.2026, 6 Schichten)' },
        ]"
      />
    </UiCard>

    <UiCard
      title="Zeiten markieren, Auswahl mit Farben"
      description="UiSlotPicker (tippen, mit der Maus ziehen, Pfeile, Umschalt+Pfeil), UiSegmented mit Farbe je Option"
    >
      <div class="space-y-4">
        <UiSlotPicker
          v-model="slotTimes"
          :days="[
            { key: 1, label: 'Fr 25.06.', windowStart: 600, windowEnd: 840 },
            { key: 2, label: 'Sa 26.06.', windowStart: 600, windowEnd: 840 },
          ]"
          :slot-minutes="45"
        />
        <UiSegmented
          v-model="wish"
          label="Wunsch"
          :options="[
            {
              value: '-1',
              label: 'Will gar nicht',
              icon: 'thumbs-down',
              tone: 'danger',
            },
            { value: '0', label: 'Normal' },
            {
              value: '1',
              label: 'Will ich haben',
              icon: 'thumbs-up',
              tone: 'accent',
            },
          ]"
        />
      </div>
    </UiCard>

    <UiShareLinkCard
      title="Link ohne Konto"
      description="UiShareLinkCard: Verleihseite, Anmeldelink"
      url="https://stocks.example/schichten/1/abc"
      qr=""
      :open="true"
      :blocked="false"
      :status="{ label: 'Offen', tone: 'success' }"
      reissue-message="Der alte Link geht danach nicht mehr."
    />

    <UiCard title="Karte mit Aktionen" description="Beschreibung">
      <template #actions><UiButton size="sm">Aktion</UiButton></template>
      Inhalt
      <template #footer
        ><UiButton variant="secondary">Fußzeile</UiButton></template
      >
    </UiCard>
  </div>

  <UiModal
    v-if="modalOpen"
    title="Dialog"
    dismissible
    @close="modalOpen = false"
  >
    <p>Inhalt des Dialogs.</p>
  </UiModal>
  <UiConfirmModal
    v-if="confirmOpen"
    title="Wirklich löschen?"
    message="Das lässt sich nicht rückgängig machen."
    @close="confirmOpen = false"
    @confirm="confirmOpen = false"
  />
</template>

<script setup lang="ts">
import { ref } from "vue";

/**
 * Reference of all base components in light and dark mode. New components are added here.
 */
const colors = [
  { name: "page", class: "bg-page" },
  { name: "surface", class: "bg-surface" },
  { name: "surface-muted", class: "bg-surface-muted" },
  { name: "line", class: "bg-line" },
  { name: "ink", class: "bg-ink" },
  { name: "ink-muted", class: "bg-ink-muted" },
  { name: "accent", class: "bg-accent" },
  { name: "accent-hover", class: "bg-accent-hover" },
];

const text = ref("");
const choice = ref<string | number | null>(null);
const checked = ref(true);
const options = [
  { value: 1, label: "Erste Möglichkeit" },
  { value: 2, label: "Zweite Möglichkeit" },
];
const modalOpen = ref(false);
const gridDay = ref("1");
const gridDays = [
  { key: "1", label: "Fr 25.06.", sub: "10:00–16:00", count: 3 },
  { key: "2", label: "Sa 26.06.", sub: "10:00–16:00", count: 0 },
];
const gridColumns = [
  { key: "Aufbau", title: "Aufbau" },
  { key: "Bierausschank", title: "Bierausschank", meta: "Zelt" },
];
const gridItems = ref([
  { id: 1, column: "Aufbau", start: 600, end: 690, label: "Aufbau" },
  { id: 2, column: "Bierausschank", start: 645, end: 810, label: "Bier" },
  {
    id: 3,
    column: "Bierausschank",
    start: 690,
    end: 780,
    label: "Bier 2",
    tone: "success" as const,
  },
]);
const moveGridItem = (value: {
  id: number | string;
  start: number;
  end: number;
}) => {
  gridItems.value = gridItems.value.map((item) =>
    item.id === value.id
      ? { ...item, start: value.start, end: value.end }
      : item,
  );
};
const confirmOpen = ref(false);
const slotTimes = ref<Record<string, [number, number][]>>({
  "1": [[645, 735]],
  "2": [[600, 700]],
});
const wish = ref("0");
const earlier = ref<string | number | null>(null);
</script>
