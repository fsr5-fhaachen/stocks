import { ref, watch, type Ref } from "vue";
import type { Selection } from "./http";

/**
 * What a guest chose in a portal (time and positions), kept in sessionStorage so that catalog,
 * entry page and request form share it without an account. One selection per portal.
 */
export const useSelection = (portal: string): Ref<Selection> => {
  const key = `catalog.selection.${portal}`;
  const empty: Selection = { from: null, to: null, items: [] };
  let stored: Selection = empty;
  try {
    stored = { ...empty, ...JSON.parse(sessionStorage.getItem(key) ?? "null") };
  } catch {
    stored = empty;
  }
  const selection = ref<Selection>(stored);
  watch(
    selection,
    (value) => {
      try {
        sessionStorage.setItem(key, JSON.stringify(value));
      } catch {
        // private windows can refuse the storage; the selection then lives on this page only
      }
    },
    { deep: true },
  );
  return selection;
};

/**
 * Value of an <input type="datetime-local"> for an ISO time, in the time of the browser.
 */
export const toLocalInput = (iso: string | null): string => {
  if (!iso) {
    return "";
  }
  const date = new Date(iso);
  const pad = (value: number) => String(value).padStart(2, "0");
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
};

/**
 * ISO time of a datetime-local value, null if empty or invalid.
 */
export const fromLocalInput = (value: string | null): string | null => {
  if (!value) {
    return null;
  }
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? null : date.toISOString();
};

/**
 * Short German time span, e.g. "Fr 05.12., 14:00 – So 07.12., 18:00".
 */
export const formatSpan = (from: string, to: string): string => {
  const format = new Intl.DateTimeFormat("de-DE", {
    weekday: "short",
    day: "2-digit",
    month: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
  });
  return `${format.format(new Date(from))} – ${format.format(new Date(to))}`;
};
