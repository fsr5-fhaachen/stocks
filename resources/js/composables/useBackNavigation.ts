import { computed, nextTick, onMounted, onUnmounted, ref } from "vue";
import { router, usePage } from "@inertiajs/vue3";

/**
 * "Zurück" of the logged in area (LayoutBackButton in AppLayout).
 *
 * If the entry before the current one in the history of this tab is a page of the logged in area,
 * "Zurück" is the back button of the browser: Inertia restores that page as it was (search,
 * filters and sorting from the address, scroll position, entries already loaded).
 *
 * Otherwise (opened by a link or a scanned code, new tab, freshly started home screen app, the
 * page before is the login or a public page) it goes one level up, see parentOf(). So "Zurück"
 * never leaves Stocks. AppLayout marks every entry of the history it shows.
 */

type BrowserNavigation = {
  currentEntry: { key: string; index: number } | null;
  entries(): { key: string }[];
};

// Navigation API (Chrome, Edge, Safari from 26.2, Firefox from 147): the browser names every
// entry of this tab with a key that stays through reloads; the keys of the marked entries are
// remembered per tab, more than LIMIT are not
const KEYS = "stocks.back.keys";
const LIMIT = 100;
const browser = () =>
  (window as unknown as { navigation?: BrowserNavigation }).navigation;
let appKeys: string[] = [];

// older browsers: the pages shown since the last full page load of this tab, only in memory, so
// after a reload or a page of another site "Zurück" goes one level up
type Entry = { path: string; app: boolean };
let trail: Entry[] = [];
let index = 0;

const here = () => window.location.pathname;

/**
 * Follows the history of this tab from the first page on. Called once in app.ts, before the first
 * page, because that may be the login or a public page without AppLayout.
 */
export const trackHistory = () => {
  if (browser()) {
    try {
      appKeys = JSON.parse(sessionStorage.getItem(KEYS) ?? "[]");
    } catch {
      // no sessionStorage (e.g. blocked): remembered until the next full page load only
    }
    return;
  }

  trail = [{ path: here(), app: false }];
  index = 0;
  // "navigate" fires for new entries and for back and forward, not for a replaced entry
  router.on("navigate", (event) => {
    if (event.detail.type === "visit") {
      trail = [...trail.slice(0, index + 1), { path: here(), app: false }];
      index = trail.length - 1;
    } else if (event.detail.type === "history") {
      // the neighbour with this address, back first; unknown: start again from here
      const step = [index - 1, index + 1].find(
        (candidate) => trail[candidate]?.path === here(),
      );
      if (step === undefined) {
        trail = [{ path: here(), app: false }];
      }
      index = step ?? 0;
    }
  });
  // a replaced entry (redirect, one level up) keeps its place with the new address
  router.on("success", () => {
    trail[index].path = here();
  });
};

const markAppPage = () => {
  const navigation = browser();
  if (!navigation) {
    trail[index].app = true;
    return;
  }
  const key = navigation.currentEntry?.key;
  if (key && !appKeys.includes(key)) {
    appKeys = [...appKeys, key].slice(-LIMIT);
    try {
      sessionStorage.setItem(KEYS, JSON.stringify(appKeys));
    } catch {
      // see trackHistory()
    }
  }
};

const previousIsAppPage = (): boolean => {
  const navigation = browser();
  if (!navigation) {
    return trail[index - 1]?.app === true;
  }
  const position = navigation.currentEntry?.index ?? 0;
  const previous = navigation.entries()[position - 1];
  return previous !== undefined && appKeys.includes(previous.key);
};

/**
 * One level up without a history: the nearest menu entry above the path, otherwise the dashboard.
 * "/inventory/items/5/edit" leads to "/inventory/items". Only addresses of the menu are used,
 * because they exist and the user may open them; a cut path like "/admin/roles/5" may be no page.
 */
export const parentOf = (path: string, hrefs: string[]): string =>
  hrefs
    .filter((href) => path.startsWith(`${href}/`))
    .sort((a, b) => b.length - a.length)[0] ?? "/dashboard";

export default function useBackNavigation() {
  const page = usePage<SharedProps>();
  const path = computed(() => page.url.split("?")[0]);
  const hasPrevious = ref(false);

  let mounted = false;
  const refresh = () => {
    // a page with another layout has removed this one by then and is no page of the app
    if (mounted) {
      markAppPage();
      hasPrevious.value = previousIsAppPage();
    }
  };

  let stop = () => {};
  onMounted(() => {
    mounted = true;
    refresh();
    stop = router.on("navigate", () => nextTick(refresh));
  });
  onUnmounted(() => {
    mounted = false;
    stop();
  });

  const parent = () =>
    parentOf(
      path.value,
      page.props.navigation
        .flatMap((section) => section.entries)
        .flatMap((entry) => [entry, ...(entry.children ?? [])])
        .map((entry) => entry.href)
        .filter((href): href is string => href !== null),
    );

  return {
    // the dashboard is the top level: "Zurück" only with a page to go back to
    visible: computed(() => hasPrevious.value || path.value !== "/dashboard"),
    // one level up replaces the entry: the next "Zurück" goes on upwards instead of back here
    back: () =>
      previousIsAppPage()
        ? window.history.back()
        : router.visit(parent(), { replace: true }),
  };
}
