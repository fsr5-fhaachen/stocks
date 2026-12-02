/*
 * Service worker of Stocks, for push (documentation/NOTIFICATIONS.md) and so that browsers on
 * Android offer to install the web app (they want a worker with a fetch handler). No cache, no
 * offline mode: every page load registers it with the scope "/", the push of the borrower page with
 * its own link as scope. Every push shows a notification at once (Safari requires that); a tap opens
 * its address.
 */

self.addEventListener("install", () => self.skipWaiting());
self.addEventListener("activate", (event) =>
  event.waitUntil(self.clients.claim()),
);

// pages come from the network as always; without network a short notice instead of the error page
// of the browser. Everything else (assets, polling, uploads) is not touched.
self.addEventListener("fetch", (event) => {
  if (event.request.mode !== "navigate") {
    return;
  }
  event.respondWith(
    fetch(event.request).catch(
      () =>
        new Response(
          '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Stocks</title><body style="font-family:system-ui,sans-serif;padding:2rem;text-align:center"><p>Keine Verbindung. Stocks braucht eine Internetverbindung.</p><p><button onclick="location.reload()">Erneut versuchen</button></p></body>',
          {
            status: 503,
            headers: { "Content-Type": "text/html; charset=utf-8" },
          },
        ),
    ),
  );
});

self.addEventListener("push", (event) => {
  let message = {};
  try {
    message = event.data ? event.data.json() : {};
  } catch (error) {
    message = { title: "Stocks", body: event.data ? event.data.text() : "" };
  }

  event.waitUntil(
    self.registration.showNotification(message.title || "Stocks", {
      body: message.body || "",
      icon: message.icon || "/web-app/icon-192.png",
      badge: "/web-app/icon-192.png",
      tag: message.tag,
      data: message.data || {},
    }),
  );
});

self.addEventListener("notificationclick", (event) => {
  event.notification.close();
  const url = new URL(
    (event.notification.data && event.notification.data.url) ||
      self.registration.scope,
    self.location.origin,
  ).href;

  event.waitUntil(
    self.clients
      .matchAll({ type: "window", includeUncontrolled: true })
      .then((windows) => {
        // an open window of the same address comes to the front, else a new one opens
        const open = windows.find((client) => client.url === url);
        if (open) {
          return open.focus();
        }
        return self.clients.openWindow(url);
      }),
  );
});
