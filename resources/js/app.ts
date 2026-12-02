import { createApp, h, type DefineComponent } from "vue";
import "../css/app.css";
import { createInertiaApp } from "@inertiajs/vue3";
import { library } from "@fortawesome/fontawesome-svg-core";
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome";
import AuthLayout from "./layouts/AuthLayout.vue";
import PublicLayout from "./layouts/PublicLayout.vue";
import SurfaceLayout from "./layouts/SurfaceLayout.vue";
import coreIcons from "./icons";
import FileViewer from "./components/ui/FileViewer.vue";
import { trackHistory } from "./composables/useBackNavigation";

// icons of the core and of all modules (modules/<Module>/resources/js/icons.ts)
const moduleIcons = import.meta.glob<{ default: typeof coreIcons }>(
  "../../modules/*/resources/js/icons.ts",
  { eager: true },
);
library.add(
  ...coreIcons,
  ...Object.values(moduleIcons).flatMap((icons) => icons.default),
);

// pages of the core and of the modules; module pages are named "<Module>::<Page>"
const pages = import.meta.glob<DefineComponent>("./pages/**/*.vue");
const modulePages = import.meta.glob<DefineComponent>(
  "../../modules/*/resources/js/pages/**/*.vue",
);

/**
 * Find the page component of a page name.
 */
const resolvePage = (name: string) => {
  const [module, page] = name.includes("::") ? name.split("::") : [null, name];
  const path = module
    ? `../../modules/${module}/resources/js/pages/${page}.vue`
    : `./pages/${page}.vue`;
  const loader = (module ? modulePages : pages)[path];

  if (!loader) {
    throw new Error(`Page not found: ${name}`);
  }

  return loader();
};

/**
 * Default layout by the name of the page. A page can set its own layout with defineOptions.
 * Everything else gets the layout of its surface (SurfaceLayout): the app on the pc and the
 * phone, the kiosk layout on the kiosk.
 */
const layoutOf = (name: string) => {
  if (name.startsWith("Auth/") || name === "Setup") {
    return AuthLayout;
  }
  // scanned labels without login
  if (name.startsWith("Public/")) {
    return PublicLayout;
  }
  return SurfaceLayout;
};

// "Zurück" of the logged in area needs the way through this tab from the first page on
trackHistory();

createInertiaApp({
  title: (title) => (title ? `${title} · Stocks` : "Stocks"),
  resolve: async (name) => {
    const page = await resolvePage(name);
    page.default.layout ??= layoutOf(name);
    return page;
  },
  progress: {
    color: "rgb(var(--color-accent, 34 148 140))",
  },
  setup({ el, App, props, plugin }) {
    // the file viewer of the home screen app on iOS (pdfs with share button) lies over every page
    createApp({ render: () => [h(App, props), h(FileViewer)] })
      .use(plugin)
      .component("FontAwesomeIcon", FontAwesomeIcon)
      .mount(el);
  },
});

// the service worker on every page (also guests, kiosk, borrower page), so Chrome and Samsung
// Internet on Android offer to install the web app; push registers its own scope on top
if ("serviceWorker" in navigator) {
  window.addEventListener("load", () => {
    navigator.serviceWorker.register("/sw.js", { scope: "/" }).catch(() => {});
  });
}
