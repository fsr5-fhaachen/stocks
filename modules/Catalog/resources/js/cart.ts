import { computed, ref, watch } from "vue";
import { getJson, type CartLine, type PortalInfo } from "./http";
import { useSelection } from "./selection";

/**
 * Lines a cart may have (SelectionCheck::MAX_LINES).
 */
export const MAX_LINES = 50;

/**
 * The cart of a portal: the selection in the browser (ids, names, quantities, time) and its
 * check by the server with fresh previews, how much is free and notes (boxes and their contents).
 * Create it once per page and hand it to the components.
 */
export const useCart = (portal: PortalInfo) => {
  const selection = useSelection(portal.key);
  const lines = ref<CartLine[] | null>(null);
  const loading = ref(false);
  const failed = ref(false);

  let timer: ReturnType<typeof setTimeout> | undefined;
  let asked = 0;
  const load = () => {
    clearTimeout(timer);
    timer = setTimeout(async () => {
      const items = selection.value.items;
      if (!items.length) {
        lines.value = [];
        failed.value = false;
        return;
      }
      const query = new URLSearchParams();
      items.forEach((item, index) => {
        query.set(`items[${index}][id]`, String(item.id));
        query.set(`items[${index}][quantity]`, String(item.quantity));
        if (item.box) query.set(`items[${index}][box]`, String(item.box));
      });
      if (selection.value.from && selection.value.to) {
        query.set("from", selection.value.from);
        query.set("to", selection.value.to);
      }
      const ask = ++asked;
      loading.value = true;
      const answer = await getJson<{ lines: CartLine[] }>(
        `${portal.path}/auswahl?${query}`,
      ).catch(() => null);
      // a later change asked again meanwhile
      if (ask !== asked) return;
      loading.value = false;
      failed.value = answer === null;
      if (answer) {
        lines.value = answer.lines;
        adopt(answer.lines);
      }
    }, 300);
  };

  // the server knows the current id of an entry and merges lines of one entry
  const adopt = (checked: CartLine[]) => {
    const current = checked.filter((line) => !line.gone);
    const outdated = current.some(
      (line) => line.asked_ids.length > 1 || line.asked_ids[0] !== line.id,
    );
    if (!outdated) return;
    selection.value.items = selection.value.items.flatMap((item) => {
      const line = current.find(
        (line) =>
          (line.box ?? null) === (item.box ?? null) &&
          line.asked_ids.includes(item.id),
      );
      if (!line) return [item];
      if (line.asked_ids[0] !== item.id) return [];
      return [{ ...item, id: line.id, quantity: line.quantity }];
    });
  };

  watch(selection, load, { deep: true, immediate: true });

  const keyOf = (item: { id: number; box?: number | null }) =>
    `${item.box ?? "entry"}:${item.id}`;
  const find = (id: number, box: number | null = null) =>
    selection.value.items.find(
      (item) => item.id === id && (item.box ?? null) === box,
    );

  /**
   * Add a quantity of an entry or of a part of a box (adds up with a line already there).
   */
  const add = (
    item: { id: number; name: string; box?: number | null },
    quantity = 1,
    max: number | null = null,
  ) => {
    const chosen = find(item.id, item.box ?? null);
    if (chosen) {
      chosen.quantity =
        max === null
          ? chosen.quantity + quantity
          : Math.min(chosen.quantity + quantity, max);
    } else if (selection.value.items.length < MAX_LINES) {
      selection.value.items.push({
        id: item.id,
        name: item.name,
        quantity,
        box: item.box ?? null,
      });
    }
  };

  /**
   * Set the quantity of a line; 0 removes it.
   */
  const set = (id: number, box: number | null, quantity: number) => {
    if (quantity < 1) {
      remove(id, box);
      return;
    }
    const chosen = find(id, box);
    if (chosen) chosen.quantity = quantity;
  };

  const remove = (id: number, box: number | null = null) => {
    selection.value.items = selection.value.items.filter(
      (item) => !(item.id === id && (item.box ?? null) === box),
    );
  };

  const quantityOf = (id: number, box: number | null = null) =>
    find(id, box)?.quantity ?? 0;

  // lines on top, the lines that come with a chosen box under it
  const groups = computed(() => {
    const all = lines.value ?? [];
    const top = all.filter(
      (line) =>
        line.covered_by === null ||
        !all.some(
          (other) =>
            other.kind === "box" &&
            other.box === null &&
            other.id === line.covered_by,
        ),
    );
    return top.map((line) => ({
      line,
      children:
        line.kind === "box" && line.box === null
          ? all.filter(
              (other) => other !== line && other.covered_by === line.id,
            )
          : [],
    }));
  });

  const count = computed(() => selection.value.items.length);
  const blocked = computed(() => (lines.value ?? []).some((line) => line.gone));

  return {
    selection,
    lines,
    groups,
    loading,
    failed,
    count,
    blocked,
    add,
    set,
    remove,
    quantityOf,
    keyOf,
    reload: load,
  };
};

export type Cart = ReturnType<typeof useCart>;
