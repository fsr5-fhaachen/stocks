/**
 * Small json requests of the public page (dashboard tile, free times of an entry).
 */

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
  items: { id: number; name: string; quantity: number; max: number }[];
};
