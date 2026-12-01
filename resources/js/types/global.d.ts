export {};

declare global {
  const __PACKAGE_NAME__: string;
  const __PACKAGE_REPOSITORY_URL__: string;

  /**
   * Level of a location (App\Enums\LocationType); the building is optional.
   */
  type LocationType = "address" | "building" | "room" | "shelf" | "compartment";

  /**
   * Props every page gets, see app/Http/Middleware/HandleInertiaRequests.php.
   */
  interface SharedProps {
    auth: {
      user: {
        id: number;
        firstname: string;
        lastname: string;
        email: string;
        name: string;
      };
      permissions: string[];
    } | null;
    navigation: NavigationSection[];
    // keys of the active modules (logged in only), e.g. "loans", "catalog"
    modules: string[];
    organization: {
      name: string;
      short_name: string;
      accent_color: string;
      // null while no logo was uploaded (Admin › Einstellungen › Allgemein); logo_url is the logo
      // for dark backgrounds, logo_light_url the one for light backgrounds
      logo_url: string | null;
      logo_light_url: string | null;
      imprint_url: string | null;
      privacy_url: string | null;
    };
    flash: Record<"success" | "error" | "warning" | "info", string | null> & {
      // item with a new number whose label can be printed right away
      label?: { id: number; number: string } | null;
      // items made by duplicating, they have no label yet
      created?: { id: number; number: string; name: string }[] | null;
    };
    errors: Record<string, string>;
    serverTime: number;
    // surface of the page (e.g. the kiosk), null on the pc and the phone; see App\Support\Surface
    surface: Surface | null;
    // version below the menu (App\Support\AppVersion); null when logged out and on the kiosk
    app: {
      // "v0.3.0", "dev-<commit>" or "dev"
      version: string;
      commit: string | null;
      commit_url: string | null;
      // newer release on GitHub, only for those who manage the instance
      update: { tag: string; url: string } | null;
    } | null;
  }

  interface NavigationSection {
    key: string;
    title: string;
    entries: NavigationEntry[];
  }

  interface NavigationEntry {
    title: string;
    // null for a group, whose entries are in children
    href: string | null;
    icon: string;
    mobile: boolean;
    // short status beside the title (App\Support\Extensions\Navigation::add)
    badge?: {
      text: string;
      variant: "neutral" | "accent" | "success" | "warning" | "danger";
    } | null;
    children?: NavigationEntry[];
  }

  interface Surface {
    name: string;
    // path prefix, e.g. "/kiosk"
    base: string;
    layout: string;
    platform?: string;
    // false: no direct printing on this device; null or missing: the browser decides
    direct_print?: boolean | null;
    person?: { id: number; firstname: string; lastname: string } | null;
    // seconds until the surface locks itself
    expires_in?: number | null;
    lock_after_task?: boolean;
  }

  interface Option {
    value: string | number;
    label: string;
  }
}
