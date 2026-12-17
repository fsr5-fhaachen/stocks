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
