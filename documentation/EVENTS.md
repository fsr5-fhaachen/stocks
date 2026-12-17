# Veranstaltungen

Das Modul `modules/Events` (Schlüssel `events`, seit 18.12.2026) plant Veranstaltungen: Name, Zeitraum, Ort, verantwortliches Mitglied, Orga-Team und Notiz. Vorher lagen Veranstaltungen im Verleih und waren nur eine Klammer um Buchungen; jetzt sind sie ein eigenes Modul mit eigenem Menübereich „Veranstaltungen“, und andere Module hängen ihre Teile daran (der Verleih seine Buchungen und den Eigenbedarf im Reiter „Material“, später der Schichtplan). Das Modul braucht kein anderes; der Verleih braucht es (`"requires": ["events"]`).

Konzept und Entwurf mit Schichtplan: `ideen/veranstaltungen-schichtplan.md` in den Projektdateien. Stand: Schritt 1 (herauslösen) und Schritt 2 (Schichtplan-Editor). Anmeldung der Helfenden und Einteilen folgen.

## Inhalt

- [Seiten](#seiten)
- [Schichtplan](#schichtplan)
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

- **Anlegen / „Plan einstellen“** (`gear`, `PlanSettingsModal`): Tage als Chips (jeder Kalendertag der Veranstaltung, alle vorausgewählt), Zeitfenster je Tag (Ende bis 06:00 am Folgetag, „Für alle Tage gleich“), Raster 15–120 Minuten oder „Andere“ (5–240, Vielfaches von 5). Beim Anlegen optional **„Wie letztes Mal“** (F13): Schichten eines früheren Plans, erster alter Tag auf den ersten neuen, Uhrzeiten bleiben; was nicht ins Zeitfenster passt, fällt weg und wird gemeldet.
- **Kalender** (`UiTimeGrid`) je Tag (`UiDayTabs`): eine Spalte je Schichtname, Springer fest rechts. Zeitproportional, eine Schicht darf mitten im Raster enden (Rest des Slots schraffiert, z. B. Bierausschank bis 13:30 bei 45 Minuten). Ziehen verschiebt (rastet am Slot, mit Alt 5 Minuten), Ränder ziehen ändert Anfang oder Ende, Ziehen auf einen Tagesreiter verschiebt auf den Tag, Klick oder Ziehen in eine leere Fläche legt an. Jede Änderung wird sofort gespeichert und kann 6 Sekunden lang mit „Rückgängig“ zurückgenommen werden. Tastatur: Pfeile verschieben, Umschalt+Pfeile ändern das Ende, Enter öffnet, Entf löscht. Touch: Wischen scrollt, langes Drücken hebt an, Tippen wählt (Griffe erscheinen), zweites Tippen öffnet. Am Handy eine Liste je Tag, Tippen öffnet.
- **Schicht** (`ShiftModal`): Name (Vorschläge der Spalten), Kurzbeschreibung, Ort (Freitext, nicht die Lagerplätze) oder **Springer** (kein Ort), Tag, Von, Bis (5-Minuten-Schritte, Folgetag), **Personen** und **Verstärkung** (zusätzliche Plätze, kein Mangel, wenn sie leer bleiben). Duplizieren, Löschen mit Rückfrage.
- **„Mehrere anlegen“** (`layer-group`, `ShiftSeriesModal`, `CreateShiftSeries`): gleiche Schichten hintereinander an einem oder mehreren Tagen mit Vorschau; die letzte darf kürzer sein oder wegfallen.
- **Spalten**: Stift im Kopf benennt alle Schichten der Spalte um (gleicher Name legt zusammen), Pfeile ändern die Reihenfolge (`column_order`).
- **Schichtplan (PDF)** (`file-pdf`): je Tag eine Seite A4 quer, Zeilen im Raster, Spalten nebeneinander.
- Die Seite lädt den Plan alle 20 Sekunden neu, nicht während eines Ziehens oder offenen Fensters; bei mehreren Bearbeitern gewinnt die letzte Änderung je Schicht.

**Regeln** (`ShiftTimes`, Aktionen `SaveShiftPlan`, `SaveShift`, `CreateShiftSeries`, `RenameShiftColumn`): Zeiten sind Wanduhrzeiten in Minuten seit Mitternacht des Tags (1560 = 02:00 am Folgetag), in 5-Minuten-Schritten; eine Schicht liegt ganz im Fenster ihres Tags und dauert höchstens 24 Stunden; ein Tag, der nach Mitternacht endet, ragt nicht in das Fenster des nächsten; Uhrzeiten, die es wegen der Zeitumstellung nicht gibt, werden abgelehnt, die Dauer kommt aus den echten Zeitpunkten (`ShiftPlanDay::at()`). Höchstens 300 Schichten und 2000 benötigte Plätze je Plan. Ein Tag mit Schichten wird erst nach Rückfrage abgewählt (Schichten werden gelöscht); ein Zeitfenster, aus dem Schichten fallen würden, lehnt der Server ab und nennt sie. Das Raster ändert keine Schicht. Jede Änderung sperrt die Zeile des Plans (`lockForUpdate`). Zeit-, Tag- oder Ortsänderung zählt `shifts.sequence` hoch (für Kalenderdateien der Helfenden, später).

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
| `shift_plans` | `event_id` (eindeutig), `slot_minutes`, `column_order` (JSON) |
| `shift_plan_days` | `shift_plan_id`, `date` (eindeutig je Plan), `starts_minute`, `ends_minute` (bis 1800) |
| `shifts` | `shift_plan_id`, `shift_plan_day_id`, `name`, `description`, `place`, `starts_minute`, `ends_minute`, `capacity`, `optional_capacity`, `is_floater`, `sequence`, `times_changed_at` |

Die Tabelle `events` bleibt, wo sie ist (Migration des Verleihs vom 12.11.2026); das Modul ergänzt nur Spalten und `event_organizers`. Das Modell heißt `Modules\Events\Models\Event` und kennt keine anderen Module.

## Routen

Alle hinter `auth` und `module:events`; ausgeschaltet antworten sie mit 404.

| Adresse | Recht |
|---|---|
| `GET /events`, `GET /events/{id}/{reiter?}` | `events.view` |
| `POST /events` (als JSON: die Veranstaltung als Auswahl `{value, label}`, Status 201) | `events.create` |
| `PUT`/`DELETE /events/{id}` | Policy |
| `GET /events/{id}/plan/data` (JSON) | `events.view` |
| `PUT`/`DELETE /events/{id}/plan`, `GET …/plan/pdf`, `PUT …/plan/columns`, `POST …/plan/series`, `POST …/plan/shifts`, `PUT`/`DELETE …/plan/shifts/{shift}`, `PATCH …/plan/shifts/{shift}/move`; Antwort ist immer der ganze Plan als JSON | Policy `manageShifts` |
| `/loans/events` und `/loans/events/{id}` | leiten dauerhaft (301) auf `/events…` um, damit alte Links und Lesezeichen gehen |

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
