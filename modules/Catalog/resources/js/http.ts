/**
 * Small json requests of the public page (dashboard tile, free times of an entry).
 */
import type { BoxContent } from "./components/BoxContents.vue";

/**
 * Get json, null if the request failed.
 */
export const getJson = async <T>(url: string): Promise<T | null> => {
  const response = await fetch(url, {
    // a background request: it must not become the page that back() returns to
    headers: {
      Accept: "application/json",
      "X-Requested-With": "XMLHttpRequest",
    },
  });
  return response.ok ? ((await response.json()) as T) : null;
};

/**
 * One entry of the catalog as the server sends it to guests.
 */
export type CatalogEntry = {
  id: number;
  name: string;
  kind: "single" | "bulk" | "box";
  category: string | null;
  category_id: number | null;
  description: string | null;
  unit: string | null;
  total: number;
  photo: string | null;
  free: number | null;
};

export type PortalInfo = { key: string; label: string; path: string };

/**
 * Chosen positions and time of a portal, kept in the browser (sessionStorage) between catalog,
 * entry page and request form.
 */
export type Selection = {
  from: string | null;
  to: string | null;
  // "box": a part chosen from that box (id of the box entry)
  items: SelectionItem[];
};

export type SelectionItem = {
  id: number;
  name: string;
  quantity: number;
  box?: number | null;
};

/**
 * One line of the cart as the server checks it (route "<portal>/auswahl", SelectionCheck).
 */
export type CartLine = {
  id: number;
  box: number | null;
  asked_ids: number[];
  name: string | null;
  kind: "single" | "bulk" | "box" | null;
  unit: string | null;
  total: number;
  free: number | null;
  max: number;
  quantity: number;
  photo: string | null;
  gone: boolean;
  // the chosen box this line comes with
  covered_by: number | null;
  // what chosen boxes and parts bring of an entry (they count towards its quantity), the rest
  from_boxes: { id: number; name: string; quantity: number }[];
  loose: number;
  // what a chosen box brings (only boxes with public contents)
  contents: BoxContent[];
  notes: { type: "covered" | "short" | "partial" | "gone"; text: string }[];
};
