/**
 * Places outside a component where something dragged inside it can be dropped, e.g. the tabs of
 * the days (UiDayTabs) for a block of UiTimeGrid. Targets register under a shared key; the
 * dragging component asks which target lies under the pointer. A list per key, no state of a request.
 */
const targets = new Map<string, Map<string, HTMLElement>>();

export const registerDropTarget = (
  group: string,
  key: string,
  element: HTMLElement,
): (() => void) => {
  if (!targets.has(group)) {
    targets.set(group, new Map());
  }
  targets.get(group)!.set(key, element);
  return () => {
    if (targets.get(group)?.get(key) === element) {
      targets.get(group)!.delete(key);
    }
  };
};

/**
 * Key of the target under a point of the screen, or null.
 */
export const findDropTarget = (
  group: string,
  x: number,
  y: number,
): string | null => {
  for (const [key, element] of targets.get(group) ?? []) {
    const rect = element.getBoundingClientRect();
    if (
      x >= rect.left &&
      x <= rect.right &&
      y >= rect.top &&
      y <= rect.bottom
    ) {
      return key;
    }
  }
  return null;
};

/**
 * Mark the target under the pointer while dragging (data-drop-over), clear all with null.
 */
export const highlightDropTarget = (group: string, key: string | null) => {
  for (const [targetKey, element] of targets.get(group) ?? []) {
    if (targetKey === key) {
      element.dataset.dropOver = "true";
    } else {
      delete element.dataset.dropOver;
    }
  }
};

export default function useDropTargets() {
  return { registerDropTarget, findDropTarget, highlightDropTarget };
}
