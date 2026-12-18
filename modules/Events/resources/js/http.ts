/**
 * Helpers of the event module's pages.
 */

/**
 * Date and time in German, e.g. "25.06.2027, 10:00".
 */
export const formatDateTime = (value: string) =>
  new Date(value).toLocaleString("de-DE", {
    day: "2-digit",
    month: "2-digit",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  });

// Laravel sets the cookie XSRF-TOKEN; sent back as header it passes the csrf check
const xsrfToken = () =>
  decodeURIComponent(
    document.cookie
      .split("; ")
      .find((cookie) => cookie.startsWith("XSRF-TOKEN="))
      ?.slice("XSRF-TOKEN=".length) ?? "",
  );

export type JsonResult<T> =
  { ok: true; data: T } | { ok: false; errors: Record<string, string> };

/**
 * Send json and get json back (the tab "Schichtplan" loads and changes its data this way).
 * Validation errors come back as the first message per field.
 */
export const sendJson = async <T>(
  method: "GET" | "POST" | "PUT" | "PATCH" | "DELETE",
  url: string,
  data?: Record<string, unknown>,
): Promise<JsonResult<T>> => {
  let response: Response;
  try {
    response = await fetch(url, {
      method,
      headers: {
        Accept: "application/json",
        "Content-Type": "application/json",
        "X-Requested-With": "XMLHttpRequest",
        "X-XSRF-TOKEN": xsrfToken(),
      },
      body: data && method !== "GET" ? JSON.stringify(data) : undefined,
    });
  } catch {
    return { ok: false, errors: { network: "Keine Verbindung zum Server." } };
  }
  const body = await response.json().catch(() => ({}));
  if (response.ok) {
    return { ok: true, data: body as T };
  }
  const errors: Record<string, string> = {};
  for (const [field, messages] of Object.entries(body.errors ?? {})) {
    errors[field] = (messages as string[])[0];
  }
  if (!Object.keys(errors).length) {
    errors.message = body.message || "Das hat nicht geklappt.";
  }
  return { ok: false, errors };
};

/**
 * Wall clock minute of a plan day as "HH:MM" and back; minutes after midnight belong to the
 * next day ("02:00 (+1)" is 1560).
 */
export const minuteLabel = (minute: number): string => {
  const inDay = minute % 1440;
  const text = `${String(Math.floor(inDay / 60)).padStart(2, "0")}:${String(inDay % 60).padStart(2, "0")}`;
  return minute >= 1440 ? `${text} (+1)` : text;
};

export const timeValue = (minute: number): string =>
  minuteLabel(minute).slice(0, 5);

/**
 * "HH:MM" of a time field as minute of the day; "nextDay" adds 24 hours.
 */
export const parseTime = (value: string, nextDay = false): number => {
  const [hours, minutes] = value.split(":").map(Number);
  return (hours || 0) * 60 + (minutes || 0) + (nextDay ? 1440 : 0);
};

export type PlanDay = {
  id: number;
  date: string;
  label: string;
  starts_minute: number;
  ends_minute: number;
  shifts_count: number;
};

export type PlanShift = {
  id: number;
  shift_plan_day_id: number;
  name: string;
  description: string | null;
  place: string | null;
  starts_minute: number;
  ends_minute: number;
  capacity: number;
  optional_capacity: number;
  is_floater: boolean;
  time: string;
};

export type PlanData = {
  can_manage: boolean;
  plan: {
    id: number;
    slot_minutes: number;
    columns: string[];
    days: PlanDay[];
    shifts: PlanShift[];
    stats: { shifts: number; places: number; optional_places: number };
  } | null;
  event_days: { date: string; label: string }[];
  earlier_plans: Option[];
  defaults: {
    slot_minutes: number;
    starts_minute: number;
    ends_minute: number;
  };
  message?: string | null;
};

export const FLOATER_COLUMN = "__floater";

export type PublicShift = {
  id: number;
  day: number;
  name: string;
  description: string | null;
  place: string | null;
  starts_minute: number;
  ends_minute: number;
  time: string;
  capacity: number;
  optional_capacity: number;
  is_floater: boolean;
};

/**
 * A shift plan as helpers see it on the public pages.
 */
export type PublicPlan = {
  id: number;
  event: {
    name: string;
    starts_at: string;
    ends_at: string;
    place: string | null;
    contact: string | null;
  };
  intro: string | null;
  slot_minutes: number;
  show_names: boolean;
  days: {
    id: number;
    label: string;
    date: string;
    starts_minute: number;
    ends_minute: number;
  }[];
  shifts: PublicShift[];
};

export type AssignedHelper = {
  id: number;
  helper_id: number;
  name: string;
  manual: boolean;
  // mark beside the name: wish, refuses, part of the time, no time
  flag: "want" | "avoid" | "partial" | "no_time" | null;
};

export type OpenPlace = {
  shift_id: number;
  day_id: number;
  day: string;
  name: string;
  time: string;
  places: number;
  capacity?: number;
  reason?: string;
};

/**
 * Mode "Einteilen" of the tab "Schichtplan" (AssignmentData::for).
 */
export type AssignmentState = {
  published_at: string | null;
  assigned_at: string | null;
  seed: number | null;
  max_shifts_per_day: number;
  helpers: number;
  complete: number;
  places: number;
  missing: number;
  assignments: number;
  // false while no mail server is set up (or mails are muted): publishing sends nothing
  mail_ready: boolean;
  mail_receivers: number;
  shifts: Record<number, { assigned: AssignedHelper[] }>;
  open: OpenPlace[];
  optional_open: OpenPlace[];
  problems: {
    kind: "over" | "overlap" | "changed" | "late";
    text: string;
    shift_id: number | null;
  }[];
  loads: Record<number, { count: number; minutes: number }>;
  message?: string | null;
};

export type CandidateGroup = {
  key: "want" | "normal" | "avoid" | "partial" | "none" | "busy";
  title: string;
  options: { value: number; label: string; warn: boolean; disabled: boolean }[];
};
