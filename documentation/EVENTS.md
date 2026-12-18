# Veranstaltungen

Das Modul `modules/Events` (Schlüssel `events`, seit 18.12.2026) plant Veranstaltungen: Name, Zeitraum, Ort, verantwortliches Mitglied, Orga-Team und Notiz. Vorher lagen Veranstaltungen im Verleih und waren nur eine Klammer um Buchungen; jetzt sind sie ein eigenes Modul mit eigenem Menübereich „Veranstaltungen“, und andere Module hängen ihre Teile daran (der Verleih seine Buchungen und den Eigenbedarf im Reiter „Material“, später der Schichtplan). Das Modul braucht kein anderes; der Verleih braucht es (`"requires": ["events"]`).

Konzept und Entwurf mit Schichtplan: `ideen/veranstaltungen-schichtplan.md` in den Projektdateien. Stand: Schritt 1 (herauslösen), Schritt 2 (Schichtplan-Editor) und Schritt 3 (Anmeldung der Helfenden). Einteilen und Veröffentlichen folgen.

## Inhalt

- [Seiten](#seiten)
- [Schichtplan](#schichtplan)
- [Anmeldung](#anmeldung)
- [Helfende](#helfende)
- [Mails](#mails)
- [Schutz](#schutz)
- [Datenschutz](#datenschutz)
- [Einstellungen](#einstellungen)
- [Rechte](#rechte)
- [Datenbank](#datenbank)
- [Routen](#routen)
- [Erweiterungspunkt für andere Module](#erweiterungspunkt-für-andere-module)
- [Verleih an der Veranstaltung](#verleih-an-der-veranstaltung)
- [Übernahme bestehender Instanzen](#übernahme-bestehender-instanzen)

## Seiten

- **Liste** `/events`: kommende Veranstaltungen, Schalter „Vergangene“. Je Zeile Zeitraum, Ort, Verantwortlich und die Abzeichen der Module (z. B. „3 Buchungen“). „Veranstaltung anlegen“ mit `events.create`.
- **Veranstaltung** `/events/{id}`: Reiter als Links (`UiTabs`, jeder Reiter hat eine eigene Adresse `/events/{id}/{reiter}`). Reiter „Übersicht“ mit den Daten, dem Orga-Team, „Angelegt von“ und den Angaben der Module (z. B. „Material: 2 Buchungen, davon 1 Eigenbedarf“, mit Link zum Reiter). Weitere Reiter kommen von Modulen und laden ihre Daten selbst. Ein unbekannter Reiter antwortet mit 404.
- **Anlegen und Bearbeiten** im Fenster (`EventForm`): Name, Beginn, Ende, Ort, Verantwortlich (Mitglied, Vorgabe: wer anlegt), Orga-Team (mehrere Mitglieder, höchstens 30), Notiz. Gesperrte Konten stehen nicht zur Wahl.
- **Löschen** geht nur, solange kein Modul etwas daran hängt; sonst ist der Knopf aus und nennt den Grund („Die Veranstaltung hat Buchungen und bleibt gespeichert.“).

## Schichtplan

Reiter **„Schichtplan“** (`/events/{id}/schichtplan`, Komponente `Events::ShiftsTab`, vom Modul selbst über `EventExtensions` angehängt). Ein Plan je Veranstaltung (F5).

- **Anlegen / „Plan einstellen“** (`gear`, `PlanSettingsModal`): Tage als Chips (jeder Kalendertag der Veranstaltung, alle vorausgewählt), Zeitfenster je Tag (Ende bis 06:00 am Folgetag, „Für alle Tage gleich“), Raster 15–120 Minuten oder „Andere“ (5–240, Vielfaches von 5). Beim Anlegen optional **„Wie letztes Mal“** (F13, Suchfeld `UiSearchSelect`: ohne Eingabe gleichnamige Veranstaltungen zuerst, dann die neuesten, höchstens 8; Tippen sucht über `GET /events/{id}/plan/earlier?q=` in allen Plänen mit Schichten): Schichten eines früheren Plans, erster alter Tag auf den ersten neuen, Uhrzeiten bleiben; was nicht ins Zeitfenster passt, fällt weg und wird gemeldet.
- **Kalender** (`UiTimeGrid`) je Tag (`UiDayTabs`): eine Spalte je Schichtname, Springer fest rechts. Zeitproportional, eine Schicht darf mitten im Raster enden (Rest des Slots schraffiert, z. B. Bierausschank bis 13:30 bei 45 Minuten). Ziehen verschiebt (rastet am Slot, mit Alt 5 Minuten), Ränder ziehen ändert Anfang oder Ende, Ziehen auf einen Tagesreiter verschiebt auf den Tag, Klick oder Ziehen in eine leere Fläche legt an. Jede Änderung wird sofort gespeichert und kann 6 Sekunden lang mit „Rückgängig“ zurückgenommen werden. Tastatur: Pfeile verschieben, Umschalt+Pfeile ändern das Ende, Enter öffnet, Entf löscht. Touch: Wischen scrollt, langes Drücken hebt an, Tippen wählt (Griffe erscheinen), zweites Tippen öffnet. Am Handy eine Liste je Tag, Tippen öffnet.
- **Schicht** (`ShiftModal`): Name (Vorschläge der Spalten), Kurzbeschreibung, Ort (Freitext, nicht die Lagerplätze) oder **Springer** (kein Ort), Tag, Von, Bis (5-Minuten-Schritte, Folgetag), **Personen** und **Verstärkung** (zusätzliche Plätze, kein Mangel, wenn sie leer bleiben). Duplizieren, Löschen mit Rückfrage.
- **„Mehrere anlegen“** (`layer-group`, `ShiftSeriesModal`, `CreateShiftSeries`): gleiche Schichten hintereinander an einem oder mehreren Tagen mit Vorschau; die letzte darf kürzer sein oder wegfallen.
- **Spalten**: Stift im Kopf benennt alle Schichten der Spalte um (gleicher Name legt zusammen), Pfeile ändern die Reihenfolge (`column_order`).
- **Schichtplan (PDF)** (`file-pdf`, Aufbau in `Support\ShiftPlanPrint`): wie der Kalender, je Tag eine Seite A4 quer; das Zeitfenster füllt die Höhe einer Seite (Blöcke nach Zeit, überlappende teilen sich die Spalte). Passen nicht alle Spalten nebeneinander (Mindestbreite 40 mm, also höchstens 6), geht der Tag auf weitere Seiten in die Breite, gleichmäßig verteilt (7 Spalten = 4 + 3) und mit „Teil 1 von 2“ und der Zeitspalte auf jeder Seite. Kurze Blöcke zeigen nur, was hineinpasst.
- Die Seite lädt den Plan alle 20 Sekunden neu, nicht während eines Ziehens oder offenen Fensters; bei mehreren Bearbeitern gewinnt die letzte Änderung je Schicht.

**Regeln** (`ShiftTimes`, Aktionen `SaveShiftPlan`, `SaveShift`, `CreateShiftSeries`, `RenameShiftColumn`): Zeiten sind Wanduhrzeiten in Minuten seit Mitternacht des Tags (1560 = 02:00 am Folgetag), in 5-Minuten-Schritten; eine Schicht liegt ganz im Fenster ihres Tags und dauert höchstens 24 Stunden; ein Tag, der nach Mitternacht endet, ragt nicht in das Fenster des nächsten; Uhrzeiten, die es wegen der Zeitumstellung nicht gibt, werden abgelehnt, die Dauer kommt aus den echten Zeitpunkten (`ShiftPlanDay::at()`). Höchstens 300 Schichten und 2000 benötigte Plätze je Plan. Ein Tag mit Schichten wird erst nach Rückfrage abgewählt (Schichten werden gelöscht); ein Zeitfenster, aus dem Schichten fallen würden, lehnt der Server ab und nennt sie. Das Raster ändert keine Schicht. Jede Änderung sperrt die Zeile des Plans (`lockForUpdate`). Zeit-, Tag- oder Ortsänderung zählt `shifts.sequence` hoch; die Kalenderdatei der Helfenden trägt sie als `SEQUENCE`, damit ein Kalender die Einträge beim erneuten Laden ersetzt (stabile `UID` je Schicht und Person, Zeiten in UTC, keine Mail-Adresse darin).

## Einteilen

Umschalter **„Schichten“ / „Einteilen“** über dem Kalender (nur mit `manageShifts`, sobald es Schichten gibt). Im Modus „Einteilen“ (`GET …/plan/assignments`, `Support\AssignmentData`):

- Zeile darüber: „x von y Plätzen besetzt · n Helfende, m fertig · Losnummer“, nach dem Veröffentlichen ein grünes Abzeichen mit Zeitpunkt.
- **Kalender** ohne Ziehen: jeder Block zeigt „besetzt/benötigt“ (Verstärkung als „+1“) und die Namen, so viele hineinpassen, mit Zeichen für Wunsch (`thumbs-up`), „Will nicht“ (`thumbs-down`) und fehlende oder teilweise Zeit (`clock`). Farbe: gelb fehlt jemand, grün voll, rot überbesetzt. Am Handy die Liste mit Namen.
- **Klick auf eine Schicht** (`AssignShiftModal`): Eingeteilte mit „Verstärkung“ und „von Hand“, Austragen (`xmark`); darunter „Person einteilen“ als Auswahlliste mit Gruppen (`UiSelect` kann jetzt `groups`): „Will ich haben“, „Normal“, „Will gar nicht“, „Teilweise Zeit“, „Ohne passende Zeit“, „Schon eingeteilt“ (zur selben Zeit, nicht wählbar). Jede Person mit ihren bisherigen Schichten und Stunden. Passt es nicht ganz (will nicht, keine oder teilweise Zeit, eigene Höchstzahl oder Höchstzahl je Tag erreicht, Schicht voll), fragt das Fenster einmal nach („Trotzdem einteilen“, F9). Überschneidungen lehnt der Server immer ab.
- Karten darunter: **„Offene Plätze“** nach Tag und Uhrzeit mit dem Grund („2 mit Zeit wollen nicht · 1 hat nur teilweise Zeit“, Konzept 8.4), Klick öffnet die Schicht; **„Zu prüfen“** (überbesetzt, zwei Schichten zur selben Zeit, nach der Auslosung geänderte Angaben, nach dem Veröffentlichen noch ohne Schicht); **„Verstärkung frei“** zugeklappt (kein Mangel).

**„Auslosen“** (`dice`, `DrawModal`, `AssignShifts` mit `Support\ShiftAssigner`): knappste Schicht zuerst, dann gleich viele Schichten für alle („fairer Anteil vor Wunsch“), Wunsch vor „normal“, Zufall bei Gleichstand. „Will gar nicht“, fehlende Zeit, Überschneidungen, die eigene Höchstzahl und **höchstens N Schichten je Person und Tag** (F17, Vorgabe 3, `shift_plans.max_shifts_per_day`) gelost nie. Danach bis zu drei Runden, die eine gezogene Person umsetzen, wenn dadurch ein Platz mehr besetzt wird. **Verstärkung** kommt als letzte Runde (F20). Optionen: „Nur wer fertig ist“ (Vorgabe an), „Bisherige Auslosung ersetzen“ (von Hand Eingeteilte bleiben immer), Losnummer (gleiche Nummer und gleiche Angaben = gleiches Ergebnis; leer = neu). Nicht, solange der Plan veröffentlicht ist. Wer danach Zeiten oder Wünsche ändert, steht unter „Zu prüfen“ (`changed_after_assignment`).

**„Veröffentlichen“** (`globe`, `PublishPlan`): braucht mindestens eine Einteilung, fragt nach („n Eingeteilte bekommen eine Mail …“, ohne Mailserver steht dort, dass keine rausgeht). Jede eingeteilte Person mit Adresse bekommt **Mail 2** einmal (`published_mail_at`), auch wer später dazukommt. Der Anmeldelink bleibt offen (F19). **„Zurückziehen“** (`rotate-left`): die Helfenden sehen ihre Schichten nicht mehr, Auslosen geht wieder; verschickte Mails bleiben verschickt.

**Nachzügler** (F19, `AssignLateHelper`): Wer nach dem Veröffentlichen seine Wünsche speichert, wird mit den Regeln der Auslosung in offene benötigte Plätze, dann in Verstärkung eingeteilt und bekommt Mail 2. Passt nichts, steht die Person unter „Zu prüfen“. Wer von Hand eingeteilt wird, während der Plan veröffentlicht ist, bekommt Mail 2 ebenso (einmal).

## Anmeldung

Helfende brauchen kein Konto. Es gibt zwei Arten von Links:

- **Anmeldelink** `/schichten/{plan}/{token}` (`SignupLink`): einer für alle, Schlüssel = HMAC aus `APP_KEY`, Plan und `link_version` (nicht gespeichert, wie die Verleihseite). Er ist zu, bis die Orga ihn im Reiter „Helfende“ entsperrt. Offen, solange er entsperrt ist, der Anmeldeschluss (optional) nicht vorbei ist und der letzte Tag des Plans nicht zu Ende ist. Ein falscher Schlüssel antwortet 404; der richtige Schlüssel eines geschlossenen Links zeigt „Die Anmeldung ist gerade nicht offen“ mit dem Grund. „Neu ausstellen“ macht alte Links und gedruckte Codes ungültig.
- **Persönlicher Link** `/schichten/ich/{helper}/{key}` (`HelperLink`, Schlüssel aus Helfer und `access_version`): gilt unabhängig vom Anmeldelink, auch nach „Neu ausstellen“ und nach dem Anmeldeschluss. „Neuer Link“ der Orga macht den alten ungültig.

Ablauf (öffentlich, `PublicLayout`, Handy zuerst, Schrittleiste `UiSteps` Name → Zeiten → Wünsche → Fertig):

1. **Name** (`Events::Public/Signup`): vollständiger Name (mindestens zwei Wörter, keine Steuerzeichen, NFC), **E-Mail-Adresse** (Pflicht, F22), **Fachbereich** (Pflicht, Liste aus den Einstellungen, F16), Einwilligung (nicht vorausgewählt; nennt die Löschfrist), Spamschutz wie die Anfrage des Katalogs (`App\Support\SpamGuard`: verstecktes Feld, mindestens 3 Sekunden). Gleiche Namen (Groß-/Kleinschreibung und Leerzeichen egal) gibt es je Plan nur einmal (F18, eindeutiger Index auf `name_key`); die Meldung sagt „Bist du das? Frag die Orga nach deinem Link.“ Danach merkt sich der Browser die Person (verschlüsseltes Cookie `shift_helper_{plan}`, Pfad `/schichten`, 180 Tage); ruft er den Anmeldelink wieder auf, fragt die Seite „Weiter als Lea?“ oder „Jemand anderes eintragen“ (löscht nur das Cookie).
2. **Zeiten** (`Events::Public/Helper`, Schritt `times`): neuer Kern-Baustein `UiSlotPicker`: je Tag eine Spalte Slots im Raster des Plans (letzter Slot am Fensterende abgeschnitten). Tippen, Klick, Enter oder Leertaste schaltet, mit der Maus ziehen malt, Pfeile bewegen, Umschalt+Pfeil malt; je Tag „Ganzer Tag“ und „Leeren“; am Handy ein Tag zur Zeit. Zeiten, die nicht ins Raster passen, bleiben erhalten und heißen „teilweise“. Dazu „Höchstens so viele Schichten“ und „Hinweis an die Orga“. Der Server fasst Zeiten je Tag zusammen und nimmt nur Zeiten im Fenster des Tags (`SaveAvailability`); wird ein Fenster kleiner, schneidet er die Zeiten ab.
3. **Wünsche** (Schritt `wishes`): Karte je Schicht nach Tag und Uhrzeit, Auswahl `UiSegmented` „Will gar nicht“ (`thumbs-down`, rot) · „Normal“ · „Will ich haben“ (`thumbs-up`, Akzent). Schichten außerhalb der eigenen Zeiten sind ausgegraut („Außerhalb deiner Zeit“, Link „Zeiten ändern“); Filter „Nur passende“. „Normal“ wird nicht gespeichert (`SavePreferences`).
4. **Fertig**: Zusammenfassung, „Zeiten ändern“, „Wünsche ändern“. Ist der Plan veröffentlicht, steht darüber **„Deine Schichten“**: Tag, Uhrzeit, Name, Ort oder „Springer“, Kurzbeschreibung, Abzeichen „Verstärkung“, „Uhrzeit geändert am …“ (wenn die Schicht nach dem Einteilen verschoben wurde) und die Mitschichtler als „Lea S.“, wenn der Plan sie zeigt (F8). „In meinen Kalender“ (`calendar-plus`) lädt `…/kalender.ics` (`ShiftCalendar`).
5. **Abmelden und meine Daten löschen** auf jeder persönlichen Seite: löscht die Person mit Zeiten und Wünschen sofort.

Nach dem Anmeldeschluss oder dem Ende der Veranstaltung sind Zeiten und Wünsche nur zu lesen. Wer den Schichtplan bearbeiten darf und angemeldet ist, kann sie über den persönlichen Link trotzdem ändern („Angaben öffnen“ im Reiter „Helfende“).

## Helfende

Reiter **„Helfende“** (`/events/{id}/helfende`, `Events::HelpersTab`). Namen und Adressen sieht nur, wer den Schichtplan bearbeiten darf (`manageShifts`); mit `events.view` allein steht nur die Zahl da.

- Karte **„Anmeldelink“** (neuer Kern-Baustein `UiShareLinkCard`, auch für die Verleihseite): Status („Offen“, „Gesperrt“, „Geschlossen“), „Link kopieren“, „QR-Code“ (Fenster mit „Herunterladen (SVG)“ und „Aushang (PDF)“), „Öffnen“, „Sperren“/„Entsperren“, „Neu ausstellen“ (Rückfrage). Darunter Anmeldeschluss, Begrüßung und „Mitschichtler zeigen“ (F8, Vorgabe an).
- Liste mit **Suche** (Name, E-Mail, Fachbereich, F16), Stand („Fertig“, „Zeiten fehlen“, „Wünsche fehlen“), Fachbereich, Zeiten in Kurzform, Zahl der Wünsche, Höchstzahl, Hinweis. Je Person: „Link kopieren“, „Link per Mail schicken“ (`envelope`, Rückfrage mit Adresse), „Angaben öffnen“, „Bearbeiten“ (Name, E-Mail, Fachbereich, Hinweis), „Neuer Link“ (`rotate`), „Löschen“. Mehrfachauswahl mit „Ausgewählte löschen“ (z. B. nach einer Spam-Flut).
- **„Person nachtragen“** (`plus`): Name Pflicht, E-Mail und Fachbereich optional; `added_by` steht dann an der Person. Zeiten und Wünsche über „Angaben öffnen“ oder die Person selbst.
- Die Liste lädt alle 20 Sekunden neu.

## Mails

Genau zwei automatische Mails an Helfende (F22): der persönliche Link nach der Anmeldung (`HelperLinkNotification`, Ereignis `events.helper_link`) und die Schichten beim Veröffentlichen (`HelperShiftsNotification`, Ereignis `events.helper_shifts`, „Deine Schichten für …“, mit dem persönlichen Link und der Kalenderdatei `schichten.ics` im Anhang; eine Mail je Person, Änderungen danach schicken keine Mail). Den Link schickt sonst nur die Orga je Person („Link per Mail schicken“, höchstens 5 je Stunde und Person); eine öffentliche Seite zum Nachschicken gibt es nicht. Die Mail nennt den eingegebenen Namen nicht (jemand könnte eine fremde Adresse eintragen) und sagt, dass man sie sonst ignorieren kann. Ohne Mailserver oder in den Demo-Daten geht nichts raus; die Seite nach der Anmeldung zeigt den Link trotzdem, der Reiter warnt. Gast-Mails stehen nicht in den Benachrichtigungs-Einstellungen der Mitglieder.

## Schutz

- Alle öffentlichen Seiten senden `X-Robots-Tag: noindex, nofollow` und `Referrer-Policy: no-referrer` (Schlüssel in der Adresse).
- Grenzen: Seiten 120 je Minute und Adresse; Anmelden 30 je Minute und Adresse und 200 je Stunde und Plan (gezählt erst nach bestandenen Prüfungen); Speichern von Zeiten und Wünschen 30 je Minute und Person; höchstens 3 Personen je Postfach und Plan („+tag“ und Punkte zählen nicht); Mail nach der Anmeldung höchstens 50 je Stunde und Plan (darüber wird gespeichert, nicht gemailt); höchstens `events.max_helpers_per_plan` Personen je Plan.
- Jede Anmeldung und jedes Speichern sperrt die Zeile des Plans (`lockForUpdate`).

## Datenschutz

Gespeichert werden nur Name, E-Mail-Adresse, Fachbereich, Zeiten, Wünsche, Höchstzahl und Hinweis; keine Adresse des Geräts. Helfende stehen nicht im Protokoll (owen-it speichert IP und Browser). `events:prune` läuft täglich, auch bei ausgeschaltetem Modul, und löscht alle Helfenden von Plänen, deren Veranstaltung länger als `events.helper_retention_days` (Vorgabe 90, F11) vorbei ist; Schichten und Plan bleiben. Die Datenschutzerklärung der Instanz muss die Anmeldung zu Schichtplänen nennen.

## Einstellungen

Verwaltung › Einstellungen › **Veranstaltungen** (`/events/settings`, `events.manage`): Begrüßung neuer Pläne (`events.default_intro`), Fachbereiche (`events.departments`, eine Zeile je Eintrag; Vorgabe die zehn Fachbereiche der FH Aachen und „Anderer / extern“), höchstens Helfende je Plan (`events.max_helpers_per_plan`, 500), Löschfrist (`events.helper_retention_days`, 90).

## Rechte

| Recht | Erlaubt | Freies Mitglied | FSR-Mitglied | Vorstand | Admin |
|---|---|---|---|---|---|
| `events.view` | Veranstaltungen ansehen | ja | ja | ja | ja |
| `events.create` | Veranstaltungen anlegen; eigene ändern und löschen (angelegt, verantwortlich oder im Orga-Team) | – | ja | ja | ja |
| `events.manage` | alle Veranstaltungen ändern und löschen | – | ja | ja | ja |
| `events.shifts.manage` | Schichtpläne aller Veranstaltungen bearbeiten (F4); das Orga-Team darf den Plan der eigenen Veranstaltung auch ohne | – | ja | ja | ja |

Die Regeln stehen in `EventPolicy` (`view`, `update`, `delete`, `manageShifts`). Den Schichtplan sehen alle mit `events.view`. Beim Update bekommt jede Rolle mit `events.manage` auch `events.shifts.manage` (Migration `add_shift_permission`).

## Datenbank

| Tabelle | Wichtige Spalten |
|---|---|
| `events` | `name`, `starts_at`, `ends_at`, `place`, `notes`, `responsible_user_id` (Mitglied, `nullOnDelete`), `created_by`; dazu die Spalten des Verleihs `responsible_contact_id` und `responsible_name` (siehe unten) |
| `event_organizers` | `event_id`, `user_id` (eindeutig), Zeitstempel |
| `shift_plans` | `event_id` (eindeutig), `slot_minutes`, `column_order` (JSON), `intro`, `link_enabled`, `link_version`, `signup_closes_at`, `show_names`, `first_opened_at`, `max_shifts_per_day` (3), `assignment_seed`, `assignment_options` (JSON), `assigned_at`, `published_at`, `published_by` |
| `shift_plan_days` | `shift_plan_id`, `date` (eindeutig je Plan), `starts_minute`, `ends_minute` (bis 1800) |
| `shifts` | `shift_plan_id`, `shift_plan_day_id`, `name`, `description`, `place`, `starts_minute`, `ends_minute`, `capacity`, `optional_capacity`, `is_floater`, `sequence`, `times_changed_at` |
| `shift_helpers` | `shift_plan_id`, `name`, `name_key` (eindeutig je Plan), `email`, `department`, `max_shifts`, `note`, `access_version`, `privacy_accepted_at`, `availability_saved_at`, `preferences_saved_at`, `added_by`, `published_mail_at`, `changed_after_assignment` |
| `shift_assignments` | `shift_id`, `shift_helper_id` (eindeutig zusammen), `source` (`auto`/`manual`), `assigned_by`; die ersten `capacity` je Schicht (nach `id`) sind die benötigten Plätze, weitere Verstärkung |
| `shift_availabilities` | `shift_helper_id`, `shift_plan_day_id`, `starts_minute`, `ends_minute` (zusammengefasst, ohne Überlappung) |
| `shift_preferences` | `shift_helper_id`, `shift_id` (eindeutig), `level` (−1 „Will gar nicht“, 1 „Will ich haben“) |

Die Tabelle `events` bleibt, wo sie ist (Migration des Verleihs vom 12.11.2026); das Modul ergänzt nur Spalten und `event_organizers`. Das Modell heißt `Modules\Events\Models\Event` und kennt keine anderen Module.

## Routen

Alle hinter `auth` und `module:events`; ausgeschaltet antworten sie mit 404.

| Adresse | Recht |
|---|---|
| `GET /events`, `GET /events/{id}/{reiter?}` | `events.view` |
| `POST /events` (als JSON: die Veranstaltung als Auswahl `{value, label}`, Status 201) | `events.create` |
| `PUT`/`DELETE /events/{id}` | Policy |
| `GET /events/{id}/plan/data` (JSON) | `events.view` |
| `PUT`/`DELETE /events/{id}/plan`, `GET …/plan/pdf`, `PUT …/plan/columns`, `POST …/plan/series`, `POST …/plan/shifts`, `PUT`/`DELETE …/plan/shifts/{shift}`, `PATCH …/plan/shifts/{shift}/move`; Antwort ist immer der ganze Plan als JSON; `GET …/plan/earlier?q=` frühere Pläne für „Wie letztes Mal“ | Policy `manageShifts` |
| `GET …/plan/assignments`, `POST …/plan/draw`, `GET …/plan/shifts/{shift}/candidates`, `POST …/plan/shifts/{shift}/assignments` (`helper_id`, `confirm`), `DELETE …/plan/assignments/{assignment}`, `PUT`/`DELETE …/plan/publish`; Antwort ist immer der ganze Stand der Einteilung als JSON (`AssignmentController`) | Policy `manageShifts` |
| `GET /events/{id}/helpers/data` (JSON; Namen nur mit `manageShifts`) | `events.view` |
| `PUT …/helpers/link`, `POST …/helpers/link/reissue`, `GET …/helpers/link/qr.svg`, `GET …/helpers/link/aushang.pdf`, `POST`/`DELETE …/helpers` (nachtragen, mehrere löschen), `PUT`/`DELETE …/helpers/{helper}`, `POST …/helpers/{helper}/reissue`, `POST …/helpers/{helper}/send-link` | Policy `manageShifts` |
| `GET`/`PUT /events/settings` | `events.manage` |
| `/loans/events` und `/loans/events/{id}` | leiten dauerhaft (301) auf `/events…` um, damit alte Links und Lesezeichen gehen |

Ohne Anmeldung (nur `module:events`, `routes/public.php`): `GET`/`POST /schichten/{plan}/{token}`, `POST …/anderer`, `GET /schichten/ich/{helper}/{key}` und `…/zeiten`, `…/wuensche`, `PUT …/zeiten`, `PUT …/wuensche`, `GET …/kalender.ics` (nur veröffentlicht), `DELETE /schichten/ich/{helper}/{key}`, `GET /schichten/abgemeldet`.

## Erweiterungspunkt für andere Module

`Modules\Events\Support\EventExtensions` (Singleton), im Provider eines Moduls in `boot()` zu füllen. Wie `ItemExtensions` im Kern sind Anbieter Klassennamen und werden je Aufruf aufgelöst (nichts bleibt zwischen Anfragen hängen, Octane).

- `addTab(key, title, component, icon, permission, module, order)`: Reiter unter `/events/{id}/{key}`; die Komponente `"<Modul>::<Name>"` aus `resources/js/components` des Moduls bekommt die Eigenschaft `event` und lädt ihre Daten selbst.
- `addInfo(Klasse, module)`: `EventInfoProvider` mit `badges()` (Abzeichen je Veranstaltung in der Liste) und `facts()` (Angaben in der Übersicht).
- `addUsage(Klasse, module)`: `EventUsageProvider::blocksDeletion()` nennt den Grund, warum die Veranstaltung nicht gelöscht werden darf. Auch ausgeschaltete Module werden gefragt, ihre Daten sind ja noch da.

Reiter und Angaben ausgeschalteter Module fehlen.

## Verleih an der Veranstaltung

Der Verleih (`LoansServiceProvider::registerEventParts()`) hängt an jede Veranstaltung:

- die Beziehungen `loans` (nach Abholung sortiert) und `borrowerSuggestion` (Kontakt `responsible_contact_id`) über `Event::resolveRelationUsing()`;
- den Reiter **„Material“** (`Loans::EventTab`, Recht `loans.view`): Buchungen der Veranstaltung, „Buchung dazu“, die gemeinsame Materialliste (stornierte Buchungen ohne Material) und die **ausleihende Person als Vorschlag** für neue Buchungen. Mit `loans.manage` wählt man sie im Kontaktfeld aus, sie wird sofort gespeichert (`PUT /loans/events/{id}/borrower`); ohne sieht man nur den Namen. Daten: `GET /loans/events/{id}/material` (JSON);
- Abzeichen „n Buchungen“ und die Angabe „Material“ (`LoanEvents`), stornierte Buchungen zählen nicht mit;
- die Löschsperre, solange Buchungen daran hängen (auch stornierte).

„Buchung dazu“ (`/loans/create?event={id}`) übernimmt Zeitraum, die vorgeschlagene ausleihende Person und das verantwortliche Mitglied der Veranstaltung als verantwortliches Mitglied für Eigenbedarf (Antwort F3). Eigenbedarf ohne Veranstaltung bleibt erlaubt (Antwort F2).

Wird der Kontakt gelöscht, bleibt sein Name in `responsible_name` und der Reiter zeigt ihn ohne Link (`DeleteContact`).

## Übernahme bestehender Instanzen

Die Migration `2026_12_18_000001_take_over_events` (`EventTakeover`) läuft einmal beim Update:

- Ist der Verleih an, wird das Modul Veranstaltungen eingeschaltet (der Verleih braucht es jetzt).
- Rollen behalten, was sie konnten: `loans.view` bekommt `events.view`, `loans.manage` bekommt `events.create` und `events.manage`.
- Einträge im Änderungsprotokoll wechseln von `Modules\Loans\Models\Event` auf `Modules\Events\Models\Event` (es gibt keine Morph-Map); `down()` dreht das zurück.
- Bestehende Veranstaltungen haben noch kein verantwortliches Mitglied; ihr bisheriger verantwortlicher Kontakt bleibt als vorgeschlagene ausleihende Person im Reiter „Material“.

`stocks:install` und der Einrichtungsassistent schalten mit einem Modul alle Module ein, die es braucht, auch über mehrere Stufen (Öffentliche Seite → Verleih → Veranstaltungen).
