# Veranstaltungen

Das Modul `modules/Events` (Schlüssel `events`, seit 18.12.2026) plant Veranstaltungen: Name, Zeitraum, Ort, verantwortliches Mitglied, Orga-Team und Notiz. Vorher lagen Veranstaltungen im Verleih und waren nur eine Klammer um Buchungen; jetzt sind sie ein eigenes Modul mit eigenem Menübereich „Veranstaltungen“, und andere Module hängen ihre Teile daran (der Verleih seine Buchungen und den Eigenbedarf im Reiter „Material“, später der Schichtplan). Das Modul braucht kein anderes; der Verleih braucht es (`"requires": ["events"]`).

Konzept und Entwurf mit Schichtplan: `ideen/veranstaltungen-schichtplan.md` in den Projektdateien. Dieser Stand ist Schritt 1 (herauslösen), der Schichtplan folgt.

## Inhalt

- [Seiten](#seiten)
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

## Rechte

| Recht | Erlaubt | Freies Mitglied | FSR-Mitglied | Vorstand | Admin |
|---|---|---|---|---|---|
| `events.view` | Veranstaltungen ansehen | ja | ja | ja | ja |
| `events.create` | Veranstaltungen anlegen; eigene ändern und löschen (angelegt, verantwortlich oder im Orga-Team) | – | ja | ja | ja |
| `events.manage` | alle Veranstaltungen ändern und löschen | – | ja | ja | ja |

Die Regeln stehen in `EventPolicy` (`view`, `update`, `delete`). Der Schichtplan bekommt ein eigenes Recht (Antwort F4), sobald er gebaut ist.

## Datenbank

| Tabelle | Wichtige Spalten |
|---|---|
| `events` | `name`, `starts_at`, `ends_at`, `place`, `notes`, `responsible_user_id` (Mitglied, `nullOnDelete`), `created_by`; dazu die Spalten des Verleihs `responsible_contact_id` und `responsible_name` (siehe unten) |
| `event_organizers` | `event_id`, `user_id` (eindeutig), Zeitstempel |

Die Tabelle `events` bleibt, wo sie ist (Migration des Verleihs vom 12.11.2026); das Modul ergänzt nur Spalten und `event_organizers`. Das Modell heißt `Modules\Events\Models\Event` und kennt keine anderen Module.

## Routen

Alle hinter `auth` und `module:events`; ausgeschaltet antworten sie mit 404.

| Adresse | Recht |
|---|---|
| `GET /events`, `GET /events/{id}/{reiter?}` | `events.view` |
| `POST /events` (als JSON: die Veranstaltung als Auswahl `{value, label}`, Status 201) | `events.create` |
| `PUT`/`DELETE /events/{id}` | Policy |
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
