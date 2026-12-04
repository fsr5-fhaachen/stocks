# Kern

Der Kern von Stocks verwaltet Konten, Rollen, Module und Einstellungen. Fachliche Funktionen wie Inventar und Verleih kommen ab Phase 1 dazu; sie hängen sich über die Erweiterungspunkte in [MODULES.md](MODULES.md) ein.

## Inhalt

- [Aufbau](#aufbau)
- [Anmeldung und Konten](#anmeldung-und-konten)
- [Rollen und Rechte](#rollen-und-rechte)
- [Einstellungen](#einstellungen)
- [Benachrichtigungen](#benachrichtigungen)
- [Kiosk](#kiosk)
- [Änderungsprotokoll](#änderungsprotokoll)
- [Oberfläche](#oberfläche)
- [Datenbank](#datenbank)
- [Routen](#routen)
- [Tests](#tests)

## Aufbau

| Ordner | Inhalt |
|---|---|
| `app/Actions` | Ein fachlicher Vorgang je Klasse, Methode `handle()`. Hier stehen die Regeln. |
| `app/Http/Controllers` | Nehmen die Anfrage an, prüfen die Eingaben mit `validate()`, rufen eine Action, geben die Seite oder eine Weiterleitung zurück. |
| `app/Http/Middleware` | Einrichtung, deaktivierte Konten, Module |
| `app/Models` | Eloquent-Modelle. Jedes Modell mit fachlicher Bedeutung wird auditiert. |
| `app/Support` | Bausteine ohne Fachbezug: Modul-Registry, Erweiterungspunkte, Oberflächen (`Surface`), Einstellungen, Tabellen, Rechte-Regel, QR-Codes |
| `modules/` | Module, siehe [MODULES.md](MODULES.md) |
| `resources/js/components/ui` | Designsystem, siehe `/styleguide` |
| `resources/js/pages` | Inertia-Seiten des Kerns |

Rechte werden in Routen mit `can:<recht>` geprüft. Regeln, die über ein einzelnes Recht hinausgehen (z. B. die Vergaberegel), prüfen die Actions, damit sie auch bei direkten Anfragen gelten.

## Anmeldung und Konten

- Konten entstehen nur per Einladung (`InviteUser`). Der Link gilt `stocks.invitation_lifetime_days` Tage und einmal; gespeichert wird nur der SHA-256-Hash des Tokens. Eine neue Einladung an dieselbe Adresse ersetzt die alte.
- `AcceptInvitation` legt das Konto mit den Rollen der Einladung an. Die Rollen wurden beim Einladen gegen die Rechte der einladenden Person geprüft.
- Anmeldung mit E-Mail-Adresse (klein geschrieben gespeichert) und Passwort. Fünf Fehlversuche je Adresse und IP-Adresse sperren für eine Minute.
- Passwörter: mindestens 12 Zeichen. Mit `CHECK_LEAKED_PASSWORDS=true` werden zusätzlich bekannte geleakte Passwörter abgelehnt (Abfrage bei haveibeenpwned.com).
- „Passwort vergessen“ nutzt den Passwort-Broker von Laravel. Die Antwort ist immer gleich, ob es die Adresse gibt oder nicht.
- Deaktivierte Konten können sich nicht anmelden; eine laufende Sitzung endet bei der nächsten Anfrage (`EnsureUserIsActive`).
- Im Profil ändert jede Person Name, Passwort (mit dem aktuellen Passwort) und, wenn das Modul Kiosk an ist und sie `kiosk.use` hat, die Kiosk-PIN. Die PIN selbst (Spalte `users.pin`, Regel `App\Rules\KioskPin`, Zurücksetzen in der Kontenverwaltung) bleibt im Kern.

## Rollen und Rechte

Der Code prüft nur Rechte, nie Rollennamen. Rechte heißen `bereich.tätigkeit` und stehen mit Beschreibung in `config/stocks.php` (Kern) bzw. in der `module.json` eines Moduls.

| Recht | Erlaubt |
|---|---|
| `users.view` | Kontenliste sehen |
| `users.invite` | Konten einladen, Einladungen zurückziehen |
| `users.manage` | Konten bearbeiten, deaktivieren, PIN zurücksetzen |
| `users.delete` | Konten löschen |
| `roles.manage` | Rollen anlegen, ändern, löschen und zuweisen |
| `modules.manage` | Module ein- und ausschalten |
| `settings.manage` | Einstellungen ändern, Styleguide |
| `audit.view` | Änderungsprotokoll lesen |
| `inventory.*`, `locations.manage`, `inventory.options.manage` | Inventar, siehe [INVENTORY.md](INVENTORY.md#rechte) |
| `labels.print`, `labels.manage` | Etiketten und Drucker, siehe [LABELS.md](LABELS.md#rechte) |
| `kiosk.use`, `kiosk.devices.manage` | Kiosk, siehe [KIOSK.md](KIOSK.md#rechte) |
| `loans.*` | Modul Verleih, siehe [LOANS.md](LOANS.md#rechte) |

**Admin** ist eine Systemrolle: Sie hat immer alle Rechte, auch die später hinzugefügter Module (`stocks:sync`), und lässt sich weder ändern noch löschen. Die übrigen Startrollen (`config/stocks.php`) entstehen einmal bei der Einrichtung und sind danach frei änderbar. Module geben ihnen eigene Rechte über `start_roles` in der `module.json` mit.

**Vergaberegel** (`App\Support\Permissions\GrantCheck`): Niemand vergibt mehr, als er selbst hat.

- Eine Rolle bekommt nur Rechte, die die handelnde Person selbst hat (`SaveRole`).
- Eine Rolle mit Rechten, die der handelnden Person fehlen, kann sie weder ändern noch löschen.
- Rollen werden nur zugewiesen oder entzogen, wenn die handelnde Person alle Rechte der Rolle hat; dafür braucht sie außerdem `roles.manage`. Das gilt auch für Rollen in Einladungen.
- Konten werden nur bearbeitet, deaktiviert, gelöscht oder in der PIN zurückgesetzt, wenn die handelnde Person alle Rollen des Kontos vergeben könnte. Das eigene Konto wird dort nie bearbeitet.
- Das letzte aktive Admin-Konto bleibt Admin, aktiv und bestehen.
- Rollen, die noch Konten haben, lassen sich nicht löschen.

## Einstellungen

`App\Support\Settings` liest und schreibt die Tabelle `settings`. Jeder Schlüssel hat einen Vorgabewert in `Settings::DEFAULTS`, alle Werte liegen im Cache und der Cache wird bei jeder Änderung geleert. Jede Änderung wird auditiert.

| Schlüssel | Bedeutung |
|---|---|
| `organization.name`, `organization.short_name` | Name in Menü, E-Mails, Titel |
| `organization.accent_color` | Akzentfarbe, wird in `app.blade.php` als CSS-Variable gesetzt |
| `organization.logo_path`, `organization.logo_light_path`, `organization.favicon_path`, `organization.print_logo_path`, `organization.app_icon_path` | Logo für dunkle und für helle Hintergründe, Favicon, Druck-Logo und Symbol für den Home-Bildschirm auf S3, siehe unten |
| `organization.address` | Anschrift, eine Zeile je Adresszeile; Briefkopf der Box-Inhaltsliste |
| `organization.phone` | zentrale Telefonnummer (seit Phase 5), z. B. auf der Verleihseite; Konten haben keine Telefonnummer |
| `legal.imprint_url`, `legal.privacy_url`, `legal.contact_email` | Rechtliche Links |
| `mail.from_name`, `mail.from_address` | Absender aller E-Mails; ohne Adresse gilt `MAIL_FROM_ADDRESS` |
| `mail.host`, `mail.port`, `mail.username`, `mail.password`, `mail.encryption` | Mailserver (SMTP); das Passwort verschlüsselt mit `APP_KEY`. Ohne Server gelten die `MAIL_*`-Variablen, siehe unten |
| `setup.completed_at` | Zeitpunkt der Einrichtung; ohne ihn leitet jede Seite auf `/setup` |
| `demo.seeded_at`, `demo.labels` | Zeitpunkt der Demo-Daten und die Codes des Testetiketten-Blatts, siehe [DEMO.md](DEMO.md); leer in einer echten Instanz |

**E-Mail** (Verwaltung › Einstellungen › Benachrichtigungen, bis Phase 4 „E-Mail“, `settings.manage`): Server, Port, Verschlüsselung (STARTTLS oder SSL/TLS), Benutzer, Passwort und Absender. `App\Support\MailSettings::apply()` setzt sie vor jeder Anfrage (Middleware `ApplyMailSettings`) und jedem Job (`Queue::before`) als SMTP-Mailer; ist kein Server eingetragen, bleibt die Umgebung (`MAIL_MAILER`, `MAIL_HOST` …). Das Passwort geht nie an den Browser; ein leeres Feld behält das gespeicherte. Der **Status** ist eine echte Anmeldung am Server (Timeout 10 s), 5 Minuten im Cache und nach jedem Speichern oder „Erneut prüfen“ neu. Das Menü zeigt ihn als Badge am Eintrag Benachrichtigungen („verbunden“/„getrennt“, bei zugeklappter Gruppe ein roter Punkt); die Seite liest dafür nur den Cache und baut nie selbst eine Verbindung auf. „Test-Mail senden“ schickt eine kurze Mail an eine frei wählbare Adresse (Vorgabe: die eigene) und zeigt den Fehler des Servers, wenn sie nicht rausgeht.

Module bringen eigene Schlüssel mit (`Settings::addDefaults()`, Präfix = Modulschlüssel, z. B. `loans.buffer_hours`); sie liegen in derselben Tabelle, `Settings::module('loans')` liefert sie gesammelt.
| `inventory.number_prefix` | Präfix neuer Artikelnummern, siehe [INVENTORY.md](INVENTORY.md#artikelnummern) |
| `labels.base_url`, `labels.base_url_confirmed` | Adresse in den Codes der Etiketten und die vor dem ersten Druck bestätigte Adresse, siehe [LABELS.md](LABELS.md#kurzlink-und-code) |

**Logo und Favicon** lädt man unter Verwaltung › Einstellungen › Allgemein hoch (`settings.manage`). `App\Support\Branding` legt sie auf S3 unter `branding/` ab und merkt sich den Pfad in den Einstellungen; ein neues Bild ersetzt und löscht das alte. Ausgeliefert werden sie über `/branding/{Art}` (alle Arten aus `Branding::KINDS`; bis v0.1.1 fehlte `logo_light` in der Route, das helle Logo kam als 404), mit dem Typ aus den Bytes des Bildes (`Branding::mimeType()`, nicht dem Typ von S3: mit einem allgemeinen Typ zeigte der Browser kein PNG-Favicon), auch an Gäste (Anmeldeseite, Browser-Tab), mit einer Woche Browser-Cache; der Dateiname steckt in der Adresse, so erscheint ein neues Bild sofort. Ohne eigenes Favicon gilt `public/favicon.ico`, ohne Logo steht nur der Name. Das **Druck-Logo** (`print_logo`) kommt auf Etiketten und die Inhaltsliste einer Box (`Branding::printKind()`); ohne eigenes gilt das Logo. So kann am Bildschirm ein helles Logo stehen und auf Papier und dem Niimbot ein dunkles. Das Logo steht oben links in der Seitenleiste als Quadrat von 64 Pixeln neben dem Kurznamen (`LayoutBrand size="nav"`), in der oberen Leiste am Handy und am Kiosk klein neben dem Namen und auf der Anmeldeseite mittig über dem Namen als Quadrat von 250 Pixeln (auf schmalen Bildschirmen 60 % der Breite). Am besten passt ein quadratisches Logo. Logo: PNG, JPG oder WebP bis 2 MB; Favicon: PNG oder ICO bis 512 KB; SVG ist verboten, weil es Skripte enthalten kann.

**Zwei Logos** (seit Review Phase 5): Das bisherige „Logo“ ist das für dunkle Hintergründe (dunkler Modus, z. B. weiß). Dazu kommt das **Logo für helle Hintergründe** (`logo_light`): im hellen Modus auf allen Oberflächen (Seitenleiste, Anmeldung, Kiosk, Verleihseite; `LayoutOrganizationLogo` rendert beide und blendet per `dark:` um, ohne Neuladen) und als **Icon auf dem Home-Bildschirm** (`WebAppController`: Logo auf Weiß, 80 % der Fläche). Gibt es nur eines, gilt es in beiden Modi. Ohne helles Logo zeigt das Icon ein weißes „S“ auf der Akzentfarbe (`resources/fonts/Inter-Bold-S.ttf`, nur dieser Buchstabe aus Inter, OFL-Lizenz daneben). Die Adresse der Icons trägt eine Version aus hellem Logo und Akzentfarbe (`Branding::iconVersion()`), `background_color` der Manifeste ist Weiß mit hellem Logo, sonst die Akzentfarbe (`Branding::iconBackground()`, auch Kiosk und Verleihseite). Ein schon abgelegtes Icon tauscht iOS nicht aus: neu zum Home-Bildschirm hinzufügen. **Eigenes Symbol** (seit v0.1.1, Art `app_icon`): steht es in den Einstellungen, ist es das Icon und füllt es ganz, ohne Rand, mittig quadratisch zugeschnitten (durchsichtige Stellen weiß); Reihenfolge `Branding::iconKind()`: eigenes Symbol, helles Logo, „S“. Version und Hintergrund der Manifeste berücksichtigen es. **Große Bilder** (v0.1.1): Logos und das eigene Symbol werden beim Hochladen auf höchstens 1024 Pixel verkleinert und als PNG gespeichert (`Branding::MAX_STORED_SIZE`), ein PNG-Favicon auf 256 Pixel (`MAX_FAVICON_SIZE`, Firefox zeigt sehr große Favicons gar nicht), ein ICO-Favicon bleibt, wie es ist, ebenso ein kleines Bild, das GD nicht lesen kann (z. B. WebP im Container). Anlass: ein Symbol mit 4000 × 4000 Pixeln brauchte beim Öffnen 64 MB und sprengte das Speicherlimit. Jedes Öffnen mit GD läuft über `App\Support\ImageDecoding::process()`: Größe aus dem Kopf der Datei, höchstens 40 Megapixel, Speicherlimit nur solange das Bild offen ist erhöht. Ein Bild, das nicht geöffnet werden kann, wird übersprungen (Icon: nächste Stufe, PDF und Mail: ohne Logo, Vorschaubild: das Foto). `Branding::pngFor($kind, 400)` liefert ein Bild als verkleinertes PNG mit Transparenz (auch Palette-PNGs), zwischengespeichert nach Pfad; PDFs und Mails nutzen es. `Branding::mailKind()`: Druck-Logo, sonst helles Logo.

**Akzentfarbe:** kommt nur aus den Einstellungen (`<style>` in `app.blade.php`); `app.css` definiert sie nicht, der Rückfallwert steht in `tailwind.config.cjs`. Vorher hat `app.css` sie je nach Ladereihenfolge überschrieben.

## Benachrichtigungen

Seit Phase 5: Helfer für E-Mail und Push (`NotificationEvents`, `StocksNotification`), Konto-Einstellungen im Profil, Geräte mit Push, Service Worker `public/sw.js`, Befehl `stocks:notify-test`. Beschrieben in [NOTIFICATIONS.md](NOTIFICATIONS.md). Die Seite Verwaltung › Einstellungen › Benachrichtigungen zeigt außerdem die fehlgeschlagenen Aufträge der Warteschlange und den Zustand von Push.

## Kiosk

Der Kiosk ist seit Phase 4 das Modul `modules/Kiosk`, beschrieben in [KIOSK.md](KIOSK.md). Der Kern kennt dafür nur die **Oberfläche** (`App\Support\Surface`): ein Request-Attribut, das sagt, auf welcher Oberfläche eine Seite läuft (Präfix der Adressen, Layout, Ziel nach einem Vorgang). Ohne Oberfläche ist es der PC oder das Handy. Controller fragen `Surface::route()`, `Surface::link()` und `Surface::finish()`, Seiten bauen ihre Adressen mit `url()` aus `useSurface()`. Welche Routen eine Oberfläche hat, melden der Kern und die Module mit eigenen Routendateien beim Erweiterungspunkt `SurfaceRoutes` an ([MODULES.md](MODULES.md)).

## Änderungsprotokoll

`owen-it/laravel-auditing` schreibt jede Änderung auditierter Modelle. Besondere Ereignisse (`rolesUpdated`, `permissionsUpdated`, `pinReset`) schreibt `AuditRecorder`. Die Seite Verwaltung → Protokoll formatiert die Einträge mit `AuditLogFormatter`; Typ, Name und Feldbezeichnungen liefern die Modelle selbst über das Interface `AuditSubject`. Passwort, PIN und Tokens werden nie protokolliert.

## Oberfläche

- **Layouts:** `AppLayout` (Seitenleiste am PC, Leiste unten am Handy), `AuthLayout` (Anmeldung, Einrichtung). Das Layout ergibt sich aus dem Seitennamen (`resources/js/app.ts`); Seiten ohne eigene Regel bekommen `SurfaceLayout`, das das Layout der Oberfläche nimmt (am Kiosk `Kiosk::KioskLayout` aus dem Modul) und sonst `AppLayout`.
- **Menü:** kommt vom Server (`App\Support\Extensions\Navigation`), gruppiert nach Aufgabe: Übersicht, Inventar, Verleih, Verwaltung. Höchstens zwei Ebenen; Einträge ohne Recht und leere Bereiche erscheinen nicht. Am Handy zeigt die untere Leiste die Einträge mit `mobile: true` (höchstens vier) und „Mehr“.
- **Farben:** Tokens als CSS-Variablen in `resources/css/app.css` (`page`, `surface`, `surface-muted`, `line`, `ink`, `ink-muted`, `accent`, `accent-hover`). Komponenten nutzen nur diese Namen.
- **Komponenten:** `resources/js/components/ui`, automatisch als `Ui…` registriert. Alle stehen auf `/styleguide`.
- **Icons:** Font Awesome Solid. Genutzte Icons stehen in `resources/js/icons.ts` bzw. `modules/<Modul>/resources/js/icons.ts`.
- **Schrift:** Inter wird mitgeliefert (`@fontsource-variable/inter`); es werden keine Schriften oder Skripte von fremden Servern geladen.

## Datenbank

| Tabelle | Zweck |
|---|---|
| `users` | Konten (`firstname`, `lastname`, `email`, `password`, `pin`, `is_disabled`, `last_login_at`, `notification_preferences`) |
| `push_subscriptions` | Push-Abos je Gerät (`subscribable`: Konto oder Buchung, `endpoint`, Schlüssel, `device`, `last_used_at`), siehe [NOTIFICATIONS.md](NOTIFICATIONS.md) |
| `password_reset_tokens` | Passwort zurücksetzen |
| `invitations`, `invitation_role` | Offene Einladungen und ihre Rollen |
| `roles`, `permissions` und Zwischentabellen | `spatie/laravel-permission`; `roles` hat zusätzlich `description` und `is_system` |
| `modules` | Schalter je Modul |
| `settings` | Einstellungen (JSON-Wert) |
| `audits` | Änderungsprotokoll |
| `cache`, `cache_locks`, `jobs`, `failed_jobs` | Laravel-Betrieb |

## Routen

| Bereich | Adressen |
|---|---|
| Einrichtung | `/setup` |
| Anmeldung | `/login`, `/logout`, `/forgot-password`, `/reset-password/{token}`, `/invitation/{token}` |
| Angemeldet | `/dashboard`, `/profile` (mit `PUT /profile/notifications`, `POST`/`DELETE /profile/push`, `POST /profile/notify-test`), `/styleguide` |
| Verwaltung | `/admin/users`, `/admin/roles`, `/admin/modules`, `/admin/settings`, `/admin/mail` (mit `retry`), `/admin/audit-log` |
| Web-App | `/manifest.webmanifest` (startet auf `/`), `/web-app/icon-{size}.png`, `/sw.js` (Service Worker für Push und Installation, auf jeder Seite registriert) |

`php artisan route:list --except-vendor` zeigt alle Routen mit Namen.

## Tests

```bash
php artisan test --compact
```

Die Tests laufen mit SQLite im Speicher (`phpunit.xml.dist`). `tests/TestCase.php` richtet vor jedem Test eine Instanz mit den Startrollen ein und bietet `admin()`, `userWithRoles()`, `userWithPermissions()`, `activateModule()` und `deactivateModule()`. `tests/Feature/SurfacePathsTest.php` prüft, dass Seiten, die auch am Kiosk laufen, keine festen Adressen enthalten. Tests von Modulen liegen in `modules/<Modul>/tests`.
