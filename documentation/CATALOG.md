# Öffentliche Seite

Modul `catalog` (`modules/Catalog`, Phase 6): Startseite für Gäste, öffentlicher Verleih und Verleih für Fachschaftsräte (mit Passwort), Katalog mit freien Zeiten und Anfragen, aus denen Buchungsentwürfe werden. Braucht das Modul Verleih (`requires: ["loans"]`).

## Inhalt

- [Startseite](#startseite)
- [Portale](#portale)
- [Freigabe an Gegenständen](#freigabe-an-gegenständen)
- [Katalog](#katalog)
- [Freie Zeiten](#freie-zeiten)
- [Boxen und Inhalt](#boxen-und-inhalt)
- [Warenkorb](#warenkorb)
- [Anfrage](#anfrage)
- [Anfragen bearbeiten](#anfragen-bearbeiten)
- [Einstellungen](#einstellungen)
- [Rechte](#rechte)
- [Datenbank](#datenbank)
- [Routen](#routen)
- [Sicherheit und Datenschutz](#sicherheit-und-datenschutz)
- [Code](#code)

## Startseite

`/` zeigt Gästen die Startseite des Moduls (Erweiterungspunkt `GuestHome`, siehe [MODULES.md](MODULES.md#erweiterungspunkte)): Name der Organisation, Text aus den Einstellungen, eine Karte je Portal (mit „Zum Verleih“ oder „Gerade nicht erreichbar“), „Anmelden“ und „Zur Webseite“ (Verwaltung › Einstellungen › Allgemein, `organization.website`). Angemeldete kommen auf `/` zum Dashboard. Ist das Modul aus, führt `/` wie vorher zur Anmeldung. Die Startseite bleibt, auch wenn beide Portale aus sind.

## Portale

| Portal | Adresse | Zeigt | Zugang |
|---|---|---|---|
| Öffentlicher Verleih | `/verleih` | Gegenstände mit „Öffentlicher Verleih“ | ohne Anmeldung |
| Verleih für Fachschaftsräte | `/verleih/fsr` | Gegenstände mit „Öffentlicher Verleih“ oder „Verleih für Fachschaftsräte“ | gemeinsames Passwort |

Jedes Portal ist einzeln ein- und ausschaltbar (Einstellungen oder Kachel im Dashboard). Angemeldete Mitglieder brauchen kein Passwort. Ein ausgeschaltetes Portal zeigt auf allen seinen Seiten „gerade nicht erreichbar“ (`Catalog::Closed`). Das Portal für Fachschaftsräte geht nur mit Passwort online.

**Passwort:** gespeichert als Hash (`catalog.councils_password`), nie an eine Seite geschickt. Richtig eingegeben gilt es in dieser Browser-Sitzung bis zu 24 Stunden (`Portals::UNLOCK_HOURS`); ein neues Passwort sperrt alle Browser wieder aus (Kennung des Hashes in der Sitzung). Fünf Versuche je Minute und Adresse, 100 je Stunde insgesamt; das Passwort hat mindestens 8 Zeichen. Die Middleware `catalog.portal:<portal>` (`PortalAccess`) prüft das für jede Route des Portals und leitet zur Passwortseite.

## Freigabe an Gegenständen

Zwei Häkchen am Gegenstand, Fieldset „Im Verleih zeigen“ (Formular und „Erfassen“; auf der Seite des Gegenstands je Portal eine Zeile wie in der Kachel des Dashboards („Öffentlicher Verleih“ / „Verleih für Fachschaftsräte“, Abzeichen „Online“ oder „Offline“, Knopf „Einschalten“ / „Ausschalten“), ein Klick schaltet ein Portal um über `PUT /catalog/release`; ohne `inventory.edit` oder ausgemustert nur Anzeige): `catalog_public`, `catalog_councils` (Spalten im Kern, Migration des Kerns; ohne Modul ignoriert `ItemInput` sie). Mehrere auf einmal: Auswahl in der Gegenstandsliste, „Freigabe setzen“ (`PUT /catalog/release`, Recht `inventory.edit`; jeder Gegenstand einzeln, damit das Protokoll die Änderung zeigt). Filter „Freigabe“ in der Liste (`CatalogReleaseFilter`: öffentlich, für FSR, beide, keine).

Im Katalog steht ein Gegenstand nur, wenn er freigegeben, nicht ausgemustert, nicht defekt und nicht vermisst ist (`CatalogEntries::items()`). Ein freigegebener Gegenstand in einer Box ist ein eigener Eintrag (oder ein Stück seiner Gruppe); die Box wird dabei nirgends genannt. Siehe [Boxen und Inhalt](#boxen-und-inhalt).

## Katalog

**Einträge** (`CatalogEntry`): Einzelstücke mit gleichem Namen (ohne Groß- und Kleinschreibung) und gleicher Kategorie sind ein Eintrag mit Anzahl („15 Stehtische“). Mengenartikel und Boxen sind je ein Eintrag. Foto und Beschreibung kommen vom ersten Stück mit Foto. Die Kennung eines Eintrags ist die des ersten Stücks.

**Seite des Katalogs** (`Catalog::Index`): oben feststehend Suche, Zeitraum (Fenster mit Abholung und Rückgabe) und Kategorien als Chips (Hauptkategorien; die gewählte zeigt ihre Unterkategorien). Raster mit 2 bis 4 Spalten; jede Karte mit Foto, Name, Kategorie, Abzeichen „x von y frei“ (mit Zeitraum) und rundem „+“ (44 Pixel). 24 Einträge je Seite. Rechts der [Warenkorb](#warenkorb) (ab `lg`), am Handy unten eine Leiste „n Positionen gewählt · Warenkorb“, die ihn als Fenster öffnet. Nichts gefunden: Hinweis mit Link zur freien Anfrage.

**Auswahl:** Zeitraum und Positionen (Kennung, Name, Menge, bei Teilen einer Box die Box) liegen im Browser (`sessionStorage`, je Portal und Tab, `selection.ts`), ohne Konto und ohne Cookie. Katalog, Seite eines Eintrags und Anfrage teilen sie über `useCart()` (`cart.ts`).

**Seite eines Eintrags** (`Catalog::Item`): Fotos, Beschreibung, Menge insgesamt und frei im Zeitraum, Inhalt einer Box mit allen Boxen darin und den Bestandteilen je Teil (nur mit „Inhalt öffentlich“ der Box; ohne defekte und vermisste Teile), dort „Ganze Box“ oder „Einzelne Teile“ (Häkchen, bei Mengenartikeln Anzahl), Menge wählen und „In den Warenkorb“, freie Zeiten, rechts der Warenkorb. Ein alter Link mit der Kennung eines anderen Stücks der Gruppe leitet auf die aktuelle um.

Katalog und Eintragsseite: 120 Aufrufe je Minute und Adresse. Gäste sehen nur Name, Kategorie, Beschreibung, Einheit, Anzahl, Fotos und freie Zeiten (`CatalogEntries::fields()`), nie Nummern, Orte, Buchungen oder Namen.

## Freie Zeiten

Wie viel frei ist, rechnet `Availability` des Verleihs (bestätigte und ausgegebene Buchungen belegen, Entwürfe nicht; Puffer aus den Einstellungen). Die Zahlen der Katalogseite sind 60 Sekunden gecacht.

Die Balken der Eintragsseite (`AvailabilityBar`) zeigen eine Woche, je Tag ein Balken von 0 bis 24 Uhr: grün frei, gelb teils belegt, rot belegt, darunter die Zeiten als Text („14:00–18:00: 2 von 5 Stück frei“). Woche vor und zurück. Der Puffer zwischen zwei Buchungen zählt als belegt. Daten von `GET <portal>/frei` (`AvailabilityBars`): nur Zeitspannen mit belegter Menge, höchstens sechs Wochen je Abfrage, 60 Abfragen je Minute. Eine überfällige Buchung belegt bis jetzt plus Puffer.

## Boxen und Inhalt

Eine Box und was in ihr liegt können beide freigegeben sein (Entscheidung von Maurice, 01.12.2026). Regeln, in `Support/SelectionCheck` für Warenkorb, Senden, Ansicht der Mitglieder und Annehmen:

- **Box gebucht:** was in ihr liegt (auch in Boxen darin, auch Stücke von Mengenartikeln) ist in der Zeit belegt (`Availability`).
- **Etwas aus der Box gebucht:** die Box bleibt frei, der Rest kann verliehen werden; Warenkorb und Mitglieder sehen „Teilweise verliehen“ (`Availability::check()['incomplete']`).
- **Box und Teil im selben Warenkorb:** die ganze Box gewinnt. Ein Teil aus ihr steht eingerückt unter der Box mit „Kommt mit der Box mit“. Eine gewählte Box in einer gewählten Box kommt mit und zählt nur einmal.
- **Box und Eintrag im selben Warenkorb:** die Menge der Zeile kommt immer zu dem dazu, was gewählte Boxen und einzeln gewählte Teile von diesem Eintrag mitbringen (Entscheidung von Maurice). Box mit 12 Bechern plus Zeile 5 ergibt 17; die Zeile zeigt „Insgesamt 17: 12 aus „Partybox“, 5 einzeln.“ (ab drei Boxen „16 aus 3 Boxen“). Der Stepper heißt dann „Einzeln dazu“ und geht bis zu den Stücken außerhalb der Boxen; „nur x frei“ vergleicht mit diesen. Liegen alle Stücke in der Box: „Mehr gibt es nicht: alle kommen schon mit der Box mit.“
- **Ganze Box statt Teile:** werden aus einer Box Teile eines Mengenartikels gewählt, liegt in ihr nur dieser Artikel und ist alles Gewünschte (Teile plus Zeile) mindestens so viel wie in der Box, wird die ganze Box gebucht und der Rest aus dem übrigen Bestand (Box mit 300, 6 daraus plus Zeile 300: Box plus 6). Warenkorb: „Die ganze Box „…“ (300) wird genommen, der Rest kommt aus dem Lager.“ Liegt noch etwas anderes in der Box, werden nur die Stücke gebucht.
- **Einzelne Teile einer Box** (nur Boxen mit „Inhalt öffentlich“): Zeile mit der Box (`box` = Kennung der Box), gespeichert als „Name (aus „Box“)“. Bestandteile eines Teils gehen immer komplett mit, sie sind nicht einzeln wählbar. Die eigenen Bestandteile der Box gehen nur mit der ganzen Box.
- **Annehmen** bucht erst die Boxen (äußere vor inneren, ganze Boxen statt Teile mit), dann Teile, dann Einträge: die Menge eines Eintrags kommt zu dem dazu, was Boxen und Teile bringen; bei gleichen Stücken erst freie lose, dann freie aus Boxen, dann belegte, nie ein Stück, das schon als Teil oder in einer Box kommt. Die Seite der Anfrage zeigt die Aufteilung je Position („Insgesamt 17: 12 aus V-0012 Partybox, 5 einzeln.“); nur was sich nicht buchen lässt, steht als Warnung „Nicht übernommen“ über dem Entwurf. Stücke eines Mengenartikels bekommen ihre Stelle für die Ausgabe (`source_key`), wo es darauf ankommt: ein Teil allein seine Box; neben gebuchten Boxen oder Teilen eine Stelle außerhalb der Boxen, die alles hält, zuerst der Eingang (sonst würde die Ausgabe sie womöglich aus der Box nehmen, die ganz mitgeht). Teil und Zeile desselben Artikels werden in der Buchung eine Position mit einer Stelle.

## Warenkorb

Eine Komponente `CatalogCart` an drei Stellen: rechts neben Katalog und Eintragsseite (ab `lg`, klebt beim Scrollen, Liste scrollt in sich), am Handy als Fenster aus der unteren Leiste, im ersten Schritt der Anfrage. Je Zeile Vorschaubild (sonst Symbol), Name, Menge (Stepper bis zur Höchstmenge), Entfernen, bei einer Box mit „Inhalt öffentlich“ ihr Inhalt wie auf ihrer Seite (aufklappbar, offen; `contents` der Antwort) und Hinweise: „Teilweise verliehen“, „In dieser Zeit sind nur x frei“ / „belegt“ (blockiert nicht), „Nicht mehr im Verleih“ (blockiert „Weiter“). Höchstens 50 Zeilen.

Die Zeilen prüft der Server bei jeder Änderung (300 ms entprellt): `GET <portal>/auswahl` (`CatalogController::selection`, `SelectionCheck::check()`, 60 je Minute) mit `items[i][id|quantity|box]`, `from`, `to`. Er liefert die aktuelle Kennung (zwei Zeilen eines Eintrags werden eine), Name, Art, Gesamt, frei, Höchstmenge, ein frisch signiertes Vorschaubild (im Browser wird keins gespeichert, die Links laufen nach 60 Minuten ab), die Box, mit der die Zeile kommt, was gewählte Boxen und Teile vom Eintrag mitbringen (`from_boxes`, je Box Kennung, Name, Menge; `loose` = die Menge der Zeile obendrauf) und Hinweise. Nie Nummern, Orte oder Buchungen.

## Anfrage

**Formular** (`Catalog::Request`) in zwei Schritten wie im Shop (Schrittleiste `UiSteps`, beide auf derselben Seite): erst der **Warenkorb** mit Zeitraum, Positionen und Freitext („Weiter zu deinen Angaben“ erst mit Zeitraum und Position oder Freitext), dann **Deine Angaben** mit einer Übersicht der Anfrage („Warenkorb ändern“) und dem Senden; Fehler am Warenkorb führen zurück zu Schritt 1. Inhalt: Zeitraum, Positionen mit Menge (aus der Auswahl), Freitext, Name, E-Mail, Telefon, Zweck; im öffentlichen Verleih Fachschaft oder „Extern“, im Verleih für Fachschaftsräte der Fachschaftsrat. Häkchen für die Datenschutzerklärung (Pflicht, Link aus Verwaltung › Einstellungen › Rechtliches). Mindestens eine Position oder Freitext. Positionen, die gerade nicht frei sind, blockieren nicht; die Mitglieder sehen es.

**Spamschutz ohne Dritte:** verstecktes Feld `website` (Menschen lassen es leer), Mindestzeit von 3 Sekunden zwischen Laden und Senden (verschlüsselte Zeit im Formular), 20 Versuche je Minute und Adresse, 5 gesendete Anfragen je Stunde und Adresse, 3 je Tag und Postfach (ohne „+…“ und Punkte vor dem @); gezählt wird erst, wenn die Anfrage gespeichert ist. Ein Formular gilt höchstens einen Tag. Bots bekommen dieselbe Antwort wie Menschen, gespeichert wird nichts. Feld und Mindestzeit prüft `App\Support\SpamGuard` (auch für die Anmeldung zu Schichtplänen).

**Bestätigen:** Die Anfrage wird unbestätigt gespeichert, der Gast bekommt eine Mail mit einem Link (`/anfrage/{id}/{token}`, Token 43 Zeichen, gespeichert nur als SHA-256). Danach die Seite „Schau in dein Postfach“ mit „Mail erneut senden“ (nur in diesem Browser, 3 je 10 Minuten). Der erste Aufruf des Links bestätigt die Anfrage: sie ist offen, die Mitglieder mit `catalog.requests` bekommen „Neue Anfrage“ (Push; ohne solche Mitglieder eine Mail an die Kontaktadresse). Derselbe Link zeigt später den Stand, nach Ablehnung mit Begründung, und führt zur Verleihseite, sobald die Buchung bestätigt ist.

**Nummern:** `A-2026-0001` (eigene Folge in `number_sequences`).

## Anfragen bearbeiten

Verleih › Anfragen (Abzeichen mit der Zahl offener). Liste mit Suche, Filter „Stand“, unbestätigte nur mit „Unbestätigte zeigen“. Seite einer Anfrage: Positionen mit „x von y frei“ zum Zeitraum, Freitext, Person, Kontakt, der beim Annehmen genommen wird.

- **Annehmen** (`AcceptRequest`, braucht auch `loans.manage`): Kontakt über die E-Mail finden, sonst anlegen (mit Fachschaft und Fachschaftsrat); Entwurf einer Buchung mit Zeitraum, Zweck und Notiz „Aus Anfrage A-…“ plus Freitext; Positionen: bei gleichen Stücken zuerst freie, was nicht passt, steht als Warnung über dem Entwurf. Danach öffnet sich die Buchung; sie zeigt „Aus Anfrage A-…“ mit Link zur Anfrage (Erweiterungspunkt `LoanOrigins` des Verleihs). Erst mit dem Bestätigen bekommt die Person ihre Verleihseite.
- **Ablehnen** (`DeclineRequest`) mit optionaler Begründung; der Gast bekommt eine Mail ohne Link (der Link aus der ersten Mail zeigt die Begründung).
- **Entwurf storniert:** Wird der Entwurf einer angenommenen Anfrage storniert, bevor er bestätigt ist, wird die Anfrage „abgelehnt“ mit dem Grund der Stornierung, und der Gast bekommt die Mail der Ablehnung (`WithdrawAcceptance`, Listener im `CatalogServiceProvider`). Ist die Buchung schon bestätigt, schickt der Verleih wie immer „Buchung storniert“ über die Verleihseite; die Anfrage bleibt angenommen.

**Löschen:** `catalog:prune` (täglich) löscht unbestätigte Anfragen nach der Löschfrist ab Eingang und abgelehnte ab Entscheidung (Vorgabe 30 Tage). Angenommene bleiben als Nachweis zur Buchung und werden 3 Monate nach ihrem Ende gelöscht (zurück oder storniert; gibt es die Buchung nicht mehr, 3 Monate nach der Entscheidung; `PruneCommand::ACCEPTED_MONTHS`). Die Datenschutzerklärung nennt das (Maurice).

## Einstellungen

Verwaltung › Einstellungen › Öffentliche Seite (`catalog.manage`): Portale an und aus, Passwort setzen oder löschen (löschen schaltet das FSR-Portal aus), Text der Startseite, Löschfrist.

| Schlüssel | Vorgabe |
|---|---|
| `catalog.public_enabled`, `catalog.councils_enabled` | aus |
| `catalog.councils_password` | leer (Hash) |
| `catalog.intro` | leer |
| `catalog.request_retention_days` | 30 |

Dashboard-Kachel „Öffentliche Seite“ für alle: Online/Offline je Portal, der Name eines Portals, das online ist, führt dorthin (Angemeldete brauchen auch im Verleih für Fachschaftsräte kein Passwort), mit `catalog.manage` ein Schalter, mit `catalog.requests` die Zahl offener Anfragen.

## Rechte

| Recht | Erlaubt | Startrollen |
|---|---|---|
| `catalog.manage` | Einstellungen, Portale schalten | Vorstand |
| `catalog.requests` | Anfragen sehen, ablehnen; „Neue Anfrage“ | Vorstand, FSR-Mitglied |

Annehmen braucht zusätzlich `loans.manage`, die Freigabe am Gegenstand `inventory.edit`.

## Datenbank

- `items.catalog_public`, `items.catalog_councils` (Kern)
- `catalog_requests`: Nummer, Portal, Stand (`unconfirmed`, `open`, `accepted`, `declined`), Name, E-Mail, Telefon, Fachschaft, Fachschaftsrat, extern, Zweck, Freitext, Zeitraum, Hash des Tokens, bestätigt, Datenschutz zugestimmt, entschieden (wann, wer), Begründung, Kontakt, Buchung
- `catalog_request_items`: Anfrage, Gegenstand (leer, wenn gelöscht), Menge, Name zum Zeitpunkt der Anfrage

## Routen

Ohne Anmeldung (`routes/public.php`), je Portal unter `/verleih` und `/verleih/fsr`: `/` Katalog, `/g/{item}` Eintrag, `/frei` freie Zeiten (JSON), `/anfrage` Formular; dazu `/verleih/fsr/zugang` (Passwort), `/verleih-fotos/{photo}` (signiert, 60 Minuten), `/anfrage/gesendet`, `/anfrage/{id}/{token}`. Mit Anmeldung (`routes/web.php`) unter `/catalog`: `dashboard`, `requests`, `settings`, `portals`, `release`. Alle öffentlichen Seiten senden `X-Robots-Tag: noindex`.

## Sicherheit und Datenschutz

Gäste bekommen keine Daten von Buchungen, Kontakten oder Orten; Fotos nur freigegebener Gegenstände über signierte, ablaufende Links. Gespeichert wird nur, was die Anfrage braucht; unbestätigte und abgelehnte Anfragen verschwinden nach der Löschfrist. Kein Captcha, keine Dienste Dritter. Text von Gästen steht in Mails mit maskierten Markdown-Zeichen (`MailText`), damit ein Name wie „[Konto sichern](https://…)“ kein Link in einer echten Mail der Organisation wird. Passwörter in den Einstellungen (auch der Hash des FSR-Passworts) stehen im Protokoll nur als „(verborgen)“.

## Code

`modules/Catalog`: `Actions` (Submit, Confirm, Accept, Decline), `Support` (`CatalogEntries`, `CatalogEntry`, `AvailabilityBars`, `Portals`, `RequestsTable`, `RequestNumbers`, `RequestBadge`, `CatalogReleaseFilter`, `CatalogDemo`), `Http` (Controller, Middleware `PortalAccess`), `Notifications`, `Console/PruneCommand`, Seiten in `resources/js/pages`, Bausteine `EntryCard`, `AvailabilityBar`, `BoxContents`, `DashboardTile`. Tests in `modules/Catalog/tests`.
