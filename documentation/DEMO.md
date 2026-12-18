# Demo-Daten und Testetiketten

Die Demo-Daten werden nicht von Hand geschrieben, sondern erzeugt: Ein Generator kombiniert kurze Listen von Bausteinen (Gerätearten, Hersteller, Räume, Vor- und Nachnamen, Anlässe) nach Regeln. Kein einzelner Gegenstand steht ausgeschrieben im Code. Dazu gehört ein A4-Blatt mit 24 Testetiketten, mit dem sich alle Abläufe mit Kamera oder Handscanner durchspielen lassen, ohne erst Etiketten zu drucken.

## Inhalt

- [Aufruf](#aufruf)
- [Konten](#konten)
- [Was erzeugt wird](#was-erzeugt-wird)
- [Fester Startwert](#fester-startwert)
- [Testetiketten-Blatt](#testetiketten-blatt)
- [Neue Daten in einer Phase](#neue-daten-in-einer-phase)
- [Code](#code)

## Aufruf

```bash
php artisan migrate:fresh --seed      # leert die Datenbank und erzeugt die Demo-Daten
php artisan stocks:demo               # dasselbe; --seed=… für einen anderen Startwert
php artisan stocks:demo-sheet         # schreibt documentation/demo/testetiketten.pdf neu
```

`stocks:demo` löscht alle Daten. In einer Produktivinstanz (`APP_ENV=production`) verweigert der Befehl ohne `--force`. Zeiten der Buchungen sind relativ zu heute; es gibt also immer etwas, das heute abgeholt wird, und etwas Überfälliges.

Telescope zeichnet bei `stocks:demo`, `stocks:demo-sheet` und `db:seed` nichts auf (`ignore_commands` in `config/telescope.php`): Der Generator macht zehntausende Abfragen, deren Aufzeichnung den Speicher füllte (128 MB, PHP unter Windows) und den Lauf mit „Allowed memory size exhausted“ abbrach.

## Konten

Alle mit Passwort „correct horse battery“ und Kiosk-PIN 482915.

| Konto | Rolle |
|---|---|
| `admin@example.com` | Admin |
| `demo1@example.com` | Vorstand |
| `demo2@example.com` | FSR-Mitglied (auch verantwortlich für Eigenbedarf) |
| `demo3@example.com` | Freies Mitglied |

Alle Module außer dem Beispielmodul sind eingeschaltet.

## Was erzeugt wird

**Kern (Inventar und Etiketten, `App\Support\Demo\InventoryDemo`):** 65 Standorte auf allen fünf Ebenen (2 Adressen, 6 Räume, 16 Lagerplätze, 36 Fächer; dazu seit Review Phase 5 an der ersten Adresse zwei Gebäude: „A“ im Code mit Raum `EU-A-201` und einem Regal, „W“ nicht im Code mit Raum `EU-W01`), Kategorien mit Unterkategorien, 30 Boxen (drei davon in anderen Boxen; dazu die duplizierte „Tontechnik-Kiste 1/2“) und rund 400 Gegenstände. Pflichtfälle, je mindestens zweimal: Einzelstück, Mengenartikel, Verbrauchsmaterial, Box, Box in Box, Mengenartikel an zwei Stellen, Mengenartikel im Eingang, defekt (mit Zustandswechsel), ausgemustert, ohne Platz, nicht am Stammplatz, ohne Etikett (jeder zehnte), bewusst ohne Etikett („Kein Etikett nötig“: jeder vierte übrige Mengenartikel und jedes fünfte Fach, seit 27.11.2026), mit Hinweis fürs Etikett, mit Fotos, reservierte Nummern. Seit 01.12.2026: ein Werkzeugkoffer mit Bestandteilen, dessen Hammer fehlt (nicht vollständig), 12 Besteck-Sets (Einheit „Sets“) mit 2 fehlenden Messern und die Box „Tontechnik-Kiste“ mit zwei Audio-Geräten und 4 Kabeln, über `DuplicateItem` zu „Tontechnik-Kiste 1“ und „Tontechnik-Kiste 2“ dupliziert (deshalb 32 Boxen, `InventoryDemo::DUPLICATED_BOXES`). Sie stehen nicht auf dem Testblatt (es ist voll), man findet sie über die Suche. Fotos sind erzeugte farbige Bilder mit Text; ist S3 nicht erreichbar, fehlen sie einfach.

**Veranstaltungen (`Modules\Events\Support\EventsDemo`, seit 18.12.2026):** 12 Veranstaltungen von zwei Monaten zurück bis zwei Monate voraus, je mit einem zufälligen verantwortlichen Mitglied und einem Orga-Team aus 0 bis 3 Mitgliedern; Markierung `event` für andere Module. Schichtpläne an „Erstiwoche“, „Sommerfest“, „Grillfest“ und „Tag der offenen Tür“; der letzte (in der Zukunft) hat einen offenen Anmeldelink und 18 Helfende: 11 fertig, 5 nur mit Zeiten (eine davon von der Orga nachgetragen, ohne E-Mail), 2 nur mit Namen.

**Verleih (`Modules\Loans\Support\LoansDemo`):** 80 Kontakte (vollständige und unvollständige, privat und je Fachschaft), 120 Buchungen (ein Teil an den Veranstaltungen, die je eine vorgeschlagene ausleihende Person bekommen): 40 abgeschlossen, 6 mit Mängeln (ein Teil davon abgeschlossen), 6 storniert, 4 ungeprüft angenommen, 14 ausgegeben (davon überfällige, Eigenbedarf, eine Teilrückgabe, eine Teilausgabe mit offenem Rest und einem Mangel bei der Ausgabe und eine überfällige Teilausgabe, deren Rest nicht abgeholt wurde), 30 bestätigt (drei heute abzuholen, eine nicht abgeholt) und 20 Entwürfe (ein Teil kollidiert mit einer bestätigten Buchung, andere merken Gegenstände vor). Dazu Box-Kontrollen per Pack-PIN und Gegenstände, die zurück, aber noch nicht eingeräumt sind. Seit Review Phase 5: die ältesten 8 abgeschlossenen, 2 mit Mängeln und 2 stornierten Buchungen sind archiviert, und ein Kontakt, dessen Buchungen alle fertig sind, ist gelöscht (79 Kontakte; seine Buchungen tragen den Namen als Text). Kein helles Logo, damit das „S“-Icon zu sehen ist.

**Verleihseite und Nachrichten (Phase 5, ebenfalls `LoansDemo`):** Chat-Verläufe an drei Buchungen (die ausgegebene Buchung des Testblatts mit einer ungelesenen Antwort des Entleihers, die überfällige, eine abgeschlossene), abgehakte Zeilen der Checkliste, eine offene und eine angenommene Verlängerungsanfrage, ein Protokoll mit Mail und Push gemischt (auch Überfällig Stufe 1 und 2 und die Nachricht an den FSR), eine gesperrte Verleihseite, Einstellungen der Verleihseite an einer Buchung und zwei Demo-Konten mit eigenen Benachrichtigungs-Einstellungen. Die Organisation hat eine Telefonnummer. Keine Push-Abos; der Generator verschickt nichts (`NotificationEvents::quietly()`). Erinnerungen, die direkt nach dem Seeden fällig wären, trägt er als „ausgelöst (Demo, nicht verschickt)“ ins Protokoll ein (`Reminders::run(send: false)`), damit der Scheduler danach nichts nachholt; spätere gehen normal raus. Vorher leert er die Warteschlange (`queue:clear`), damit keine Aufträge der alten Daten mit den neuen verschickt werden.

**Fachschaften (seit Phase 6, `LoansDemo`):** 9 Fachschaften unter FSR 1 bis 6 und 8 (FSR 5 und 8 mit zweien, eine ausgeschaltet); etwa 60 % der Kontakte eines Fachschaftsrats haben eine Fachschaft.

**Öffentliche Seite (`Modules\Catalog\Support\CatalogDemo`, nach dem Verleih):** beide Portale online, Passwort des Verleihs für Fachschaftsräte **`demo`**, Text der Startseite, Webseite `https://example.com`. Gleiche Stücke für Einträge mit Anzahl (10 Stehtische, 6 Pavillons, 4 Funkmikrofone, 3 Beamer, je mit Foto am ersten Stück); von den übrigen verleihbaren Gegenständen etwa 60 % öffentlich (davon ein Drittel auch für Fachschaftsräte), jeder zehnte übrige nur für Fachschaftsräte; freigegebene Boxen zeigen ihren Inhalt; dazu eine freigegebene „Kiste …“, in die die Hälfte eines freigegebenen Mengenartikels umgebucht ist und sonst nichts (Teile daraus plus eine Zeile desselben Artikels nehmen die ganze Kiste). 15 Anfragen: 4 unbestätigt, 6 offen (eine nur mit Freitext, eine von einem bekannten Kontakt), 3 angenommen (Entwürfe mit „Aus Anfrage …“; die Kontakte gibt es schon, deshalb bleiben es 79), 2 abgelehnt (eine mit Begründung). Die Anfragen laufen durch die Actions zu ihrer Zeit; es geht keine Mail raus. Keine Etiketten auf dem Testblatt (es ist voll, und der Katalog braucht keinen Scan).

**Kiosk (`Modules\Kiosk\Support\KioskDemo`):** zwei gekoppelte Geräte, „Lager-Tablet“ (Android, druckt direkt) und „iPad Ausgabe“ (iPad, lädt das Etikett als Bild). Ihre Tokens kommen aus dem Startwert; die Kopplungs-Adressen und QR-Codes stehen unter Verwaltung › Einstellungen › Kiosk-Geräte. Am Kiosk entsperren alle Demo-Konten außer dem freien Mitglied mit der PIN 482915. Der Teil läuft als letzter und ändert deshalb keine Nummern des Testblatts.

Jede Buchung läuft durch die Actions zu ihrer eigenen Zeit: Der Generator stellt die Uhr auf die Abholung und auf die Rückgabe (`Carbon::setTestNow`), so tragen Dokumente, Verlauf und Änderungsprotokoll echte Daten. Vergangene Buchungen teilen sich Gegenstände (sie belegen nichts mehr), laufende und künftige haben eigene.

## Fester Startwert

Alle Zufallsentscheidungen gehen über `DemoContext` mit einem festen Startwert (`DemoGenerator::SEED`, Mersenne Twister von PHP). Derselbe Startwert ergibt dieselben Gegenstände in derselben Reihenfolge und damit dieselben Nummern. Nur so bleibt das Testblatt nach jedem `migrate:fresh --seed` gültig. Wer Bausteine oder Reihenfolge ändert, erzeugt das Blatt neu.

## Testetiketten-Blatt

`documentation/demo/testetiketten.pdf`, Format DIN A4:

- Seite 1: 24 Etiketten (3 × 8, je 70 × 37 mm) mit QR-Code, Nummer, Name und wofür das Etikett gedacht ist.
- Seite 2: die Prüfliste: was jedes Etikett ist und was beim Scan passieren soll.

Ausgewählt sind die Pflichtfälle, nicht der ganze Bestand: ein Fach und als Ziel zum Umlagern der Raum im Gebäude mit Code (`EU-A-201`, seit Review Phase 5 statt des zweiten Fachs), Einzelstück, Mengenartikel, Verbrauchsmaterial, defekter und ausgemusterter Gegenstand, Mengenartikel an zwei Stellen, Gegenstand mit Hinweis und Fotos, Box mit Inhalt, Box in Box, reservierte und unbekannte Nummer; aus dem Verleih die Box, ein Einzelstück und ein Mengenartikel einer heute abzuholenden Buchung, eine ausgegebene Box und ein ausgegebener Gegenstand, ein überfälliger Gegenstand, die Verleihseite der ausgegebenen Buchung (seit Phase 5 statt Eigenbedarf), eine ungeprüft zurückgenommene Box, ein noch nicht eingeräumter Gegenstand, ein vermisster Gegenstand und ein in einem Entwurf vorgemerkter Gegenstand, der zugleich als fremder Gegenstand für die Warnung bei der Ausgabe dient (so bleibt das Blatt bei 24 Etiketten).

Die Etiketten wählen die Teile des Generators selbst (`DemoContext::label()`); gespeichert sind sie in der Einstellung `demo.labels`. Das Blatt entsteht auf dem Server mit dompdf und `bacon-qr-code` (`App\Support\Demo\TestSheet`), als einfaches Raster und nicht mit den Vorlagen des Etiketten-Editors.

Die Codes sind Kurzlinks, bis auf die Verleihseite: ihr Code ist der Link der Seite (`label(..., url: …)`). Dieser Link hängt an `APP_KEY`; der im Repository liegende Code öffnet die Seite nur in der Instanz, die das Blatt erzeugt hat. Das Blatt aus der App stimmt immer. Im Repository liegt das Blatt mit `http://localhost`; in der App gibt es unter Verwaltung › Einstellungen › Etiketten (und auf „Etiketten auf Vorrat“) den Knopf „Testetiketten (Demo)“, der das Blatt mit der Adresse der Instanz erzeugt, damit auch die Handykamera die Codes öffnet. Der Knopf erscheint nur, wenn die Instanz Demo-Daten hat (`demo.seeded_at`). Recht: `labels.print`.

## Neue Daten in einer Phase

Regel für alle Phasen (steht auch in `CLAUDE.md`): Jede Phase erweitert den Generator um ihre neuen Daten und Zustände und erzeugt das Testblatt neu.

1. Ein Teil je Baustein: Der Kern meldet seine Teile in `AppServiceProvider` an, ein Modul seinen eigenen in seinem Service Provider (`DemoData::add(Klasse, Modul, Reihenfolge)`). Ein ausgeschaltetes Modul trägt nichts bei.
2. Der Teil implementiert `App\Support\Demo\DemoPart` und nimmt alle Zufälle aus dem `DemoContext` (`int`, `chance`, `pick`, `weighted`, `shuffle`), nie aus `rand()` oder Faker.
3. Was spätere Teile brauchen, markiert er mit `tag()`; spätere Teile holen es mit `tagged()` oder `take()`.
4. Pflichtfälle zuerst, dann Zufall bis zum Umfang. Für das Testblatt `label(Code, Name, wofür, was beim Scan passieren soll)`, optional mit eigener Adresse (`url:`); insgesamt höchstens 24.
5. `php artisan stocks:demo && php artisan stocks:demo-sheet` und das PDF mit einchecken. Die Tests in `tests/Feature/Demo`, `modules/Loans/tests/DemoTest.php` und `modules/Kiosk/tests/KioskDemoTest.php` prüfen Umfang, Pflichtfälle, gleiche Nummern bei gleichem Startwert und dass es jeden Code des Blatts gibt.

## Code

| Was | Wo |
|---|---|
| Ablauf, Konten | `app/Support/Demo/DemoGenerator.php`, `database/seeders/DatabaseSeeder.php` |
| Zufall, Tags, Etiketten | `app/Support/Demo/DemoContext.php` |
| Inventar | `app/Support/Demo/InventoryDemo.php` |
| Verleih | `modules/Loans/Support/LoansDemo.php` |
| Kiosk | `modules/Kiosk/Support/KioskDemo.php` |
| Testblatt | `app/Support/Demo/TestSheet.php`, `resources/views/pdf/demo-sheet.blade.php`, Download `App\Http\Controllers\Labels\DemoSheetController` |
| Befehle | `routes/console.php` (`stocks:demo`, `stocks:demo-sheet`) |
