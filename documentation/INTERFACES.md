# Oberflächen

Stocks hat mehrere Oberflächen für dieselben Vorgänge. Wenn ein Vorgang neu dazukommt oder sich ändert, steht hier, wo er schon bedienbar ist und wo er noch fehlt. So weiß die nächste Arbeitsphase, was nachzuziehen ist.

**Regel:** Wer einen Vorgang hinzufügt oder ändert, trägt ihn hier ein und markiert die Oberflächen, die ihn noch nicht haben.

## Oberflächen

| Oberfläche | Wo | Stand |
|---|---|---|
| Web am PC | `resources/js/pages`, Layout `AppLayout` mit Seitenleiste | Hauptoberfläche, alles Folgende ist dort zuerst |
| Web am Handy | dieselben Seiten, untere Leiste (Dashboard, Gegenstände, Erfassen, Scannen, Mehr; seit 27.11.2026 fünf Plätze, mehr nie) | bedienbar; große Knöpfe, Karten statt Tabellen; als Web-App im Vollbild installierbar |
| Kiosk (Tablet) | Modul `modules/Kiosk`, Layout `Kiosk::KioskLayout`; nutzt die Seiten von PC und Handy unter `/kiosk` (`routes/kiosk.php` je Modul), siehe [KIOSK.md](KIOSK.md) | seit Phase 4: Scannen, Umlagern, Zustand, Verbraucht, Ausmustern (seit 28.11.2026), Etiketten drucken, Ausgabe, Rückgabe, Prüfung und Einräumen; Restzeit mit „Verlängern“; nach jedem Vorgang zur Startseite (Sperre einstellbar) |
| Öffentliche Ansicht gescannter Etiketten | `/s/{code}` ohne Anmeldung, `resources/js/pages/Public`, Layout `PublicLayout` | seit Phase 2: Gegenstand, Box mit Inhaltsliste zum Abhaken, Standort; seit Phase 3 die Box-Kontrolle mit Pack-PIN; siehe [LABELS.md](LABELS.md#öffentliche-ansicht) |
| Verleihseite für Entleiher | `/v/{loan}/{token}` ohne Anmeldung, `Loans::Page/Show`, Layout `PublicLayout`; als eigene Web-App installierbar, siehe [LOANS.md](LOANS.md#verleihseite) | seit Phase 5: Reiter Chat, Übersicht, Material; Pack-PIN, Dokumente, Kontakte, Verlängerung, Benachrichtigungen mit Push |
| Öffentliche Seite (Startseite, Katalog, Anfragen) | Modul `modules/Catalog`, `/` für Gäste, `/verleih` und `/verleih/fsr` ohne Anmeldung, Layout `PublicLayout` (breit für den Katalog), siehe [CATALOG.md](CATALOG.md) | seit Phase 6: Startseite, zwei Portale, Katalog mit freien Zeiten, Anfrage mit Bestätigung per Mail |
| Etiketten, Kamera-Scan | Seiten `Labels/*` und `Inventory/Scan`, siehe [LABELS.md](LABELS.md) | seit Phase 2 am PC und am Handy, seit Phase 4 Scannen und Drucken auch am Kiosk; Handscanner zusätzlich über Eingabefelder |

## Darstellung

| Was | Web PC | Web Handy | Kiosk | Anmeldeseite |
|---|---|---|---|---|
| Logo aus den Einstellungen | ✓ oben links, Quadrat 64 px mit Name | ✓ obere Leiste, klein mit Name | ✓ Kopfzeile, klein mit Name | ✓ Quadrat 250 px mittig über dem Namen |
| Logo für helle Hintergründe im hellen Modus, sonst das Logo für dunkle (Review Phase 5) | ✓ | ✓ | ✓ | ✓ (auch Verleihseite) |
| Favicon aus den Einstellungen (PNG oder ICO; seit v0.1.1 mit dem Typ aus den Bytes ausgeliefert) | ✓ | ✓ | ✓ | ✓ |
| Icon auf dem Home-Bildschirm: eigenes Symbol ohne Rand (seit v0.1.1), sonst helles Logo auf Weiß, sonst weißes „S“ auf der Akzentfarbe | ✓ | ✓ | ✓ (eigenes Manifest) | n. v. |
| Als App installieren auf Android (Chrome, Edge, Samsung Internet; 02.12.2026: Service Worker auf jeder Seite, vorher nur nach Push) | n. v. (am PC ebenfalls über den Browser installierbar) | ✓ | ✓ (eigenes Manifest) | ✓ (Verleihseite: eigenes Manifest) |
| Home-Bildschirm-App startet auf `/` (02.12.2026, vorher `/dashboard`): Angemeldete kommen zum Dashboard, Gäste zur öffentlichen Startseite (ohne Katalog zur Anmeldung). `id` bleibt `/dashboard`, installierte Apps bleiben dieselbe App | ✓ | ✓ | n. v. (eigenes Manifest) | ✓ (Startseite) |
| Akzentfarbe aus den Einstellungen wirkt überall (Review Phase 5: vorher von `app.css` überschrieben) | ✓ | ✓ | ✓ | ✓ (auch Verleihseite) |
| PDFs und Bilder in der Home-Bildschirm-App und in Bluefy auf iPhone und iPad (v0.2.0, `UiFileViewer`, `useFileViewer`, `usesFileViewer()`; Bluefy erkannt an iPhone/iPad mit Bluetooth, Safari hat nie Bluetooth): eigene Vorschau im Vollbild (pdf.js, mit zwei Fingern oder Doppeltippen zoomen, Seitenanzeige „Seite x von y“ unten rechts) mit rundem Teilen-Knopf unten links → Teilen-Menü von iOS (Drucken, In Dateien sichern, Senden). Grund: iOS zeigt PDFs in der Home-Bildschirm-App ohne Teilen, ignoriert `window.print()` und hängt bei Downloads; Bluefy reagiert auf Downloads gar nicht und zeigt PDFs schlecht. Greift für alle Links auf `.pdf` und Links mit `data-file-viewer` (Dokumente der Buchung, Fotos am Gegenstand); mehrere Bilder (Etiketten für die Niimbot-App) teilt der Knopf zusammen; Safari, PC und Android behalten den normalen Link | n. v. (normaler Link) | ✓ als Home-Bildschirm-App und in Bluefy auf iOS | ✓ wenn das iPad Stocks vom Home-Bildschirm startet | n. v. (Verleihseite: ✓ als Home-Bildschirm-App) |
| Fenster (`UiModal`, 02.12.2026, Issues #59 und #60): liegen über Seitenleiste, oberer und unterer Leiste; schließen über X, Escape und ihre eigenen Knöpfe, ein Klick daneben schließt nur Fenster ohne Eingaben (`dismissible`: Hilfe, Rückfragen, Info zum Gegenstand, Menü „Mehr“, Warenkorb, QR-Code, PIN der Kiosk-Sperre) | ✓ | ✓ | ✓ | n. v. (Verleihseite und Katalog: ✓) |
| **„Zurück“ auf jeder Seite** (02.12.2026, `LayoutBackButton` in `AppLayout`, `useBackNavigation`): kleiner Knopf oben links über dem Seitentitel. Kam man in diesem Tab von einer Seite von Stocks, geht er im Verlauf zurück (Suche, Filter, Sortierung, Position und geladene Einträge bleiben) und lädt die Seite dort neu, damit sie zeigt, was inzwischen geändert wurde (Listen aktualisieren ihre Zeilen über das Live-Update); sonst (Link, gescannter Code, neuer Tab, frisch gestartete Home-Bildschirm-App) eine Ebene höher zum nächsten Menüeintrag über der Seite, sonst zum Dashboard. Auf dem Dashboard nur, wenn es eine Seite davor gibt | ✓ | ✓ (nicht in der oberen Leiste) | n. v. (eigenes „Zurück“ in der Kopfzeile, siehe Abschnitt Kiosk) | n. v. (auch nicht auf den öffentlichen Seiten und der Verleihseite) |
| Version und „Update verfügbar“ (24.11.2026, `LayoutAppVersion`) | ✓ Seitenleiste zwischen Abmelden und Impressum/Datenschutz; eingeklappt nur Symbol mit Tooltip | ✓ Menü „Mehr“ unter Abmelden | n. v. | n. v. |

## Vorgänge des Inventars

✓ = vorhanden, – = fehlt noch, n. v. = dort nicht vorgesehen

| Vorgang | Web PC | Web Handy | Kiosk | Anmerkung für spätere Oberflächen |
|---|---|---|---|---|
| Gegenstände suchen und ansehen | ✓ | ✓ | nur Scan-Karte | Suche nimmt Artikelnummer und Kennziffer, mit und ohne Bindestrich |
| Gegenstände filtern und sortieren wie im Shop (Art, Kategorie, Ort, Zustand mehrfach, Verleih, Bestand, Foto, Bestandteile, Etikett, Archiv; Trefferzahl; „Sortieren“ und Spaltenköpfe) | ✓ | ✓ | n. v. | am Handy „Filter“ und „Sortieren“ unter der Suche, alle Filter in einer Leiste von unten; ab Tablet Filter-Knöpfe mit eigener Auswahl, seltene unter „Mehr“, aktive Filter als Chips (28.11.2026), siehe INVENTORY.md |
| Boxen in „Gegenstände“ und „Ohne Platz“ zum Aufklappen (Inhalt wird beim Aufklappen geladen) | ✓ | ✓ | n. v. | immer zugeklappt, auch mit Suche und Filtern; ohne Suche und Filter steht der Inhalt nur unter seiner Box; der Schalter „Nach Boxen gruppieren“ entfällt (28.11.2026). Tabellen-Slot `after-row` in `UiTable`; Karten im Raster statt Tabelle, sobald die Tabelle nicht mehr in die Breite passt (gemessen, keine feste Grenze; 02.12.2026), aufgeklappter Box-Inhalt dann in der Karte der Box |
| „Ohne Platz“ ohne ausgegebene Gegenstände (Review Phase 5) | ✓ | ✓ | n. v. | ausgegebene stehen nur in der Gesamtliste mit „ausgegeben bis …“; zurück, aber nicht eingeräumt, und vermisst bleiben in „Ohne Platz“; gilt auch für die Dashboard-Zahl |
| Kennziffer beim Tippen (27.11.2026, Standort-Dialog) | ✓ | ✓ | n. v. | unter dem Kürzel „Kennziffer: EU-014-R03.4“, beim Bearbeiten alt → neu und ein Beispiel darunter; rot mit „gibt es schon“, wenn die Kennziffer vergeben ist (Speichern dann gesperrt); gleiche Regeln wie `Location::fullCodeOf()` |
| **Mehrere anlegen** (Lagerplätze und Fächer, 27.11.2026, `CreateLocations`, `CodeSequence`) | ✓ | ✓ | n. v. | im Dialog „+ Lagerplatz“ / „+ Fach“ Häkchen „Mehrere anlegen“ mit Anzahl (höchstens 50); Stocks zählt im Muster weiter (1 → 2, R01 → R02, R9 → R10, A → B bis Z); die Maske zeigt alle geplanten Kennziffern, vergebene rot, und sperrt dann „N anlegen“; der Server prüft alle vorher und legt alles oder nichts an |
| Gebäude als Standort-Stufe (Review Phase 5) | ✓ | ✓ | n. v. | Standorte: an einer Adresse „+ Raum“ und „+ Gebäude“, Schalter „Im Code zeigen“ mit Rückfrage, wie viele Kennziffern sich ändern; Gebäude mit eigenem Symbol im Baum und in „Darin“; Gegenstände liegen nicht in Gebäuden (auch nicht in der Ortswahl, am Kiosk ebenso); Kiosk-Standortwahl braucht nichts Neues |
| Geführtes Erfassen (27.11.2026, `Inventory/Capture`, Eintrag „Erfassen“ in der Navigation, am Handy in der unteren Leiste): Daten → Bilder → Ort (Scan oder Tippen, „Auch als Stammplatz“) → ggf. Stammplatz → Etikett (Bild des Etiketts, Editor über „Etikett anpassen“, Vorlage, Hinweis, Kopien, Drucker verbinden) → Übersicht → „Erstellen und drucken“; „Anzahl gleicher Stücke“ für Einzelstücke; danach „Nächster Gegenstand“ mit denselben Vorgaben und die Liste der Runde | ✓ | ✓ | – | etikettiert nur nach Direktdruck oder mit Häkchen „Etikett wurde aufgeklebt“; ohne `labels.print` fehlt der Schritt Etikett; Kiosk bewusst noch nicht (Entscheidung von Maurice), die Seite baut ihre Adressen aber schon mit `url()`. Fünf Plätze unten: die Symbole werden dann kleiner (`h-4 w-4`), lange Titel abgeschnitten |
| Barcode der Verpackung beim Erfassen (27.11.2026, `InventoryCaptureProductLookup`): EAN scannen oder tippen, Vorschläge für Name, Beschreibung und Bilder aus UPCitemdb, Open Food Facts und Open Products Facts, jeder Teil abwählbar; „Gibt es schon“ bei gleicher EAN; EAN am Gegenstand (auch in „Bearbeiten“, Suche); kleines „©“ an übernommenen Fotos; abschaltbar unter Einstellungen › Allgemein („Produktdaten per Barcode“) | ✓ | ✓ | – | Seite „Scannen“ erkennt EANs bewusst noch nicht (Entscheidung von Maurice); Kiosk hat kein Erfassen |
| **Duplizieren** (01.12.2026, Knopf am Einzelstück und an der Box, `InventoryDuplicateModal`, `DuplicateItem`): Anzahl, „Namen nummerieren“ mit Vorschau, Zustand, Häkchen „Was mitkommt“, Inhalt als Baum, Warnung bei zu wenig im Eingang mit „Trotzdem erstellen, Sollmenge festlegen“; danach Karte „Neu angelegt“ mit „Etikett fehlt“ | ✓ | ✓ | n. v. (keine Gegenstandsseiten) | kein Druckfenster danach (Entscheidung von Maurice); Recht `inventory.edit`; siehe INVENTORY.md#duplizieren |
| **Mehrfachaktionen in der Gegenstandsliste** (01.12.2026, Leiste `InventoryBatchActions`): Etiketten drucken, Freigabe setzen, Duplizieren, Umlagern, Kategorie ändern, Zustand ändern, Kein Etikett nötig, Ausmustern, Löschen | ✓ | ✓ (Leiste fest unten über der Navigation) | n. v. (keine Gegenstandsliste) | Häkchen mit jedem Recht der Leiste (Review 01.12.: vorher nur mit `labels.print`); Filter und Suche leeren die Auswahl; was nicht geht, wird übersprungen und in der Meldung genannt; Knöpfe ohne Recht fehlen; ersetzt die Knöpfe „N Etiketten drucken“ und „Freigabe setzen“ im Seitenkopf |
| „Namen nummerieren“ bei „Anzahl gleicher Stücke“ im Erfassen (01.12.2026) | ✓ | ✓ | – | wie das Erfassen selbst nicht am Kiosk |
| Gegenstand anlegen, mit Fotos | ✓ | ✓ | n. v. | Fotos werden im Browser verkleinert (`useImageCompression`); seit v0.1.1 legt der Server zu jedem Foto ein Vorschaubild für Listen an |
| Inhalt einer Box auf der Seite der Box, mit Vorschaubild je Zeile (seit v0.1.1) | ✓ | ✓ | n. v. (keine Gegenstandsseiten) | Baum `InventoryContentsTree`, Boxen in Boxen aufklappbar; die öffentliche Ansicht zeigt ihre Inhaltsliste mit Vorschaubildern |
| Umlagern per Scan (zwei Schritte) | ✓ | ✓ | ✓ | auf der Seite „Scannen“; die Seite „Umlagern“ gibt es am Kiosk nicht |
| Umlagern über den Gegenstand | ✓ | ✓ | n. v. | Dialog mit Ortsvorschlägen |
| Umschalter **Ort / Stammplatz / Beides** beim Umlagern (27.11.2026, `InventoryMoveTargetSwitch`, `mode` an `POST /inventory/move`) | ✓ | ✓ | ✓ | Scan-Karte („Umlagern“ und „Hierher umlagern“), Seite „Umlagern“, Dialog am Gegenstand; steht anfangs auf „Ort“ (Scan-Karte bei jedem neuen Umlagern wieder), auf der Seite „Umlagern“ bleibt die Wahl für die nächsten Scans; „Stammplatz“ ändert nur den Stammplatz (kein Eintrag im Bewegungsverlauf, aber im Änderungsprotokoll); ohne `inventory.edit` fehlt der Umschalter. Keine neuen Knöpfe auf der Scan-Karte; im Hinweis steht der Umschalter links, „Abbrechen“/„Beenden“ rechts in eigener Zeile |
| Fotos am Handy: unter Android eigene Knöpfe „Kamera“ und „Galerie“ (27.11.2026, `usePlatform`) | ✓ (ein Knopf) | ✓ | ✓ (Android-Tablet: zwei Knöpfe) | Android öffnet bei einem Dateifeld direkt die Galerie, iOS fragt selbst nach Kamera, Mediathek oder Dateien und behält einen Knopf; gilt für `UiPhotoPicker` (Erfassen, Anlegen, Zustand, Ausgabe, Rückgabe) und das Hochladen auf der Gegenstandsseite („Foto mit der Kamera“) |
| Vorschaubild wählen („Als Vorschau“) | ✓ | ✓ | n. v. | 27.11.2026 behoben: ab dem zweiten Wechsel kam ein Serverfehler (Sortierung wurde negativ); die Fotos werden jetzt ab 1 neu durchnummeriert |
| Zustand ändern mit Begründung und Fotos | ✓ | ✓ | ✓ | Zustände kommen aus der Liste der Einstellungen; Fotos werden nacheinander hinzugefügt (`UiPhotoPicker`), auch einzeln mit der Handykamera |
| Rückfrage bei gebuchtem Material („Ja, trotzdem“) | ✓ | ✓ | ✓ | vor Ausmustern, Verbrauchen und einem Zustand, der als Schaden gilt, wenn eine bestätigte Buchung oder ein Rest damit rechnet; `InventoryReservedConfirm` in den Dialogen, auf „Scannen“ und „Umlagern“ |
| Bestand eines Mengenartikels je Stelle | ✓ | ✓ | ✓ | Seite (Karte „Bestand“ mit Umlagern, Verbraucht, Ausmustern je Stelle), Scan-Karte, Standort, Box-Inhalt, Liste „an N Stellen“; öffentliche Inhaltsliste „x von y“ (28.11.2026; Abteilen und Zurückbuchen entfallen) |
| Stelle wählen („Von“) | ✓ | ✓ | ✓ | Umlagern, Scan-Karte, Verbraucht, Ausmustern, Ausgabe einer Buchung; nur wenn Stücke an mehreren Stellen liegen |
| Mengenartikel nachbuchen (in „Erfassen“, Suche mit Vorschlägen nach Name, Nummer oder EAN; Hinweis bei Dubletten) und Seite „Mengenartikel“ (Im Eingang mit Einräumen, unter Mindest- oder Sollmenge mit Auffüllen) | ✓ | ✓ (Menü „Mehr“) | – | ersetzt „Wareneingang“ (28.11.2026); `/inventory/bulk-items` (`inventory.view`), Nachbuchen `inventory.edit`; Dashboard-Kachel verlinkt dorthin. Kiosk bewusst nicht (Entscheidung 27.11.) |
| Einpacken / Mengenartikel einräumen | ✓ | ✓ | fehlt | Mengenartikel-Seite (Karte „Bestand“, Ziel frei), Box-Seite „Mengenartikel einpacken“, Standort-Seite „Mengenartikel einräumen“; läuft als Umlagern mit Quelle. Am Kiosk fehlt der Weg über die Scan-Karte einer Box. Ziel Buchung: „Zur Buchung hinzufügen“ fragt bei Mengenartikeln „Von“ und merkt die Stelle an der Position (`loan_items.source_key`), die Ausgabe nimmt sie vor |
| „+“ aus dem Eingang und Sollmenge je Stelle | ✓ | ✓ | fehlt | an jeder Stelle in der Karte „Bestand“, im Box-Inhalt und in der Liste des Standorts; „Sollmenge festlegen“ an Box und Standort auch für Artikel, die dort noch nicht liegen. Kein eigenes Zählen (28.11.2026) |
| Mindestbestand: Feld, Hinweis, Abzeichen, Filter, Dashboard | ✓ | ✓ | – | Formular und Erfassen; „Mangel“ zählt auch Stellen unter ihrer Sollmenge (28.11.2026); Abzeichen in der Liste in der Spalte „Zustand“, nicht mehr „Ort“ (02.12.2026) |
| Bestandteile pflegen (Liste „Anzahl × Bezeichnung“) | ✓ | ✓ | ✓ (Erfassen) | Formular und Erfassen: Schalter „Hat Bestandteile“ bei Einzelstücken und Boxen, bei Mengenartikeln nur mit einer Einheit „Hat Bestandteile“ (28.11.2026) |
| Bestandteile prüfen („Prüfen“, bei Sets „Fehlende eintragen“) | ✓ | ✓ | fehlt | Karte „Bestandteile“ am Gegenstand, Recht `inventory.move`; der Kiosk hat keine Gegenstandsseite, die Route steht nicht in `routes/kiosk.php` |
| Bestandteile anzeigen | ✓ | ✓ | – | Gegenstandsseite mit Fehlendem; öffentliche Ansicht ohne Fehlendes; Box-PDF zum Abhaken, vor dem Inhalt der Box |
| Auffüllen (Sollmenge aus dem Eingang) | ✓ | ✓ | fehlt | Knopf an Box-Inhalt und Standort, sobald eine Stelle unter ihrer Sollmenge liegt, Recht `inventory.move` |
| Mengenartikel: „Vorhanden“ (Bestand ohne verliehene und vermisste Stücke, 27.11.2026) | ✓ | ✓ | ✓ (Scan-Karte) | Seite: Feld „Vorhanden“; Scan-Karte „(38 vorhanden)“; Liste „38 / 50“; Hinweise in Umlagern, Verbrauchen, Ausmustern |
| Mengenartikel: was gerade nicht hier ist (27.11.2026) | ✓ | ✓ | n. v. | Reiter „Verleih“ am Gegenstand, Abschnitt „Gerade nicht hier“: je Buchung Anzahl, Zustand (ausgegeben, zurück nicht eingeräumt, vermisst) und Notizen; Hinweis „12 Stück ausgegeben an …“ ohne Sperre; der Kiosk hat keine Gegenstandsseite mit Reitern |
| **Verbraucht** (Verbrauchsmaterial ausbuchen) | ✓ | ✓ | ✓ | eigener Knopf, nur wenn die Einheit Verbrauchsmaterial ist |
| Ausmustern, auch Teilmengen | ✓ | ✓ | ✓ (Scan-Karte, seit 28.11.2026) | Recht `inventory.retire`; Kiosk-Route `items.retire`, ob das Kiosk-Konto darf, entscheidet seine Rolle |
| Verbraucht/Ausmustern direkt in Listen | ✓ | ✓ | ✓ (Scan-Karte) | im Box-Inhalt (`InventoryContentsTree` mit `actions`) und auf der Standort-Seite, je Eintrag mit seiner Stelle; Dialog `InventoryRetireModal` (28.11.2026) |
| Verbrauch bei der Rückgabe („zurück“ und „verbraucht“, Rest fehlt) | ✓ | ✓ | ✓ | Rückgabe und Prüfung; Anzeige an der Position, im Rückgabebeleg und auf der Verleihseite (28.11.2026) |
| Verbraucht/Ausmustern in der Positionsliste einer Buchung | ✓ | ✓ | n. v. | nur Mengen-Positionen, die noch nicht ausgegeben sind: die Stücke gehen von ihrer Stelle ab, die Position wird kleiner (bei 0 entfällt sie). Ausgegebene Stücke zählt die Rückgabe (28.11.2026). „Verbraucht“ nur bei Verbrauchsmaterial (Recht `inventory.move`), die anderen Gründe mit `inventory.retire`; ohne passendes Recht kein Knopf (01.12.2026) |
| Verlaufseintrag löschen | ✓ | ✓ | n. v. | nur Admin |
| Zustände und Einheiten verwalten | ✓ | ✓ | n. v. | Untermenü Verwaltung › Einstellungen |
| Mailserver einstellen, Status, Test-Mail | ✓ | ✓ | n. v. | Verwaltung › Einstellungen › Benachrichtigungen (bis Phase 4 „E-Mail“); Status als Badge im Menü, unter dem Titel; seit Review Phase 5 prüft der Scheduler alle 5 Minuten, das Badge steht ohne Aufruf der Seite; die Test-Mail hat das Design aller Mails |
| Vorschau der Mails (Test-Mail, Einladung) | ✓ | ✓ | n. v. | Links unter „Test-Mail“, öffnen im neuen Tab, verschickt nichts |
| Logos hochladen (dunkle und helle Hintergründe, Druck-Logo, Favicon, seit v0.1.1 Symbol für den Home-Bildschirm) | ✓ | ✓ | n. v. | Verwaltung › Einstellungen › Allgemein, Karte „Logo und Symbol“; Vorschau auf dem passenden Hintergrund |
| Hinweis fürs Etikett pflegen | ✓ | ✓ | n. v. | Feld im Formular des Gegenstands |
| Box-Inhaltsliste als PDF | ✓ | ✓ | n. v. | Knopf auf der Box, wahlweise als Brief (DIN 5008) mit eingegebenem Empfänger, Vorschaubilder wählbar; nicht in der öffentlichen Ansicht |

## Etiketten und Scan

Seit Phase 2, siehe [LABELS.md](LABELS.md); am Kiosk seit Phase 4.

| Vorgang | Web PC | Web Handy | Kiosk | Öffentliche Ansicht | Anmerkung für spätere Oberflächen |
|---|---|---|---|---|---|
| Scannen mit Kamera (Seite „Scannen“, Aktionen am Treffer) | ✓ | ✓ | ✓ | n. v. | Kamera braucht HTTPS; `InventoryCameraScanner` ist wiederverwendbar. Gelesen wird nur, was im Quadrat liegt; Schalter „Automatisch“ in der Leiste unter dem Bild (aus: Tippen aufs Bild oder „Scannen“ liest das Quadrat einmal, sonst „Kein Code im Quadrat“), gemerkt je Gerät. Am Handy füllt die Kamera den Bildschirm und wird bei einem Treffer oben kleiner, die Karte steht darunter (nicht darüber), „Kamera groß“ blendet sie wieder aus |
| Scannen mit Handscanner ohne Feld | ✓ | ✓ | ✓ | n. v. | `useScannerInput` |
| Kamera auf der Seite „Umlagern“ | ✓ | ✓ | n. v. | n. v. | |
| „Hierher umlagern“ (alles an einen Standort scannen) | ✓ | ✓ | ✓ | n. v. | auf der Seite „Scannen“ am Standort |
| Etikett drucken (Vorschau mit echten Daten) | ✓ | ✓ | ✓ | n. v. | Direktdruck Niimbot per Bluetooth in Chrome/Edge (PC, Android) und seit v0.1.1 im Browser Bluefy auf iPhone und iPad (Geräteauswahl seit v0.2.0 nur nach Namensanfang, sonst zeigte Bluefy keine Geräte), seriell/USB auch in Firefox über HTTPS (Hinweis mit Link zum App Store, `LabelsDirectPrintHint`); sonst laden iPhone und iPad das Bild für die Niimbot-App. Papier in der Home-Bildschirm-App und in Bluefy auf iPhone und iPad (kein Druckdialog dort): seit v0.2.0 als PDF in der Vorschau, drucken über Teilen → Drucken; das Bild für die Niimbot-App dort ebenfalls in der Vorschau statt als Download (Teilen → Bild sichern). Am Kiosk entscheidet die Plattform des Geräts, „Als Vorlage speichern“ fehlt dort |
| Sammeldruck (Auswahl, Box-Inhalt, Fächer unter einem Standort) | ✓ | ✓ | – | n. v. | Recht `labels.print`; „Alle drucken“ oder „Einzeln“ mit Auswahl und eigener Anzahl je Etikett (seit 02.12.2026); am Kiosk nur das Etikett der Scan-Karte |
| Etiketten auf Vorrat, Reservierungen freigeben | ✓ | ✓ | n. v. | n. v. | Verwaltung › Einstellungen › Etiketten auf Vorrat |
| Gegenstand aus reservierter Nummer anlegen | ✓ | ✓ | n. v. | n. v. | Scan oder Kurzlink öffnet das Formular mit der Nummer |
| Vorlagen gestalten, Drucker verwalten | ✓ | eingeschränkt | n. v. | n. v. | Editor am Handy bedienbar, aber eng; gedacht für den PC |
| Testdruck im Editor (Review Phase 5) | ✓ | eingeschränkt | n. v. | n. v. | Karte „Testdruck“ neben der Vorlage: Papier, Niimbot direkt oder als Bild, mit erfundenen Daten (Code TEST); vermerkt nichts als gedruckt. Druckwege gemeinsam mit „Drucken“ (`useLabelPrinting`) |
| Filter „Etikett“: fehlt / gedruckt / bewusst ohne (27.11.2026, ersetzt „Noch ohne Etikett“) | ✓ | ✓ | n. v. | n. v. | Gegenstandsliste (`?label=missing\|printed\|none`, alter Link `?unlabeled=1` = „fehlt“) und Standortliste; „N Etiketten drucken“ in der Standortliste bei „Etikett fehlt“ |
| **Kein Etikett nötig** (27.11.2026, `items.no_label`, `locations.no_label`, `App\Enums\LabelStatus`) | ✓ | ✓ | – | n. v. | Häkchen im Formular des Gegenstands, im Standort-Dialog und im Erfassen (Schritt Etikett, ohne `labels.print` im Schritt Daten); am Gegenstand Hinweis „Noch kein Etikett gedruckt“ mit „Kein Etikett nötig“ (Recht `inventory.edit`) und „ist bewusst ohne Etikett“ mit „Braucht doch eins“; Sammeldruck von Box-Inhalt und „alle darunter“ lässt sie weg, ausdrücklich gewählte werden gedruckt; ein gedrucktes Etikett nimmt die Markierung weg. Kiosk: keine Gegenstandsseite, das Häkchen fehlt dort |
| Gescanntes Etikett ohne Konto ansehen | n. v. | n. v. | n. v. | ✓ | Name, Nummer, Foto, Eigentümer, Kontakt; Box-Inhalt zum Abhaken |

## Vorgänge des Verleihs

Seit Phase 3, siehe [LOANS.md](LOANS.md). Ausgabe, Rückgabe, Prüfung und Einräumen laufen seit Phase 4 auch am Kiosk (optional, Modul Kiosk); Anlegen und Verwalten bleiben am PC. Seit Phase 5 gibt es die Verleihseite für Entleiher (Spalte „Verleihseite“), die öffentliche Anfrage kommt in Phase 6.

| Vorgang | Web PC | Web Handy | Kiosk | Öffentliche Ansicht | Verleihseite | Anmerkung für spätere Oberflächen |
|---|---|---|---|---|---|---|
| Buchungen suchen, filtern, ansehen | ✓ | ✓ | nur Liste | n. v. | Stand der eigenen Buchung | am Kiosk „Heute abholen“ und „Ausgegeben“ mit Scan der Buchungsnummer, einer Box oder eines Gegenstands |
| Buchung anlegen und ändern, Kontakt im selben Dialog anlegen | ✓ | ✓ | n. v. | als Anfrage (Phase 6, öffentliche Seite) | n. v. | Kontaktdaten nur mit `loans.manage`; nach der Ausgabe nur Anlass, Notiz und Veranstaltung (Formular blendet den Rest aus, der Server lehnt ihn ab); seit 01.12.2026 unter dem Formular „Bearbeiten“ auch die Karte „Positionen“ wie auf der Buchung; die Person heißt überall „Ausleihende Person“, der Kontakt, für den sie ausleiht, „Ausgeliehen für“ (Haken „Für jemand anderen ausgeliehen“, 02.12.2026, #57; auch Buchungsseite, Liste, Buchungsfenster, Kontakte, Verleihseite, Chat, Unterschriftszeile der PDFs, Nachrichten; Vertragstext und Personenblock der PDFs vorerst nicht) |
| „Nicht abgeholt“ (bestätigt, Rückgabetermin vorbei) | ✓ | ✓ | „Abholung verpasst“ | n. v. | n. v. | Statusabzeichen in Listen, Hinweis mit Stornieren auf der Buchung, kein „Ausgeben“ mehr; am Kiosk nur verpasste Abholungen, deren Rückgabetermin noch kommt |
| Positionen per Suche oder Scan hinzufügen, Menge ändern, entfernen | ✓ | ✓ | nur bei der Ausgabe (fremder Gegenstand per Scan) | n. v. | Rest „kommt noch“ (nur ansehen) | auf der Buchung und unter „Bearbeiten“; nach der Ausgabe bis zum Rückgabetermin als Rest (Nachausgabe), ändern und entfernen nur am Rest (seit 01.12.2026); bei der Ausgabe per Suche („Hinzufügen“) nur am PC und Handy; am Kiosk nur der fremde Gegenstand bei der Ausgabe, mit `loans.manage`; Änderungen im Änderungsprotokoll |
| „Zur Buchung hinzufügen“ aus dem Scan-Tab | ✓ | ✓ | n. v. | n. v. | n. v. | Aktion auf der Scan-Karte, Seite zur Wahl der Buchung |
| Verfügbarkeit, Kollision, nächster freier Termin, Vormerkungen | ✓ | ✓ | n. v. | n. v. | n. v. | auf der Buchung je Position |
| Bestätigen, Stornieren, Verlängern, Pack-PIN neu setzen | ✓ | ✓ | n. v. | n. v. | Pack-PIN ändern, Verlängerung anfragen | Stornieren mit Grund, Recht `loans.cancel` |
| Kalender (Monat) und Zeitstrahl | ✓ | ✓ | n. v. | – (Phase 6) | n. v. | am Handy Liste nach Tagen, Zeitstrahl wischbar |
| Reiter „Verleih“ am Gegenstand | ✓ | ✓ | n. v. | n. v. | n. v. | Zeitstrahl und alle Buchungen des Gegenstands |
| Hinweis „ausgegeben an … bis …“ und Sperre | ✓ | ✓ | ✓ | n. v. | n. v. | Seite, Liste, Scan-Karte; Umlagern und Ausmustern gesperrt; am Kiosk auf der Scan-Karte ohne Link zur Buchung |
| Ausgabe in Schritten (Material, Person, Dokumente, Unterschriften) per Scan mit Abhaken, fremden und fehlenden Teilen | ✓ | ✓ | ✓ | n. v. | n. v. | Stand auf dem Server, auf einem anderen Gerät fortsetzbar (auch vom Kiosk am PC); Inhalt einer abgehakten Box ohne Haken „bleibt hier“ (an der Zeile und unter der Liste); bei Abholung vor dem Termin steht eine Kollision rot an der Zeile; Schritt Person heißt „Ausleihende Person: Wer holt ab?“ und erklärt, dass sie abholt, den Leihvertrag unterschreibt und haftet (deshalb volle Kontaktdaten), an jedem Unterschriftsfeld steht, wer unterschreibt (02.12.2026, #57) |
| Teilausgabe (weniger Stück oder einzelne Positionen), Rest später nachausgeben oder streichen | ✓ | ✓ | ✓ | n. v. | n. v. | „Anzahl ausgeben … von n gebucht“ an Mengen-Positionen, „… von n in der Box“ an Mengen im Inhalt einer Box (auch Boxen in Boxen, übrige Stücke bleiben hier, seit 01.12.2026); Schritt „Rest“; Nachausgabe mit eigener Materialliste „Nachtrag“ und Unterschriften, ohne neuen Vertrag; am Kiosk unter „Heute abholen“ mit „Rest nachausgeben“; nach dem Rückgabetermin nur noch „Rest streichen“ (die Ausgabeseite zeigt dann nur den Schritt „Rest“) |
| Mangel bei der Ausgabe (beschädigt, verschmutzt, unvollständig), auf Wunsch nicht ausgeben | ✓ | ✓ | ✓ | n. v. | n. v. | Knopf „Mangel“ an der Zeile; steht auf der Materialliste und bei der Rückgabe („Schon bei der Ausgabe“) |
| Unterschrift auf dem Bildschirm oder „auf Papier unterschrieben“ | ✓ | ✓ | ✓ | n. v. | n. v. | Unterschriftenfeld `SignaturePad`, groß (am Tablet zwei nebeneinander), erst nach dem Abhaken; Foto des Blatts anhängbar |
| Leihvertrag, Materialliste, Buchungsbestätigung, Rückgabebeleg als PDF | ✓ | ✓ | nur Vorschau | n. v. | ✓ (ohne Papier-Scan) | Download von der Buchung, nur mit `loans.issue` oder `loans.manage` (auch die Unterschriften); seit Phase 5 mit QR-Code der Verleihseite, per Mail an den Entleiher und auf der Verleihseite; am Kiosk Leihvertrag und Materialliste vor der Unterschrift; in der Home-Bildschirm-App auf iOS in der eigenen Vorschau mit Teilen-Knopf (v0.2.0) |
| Box-Kontrolle mit Pack-PIN | n. v. | n. v. | n. v. | ✓ | Pack-PIN sichtbar | auf `/s/{code}` der Box, ohne Konto; nach fünf falschen PINs 15 Minuten warten (je Box und Adresse) |
| Rückgabe in Schritten (Material, Übersicht, Unterschriften) per Scan, Teilrückgabe, Mängel mit Foto | ✓ | ✓ | ✓ | n. v. | n. v. | „Rückgabe dieser Buchung“ auch auf der Scan-Karte; eine abgehakte Box hakt ihren Inhalt mit ab (auch bei der Ausgabe); am Handy Name oben, Anzahl und Mangel darunter; fehlende Unterschrift: Meldung unter dem Feld, je Rolle ein Satz („Hier fehlt …“), gleich bei Ausgabe, Rückgabe und „Ungeprüft annehmen“ (02.12.2026, #57) |
| Ungeprüft annehmen, spätere Prüfung | ✓ | ✓ | ✓ | n. v. | n. v. | Liste „Prüfung offen“ unter Verleih › Rückgaben |
| Bestandteile bei Ausgabe und Rückgabe abhaken (Einzelstücke, Boxen; Sets: „Es fehlen“ bei der Rückgabe) | ✓ | ✓ | ✓ | n. v. | n. v. | Unterpunkte an der Zeile mit „fehlt“ und „Alle abhaken“; nicht Abgehaktes gilt als fehlend; Fehlendes bei der Rückgabe macht die Zeile „unvollständig“; auf Materialliste und Rückgabebeleg (28.11.2026) |
| Bestandteile beim Packen (Pack-PIN) und in der Checkliste | n. v. | n. v. | n. v. | ✓ (Einzelstücke zum Abhaken, Sets als Info) | ✓ (Unterpunkte, nur im Browser gemerkt) | öffentliche Box-Seite zählt Bestandteile mit („x von y abgehakt“); Verleihseite zeigt, was schon bei der Ausgabe fehlte (28.11.2026) |
| Einräumen per Scan (Gegenstand, dann Regal; Mengenartikel: Scan ihres Ortes bestätigt, ein anderer Ort wird abgelehnt, seit 27.11.2026) | ✓ | ✓ | ✓ | n. v. | n. v. | Liste „Noch nicht eingeräumt“ mit Knopf „Einräumen“ je Zeile; Tipp auf den Gegenstand öffnet am PC seine Seite, am Kiosk ein Info-Fenster; „Einräumen“ auf der Scan-Karte |
| Mängel abschließen | ✓ | ✓ | ✓ | n. v. | Mängel sichtbar | Recht `loans.cancel`; was noch vermisst ist, wird als verloren ausgemustert; am Kiosk im Fenster der Buchung (Liste „Mit Mängeln“) |
| Vermisstes „Wieder da“ | ✓ | ✓ | ✓ | n. v. | n. v. | auf der Buchung (Abschnitt „Vermisst“), Hinweis mit Link auf Seite und Scan-Karte des Gegenstands; Recht `loans.issue`; am Kiosk im Fenster der Buchung |
| Kontakte, Fachschaften | ✓ | ✓ | n. v. | n. v. | n. v. | Veranstaltungen seit 18.12.2026 im eigenen Modul (Abschnitt „Veranstaltungen“); Fachschaftsräte und Fachschaften unter Verleih › Fachschaften (seit Phase 6; vorher Verwaltung › Einstellungen › Verleih) |
| Kontakt mit Buchungen löschen (Review Phase 5) | ✓ | ✓ | n. v. | n. v. | zeigt danach den Namen ohne Kontaktdaten | Knopf „Löschen“ auf der Kontaktseite mit Rückfrage (wie viele Buchungen den Namen behalten), Recht `loans.contacts.delete`; ohne Buchungen weiter mit `loans.manage`; nicht bei offener Buchung |
| Buchungen archivieren und zurückholen (Review Phase 5) | ✓ | ✓ | n. v. | n. v. | n. v. | Knopf „Archivieren“ auf der Buchung, Mehrfachauswahl in der Liste, Schalter „Archiv“ in den Filtern, Hinweis mit „Aus dem Archiv holen“; Recht `loans.archive`; Abzeichen „archiviert“ in Kontaktseite, Gegenstand, Veranstaltung, Kalender |
| Leihvertrag und Verleiher einstellen | ✓ | eingeschränkt | n. v. | n. v. | n. v. | langes Textfeld, gedacht für den PC |
| Dashboard-Kachel | ✓ | ✓ | Kacheln | n. v. | n. v. | heute abholen, heute zurück, überfällig; mit `loans.issue` dazu Prüfung, Mängel, nicht eingeräumt; am Kiosk die Kacheln „Ausgabe“, „Rückgabe“ und „Einräumen“ |
| Verleihseite: Link kopieren, QR-Code, sperren, neu ausstellen | ✓ | ✓ | n. v. | n. v. | n. v. | Karte „Verleihseite“ auf der Buchung, `loans.manage`; „Neu ausstellen“ beendet den alten Link und Push an seine Geräte |
| Bestätigen mit Mail an den Entleiher (abwählbar) | ✓ | ✓ | n. v. | n. v. | n. v. | Dialog „Bestätigen“, Haken „Bestätigung per E-Mail senden“ |
| Chat mit dem Entleiher | ✓ | ✓ | – | n. v. | ✓ | Karte „Chat“ auf der Buchung (`loans.manage`), eigene Nachrichten rechts, die von Kolleg:innen links mit Namen, Reiter „Chat“ auf der Verleihseite; Zähler am Menüeintrag „Buchungen“, in der Liste und auf dem Dashboard, Filter „Ungelesene Nachricht“; am Kiosk nicht vorgesehen |
| Verlängerung anfragen / annehmen / ablehnen | annehmen, ablehnen | annehmen, ablehnen | – | n. v. | anfragen | Hinweisbox auf der Buchung; Annehmen prüft die Verfügbarkeit (`ExtendLoan`); nach Rückgabe oder Storno ist eine offene Anfrage „erledigt“ (auf der Verleihseite kein Hinweis mehr) |
| Checkliste zum Abhaken (Stand auf dem Server) | – | – | n. v. | n. v. | ✓ | nur Hilfe für den Entleiher, ab der Ausgabe; Mitglieder sehen den Stand bisher nicht (offen für später) |
| Nachrichten-Protokoll, „Erinnerung senden“ | ✓ | ✓ | n. v. | n. v. | n. v. | Karte „Nachrichten“ auf der Buchung: je Empfänger und Kanal eine Zeile; „Erinnerung senden“ schickt die E-Mail auch, wenn der Entleiher sie abgeschaltet hat (Push nach seinen Einstellungen), das Fenster sagt das; ohne E-Mail-Adresse warnt es, dass nur Push rausgeht (01.12.2026) |
| Benachrichtigungen einstellen, Push einschalten | Profil | Profil | n. v. | n. v. | ✓ | Mitglieder im Profil (E-Mails vorab aus, selbst einschalten), Entleiher auf der Verleihseite (gilt für alle mit dem Link, vorab an); Anleitung je Gerät |
| Telefon und E-Mail anklickbar (`tel:`, `mailto:`) | ✓ | ✓ | n. v. | ✓ (Kontakt-Mail) | ✓ | Komponente `UiContactLink`: Buchung, Kontaktliste und -seite, Verleihseite; die öffentliche Gegenstandsansicht hatte `mailto:` schon |
| Einstellungen der Verleihseite und Nachrichten | ✓ | eingeschränkt | n. v. | n. v. | n. v. | Verwaltung › Einstellungen › Verleih: Link-Dauer, Erinnerungen, Überfällig-Stufen, Abholort, Zusatztexte |

## Veranstaltungen

Seit 18.12.2026 eigenes Modul mit eigenem Menübereich, siehe [EVENTS.md](EVENTS.md). Vorher unter Verleih › Veranstaltungen (`/loans/events`, leitet jetzt um).

| Vorgang | Web PC | Web Handy | Kiosk | Öffentliche Ansicht | Anmerkung für spätere Oberflächen |
|---|---|---|---|---|---|
| Veranstaltungen ansehen (kommende, vergangene) | ✓ | ✓ | n. v. | n. v. | Abzeichen der Module je Zeile („n Buchungen“) |
| Veranstaltung anlegen, ändern, löschen, Orga-Team | ✓ | ✓ | n. v. | n. v. | Fenster `EventForm`; eigene Veranstaltungen mit `events.create`, alle mit `events.manage`; Löschen aus, solange ein Modul etwas daran hängt (Grund am Knopf) |
| Reiter an der Veranstaltung | ✓ | ✓ | n. v. | n. v. | neue Komponente `UiTabs` (Reiter als Links mit eigener Adresse), auch für spätere Seiten mit Reitern |
| Schichtplan anlegen und einstellen (Tage, Zeitfenster, Raster, „Wie letztes Mal“) | ✓ | ✓ | n. v. | n. v. | Fenster `PlanSettingsModal`, Symbol `gear`; „Wie letztes Mal“ als Suchfeld mit Vorschlägen (neuer Kern-Baustein `UiSearchSelect`) |
| Schichten im Tageskalender anlegen, ziehen, Länge ändern, auf anderen Tag ziehen, Rückgängig | ✓ | Liste, Tippen öffnet (kein Ziehen) | n. v. | n. v. | neue Kern-Bausteine `UiTimeGrid` (auch Tastatur und Touch-Langdruck) und `UiDayTabs` (Ablageziel), im Styleguide |
| Schicht bearbeiten, duplizieren, löschen; Springer, Verstärkung | ✓ | ✓ | n. v. | n. v. | Fenster `ShiftModal` |
| Mehrere Schichten hintereinander anlegen | ✓ | ✓ | n. v. | n. v. | Fenster `ShiftSeriesModal` mit Vorschau |
| Spalte umbenennen, Reihenfolge der Spalten | ✓ | – | n. v. | n. v. | Stift und Pfeile im Spaltenkopf; am Handy gibt es keine Spalten |
| Schichtplan als PDF | ✓ | ✓ | n. v. | n. v. | je Tag A4 quer |
| Anmeldelink: entsperren, sperren, neu ausstellen, Anmeldeschluss, Begrüßung, Mitschichtler zeigen, QR-Code, Aushang (PDF) | ✓ | ✓ | n. v. | n. v. | Reiter „Helfende“; neuer Kern-Baustein `UiShareLinkCard` (ersetzt auch die Karte „Verleihseite“ der Buchung) |
| Helfende ansehen und suchen, nachtragen, bearbeiten, löschen (auch mehrere), neuer persönlicher Link, Link kopieren, Link per Mail schicken, Angaben öffnen | ✓ | ✓ | n. v. | n. v. | Reiter „Helfende“; Namen nur mit Recht am Schichtplan |
| Einteilen: Auslosen (Höchstzahl je Tag, Verstärkung zuletzt, Losnummer), von Hand einteilen und austragen, offene Plätze mit Grund, „Zu prüfen“ | ✓ | ✓ (Liste mit Namen, Tippen öffnet) | n. v. | n. v. | Umschalter „Schichten“/„Einteilen“ (`UiSegmented`) im Reiter „Schichtplan“; Fenster `AssignShiftModal`, `DrawModal` (`dice`); `UiSelect` kann jetzt Gruppen (`groups`, auch gesperrte Einträge) |
| Schichtplan veröffentlichen und zurückziehen (Mail mit Kalenderdatei) | ✓ | ✓ | n. v. | n. v. | Symbole `globe`, `rotate-left`; Rückfrage nennt die Zahl der Mails |
| Einstellungen der Veranstaltungen (Fachbereiche, Begrüßung, Höchstzahl, Löschfrist) | ✓ | ✓ | n. v. | n. v. | Verwaltung › Einstellungen › Veranstaltungen |
| Für Schichten anmelden: Name, E-Mail, Fachbereich, Einwilligung | n. v. | n. v. | n. v. | ✓ | `/schichten/{plan}/{token}`, Handy zuerst; „Weiter als …?“ im selben Browser |
| Eigene Zeiten markieren, Wünsche je Schicht, Zusammenfassung, abmelden | n. v. | n. v. | n. v. | ✓ | persönlicher Link `/schichten/ich/…`; neuer Kern-Baustein `UiSlotPicker`; `UiSegmented` kann jetzt Farben je Option |
| Eigene Schichten ansehen (Mitschichtler, Verstärkung, geänderte Uhrzeit), „In meinen Kalender“ (.ics) | n. v. | n. v. | n. v. | ✓ | persönlicher Link, Schritt „Fertig“, sobald veröffentlicht; Symbol `calendar-plus` |
| Reiter „Material“: Buchungen, Materialliste, „Buchung dazu“, vorgeschlagene ausleihende Person | ✓ | ✓ | n. v. | n. v. | Modul Verleih; „Buchung dazu“ übernimmt Zeitraum, ausleihende Person und das verantwortliche Mitglied (für Eigenbedarf) |

## Öffentliche Seite

Seit Phase 6, Modul `catalog`, siehe [CATALOG.md](CATALOG.md). Spalte „Gast“ = öffentliche Seite ohne Anmeldung (Handy zuerst).

| Vorgang | Web PC | Web Handy | Kiosk | Gast | Anmerkung |
|---|---|---|---|---|---|
| Startseite mit Portalen, Anmelden, Webseite | n. v. | n. v. | n. v. | ✓ | `/` für Gäste; Angemeldete kommen zum Dashboard |
| Passwort des Verleihs für Fachschaftsräte | n. v. | n. v. | n. v. | ✓ | gilt im Browser bis zu 24 Stunden |
| Katalog: Suche, Zeitraum, Kategorien, „x von y frei“, „+“ | n. v. | n. v. | n. v. | ✓ | Raster 2 bis 4 Spalten, Warenkorb rechts (ab `lg`) mit Vorschaubild, Menge, Inhalt gewählter Boxen (nur „Inhalt öffentlich“) und Hinweisen, am Handy Leiste unten mit Fenster; Auswahl im Browser, geprüft über `/auswahl` |
| Eintrag: Fotos, Beschreibung, Inhalt der Box mit Boxen darin, freie Zeiten je Woche | n. v. | n. v. | n. v. | ✓ | Balken je Tag mit Zeiten als Text; Warenkorb rechts wie im Katalog |
| Aus einer Box einzelne Teile wählen | n. v. | n. v. | n. v. | ✓ | nur Boxen mit „Inhalt öffentlich“; „Ganze Box“ oder „Einzelne Teile“ (Häkchen, Anzahl bei Mengenartikeln); Bestandteile gehen immer komplett mit; im Warenkorb stehen Teile einer gewählten Box eingerückt unter ihr; eine Zeile kommt zu dem dazu, was gewählte Boxen und Teile mitbringen, mit „Insgesamt …“ und Aufteilung; eine Box, in der nur der gewählte Mengenartikel liegt, wird ganz genommen, wenn insgesamt genug gewählt ist |
| Anfrage senden, bestätigen, Stand ansehen, Mail erneut senden | n. v. | n. v. | n. v. | ✓ | Zwei Schritte wie im Shop: Warenkorb (Zeitraum, Positionen, Freitext), dann Angaben mit Übersicht und Senden; Link der Mail führt nach der Bestätigung der Buchung zur Verleihseite |
| Anfragen sehen, annehmen (Entwurf), ablehnen | ✓ | ✓ | – | n. v. | Verleih › Anfragen mit Abzeichen; je Position Hinweise, was mit einer Box kommt oder fehlt; Annehmen braucht `loans.manage`; die Buchung zeigt „Aus Anfrage …“ mit Link; am Kiosk nicht geplant |
| Einstellungen der öffentlichen Seite (Portale, Passwort, Text, Löschfrist) | ✓ | ✓ | n. v. | n. v. | Verwaltung › Einstellungen › Öffentliche Seite |
| Portale ein- und ausschalten, Stand sehen, zum Portal gehen | ✓ | ✓ | – | n. v. | Kachel im Dashboard (Stand und Link zum Portal für alle, Schalter mit `catalog.manage`); Angemeldete ohne FSR-Passwort |
| Gegenstand im Verleih zeigen (öffentlich, für FSR) | ✓ | ✓ | – | n. v. | Formular und „Erfassen“, je Portal Status „Online/Offline“ mit „Einschalten/Ausschalten“ auf der Seite des Gegenstands (mit `inventory.edit`, sonst Anzeige); „Freigabe setzen“ für die Auswahl der Liste; Filter „Freigabe“ |
| Fachschaften und Fachschaftsräte pflegen | ✓ | ✓ | n. v. | n. v. | Verleih › Fachschaften; Kontakt mit Fachschaft im Kontaktformular |
| Webseite der Organisation | ✓ | ✓ | n. v. | n. v. | Verwaltung › Einstellungen › Allgemein; Knopf „Zur Webseite“ der Startseite |

## Kiosk

Seit Phase 4, siehe [KIOSK.md](KIOSK.md).

| Vorgang | Web PC | Web Handy | Kiosk | Anmerkung |
|---|---|---|---|---|
| Tablet koppeln, Plattform wählen, Gerät sperren | ✓ | ✓ | n. v. | Verwaltung › Einstellungen › Kiosk-Geräte, Recht `kiosk.devices.manage`; Koppeln beendet eine normale Anmeldung im Browser des Tablets |
| Sitzung einstellen (Sperrzeit, Sperre nach Vorgang) | ✓ | ✓ | n. v. | Karte „Sitzung“ auf derselben Seite |
| Entsperren mit PIN | n. v. | n. v. | ✓ | PIN im eigenen Profil |
| Restzeit, „Verlängern“, „Sperren“, „Zurück“, „Startseite“ | n. v. | n. v. | ✓ | Kopfzeile des Kiosks; die letzten 20 Sekunden rot |
| Fenster einer Buchung (Positionen mit Mängeln, „Wieder da“, Mängel abschließen, Rückgabe/Prüfung) | n. v. | n. v. | ✓ | in „Mit Mängeln“ (Rückgabe-Liste), „Prüfung offen“ und „Mängel offen“; am PC die Seite der Buchung |
| Startseite „Was möchtest du tun?“ mit Kacheln je Aufgabe | n. v. | n. v. | ✓ | nach Bereich gruppiert, je Kachel ein Satz und wie viel zu tun ist |
| Als Web-App im Vollbild | ✓ | ✓ | ✓ | eigenes Manifest `/kiosk/manifest.webmanifest`; Hinweis je Plattform auf dem Sperrbildschirm |

## Benachrichtigungen (Kern)

Seit Phase 5, siehe [NOTIFICATIONS.md](NOTIFICATIONS.md).

| Vorgang | Web PC | Web Handy | Kiosk | Anmerkung |
|---|---|---|---|---|
| Benachrichtigungen je Ereignis und Kanal, Geräte mit Push, Testbenachrichtigung | ✓ | ✓ | n. v. | Karte „Benachrichtigungen“ im Profil; Push-Spalte nur mit VAPID-Schlüsseln |
| Warteschlange (fehlgeschlagene Aufträge erneut versuchen), Push-Zustand | ✓ | ✓ | n. v. | Verwaltung › Einstellungen › Benachrichtigungen (vorher „E-Mail“) |
| Zentrale Telefonnummer der Organisation | ✓ | ✓ | n. v. | Verwaltung › Einstellungen › Allgemein |

## Demo-Daten

| Vorgang | Web PC | Web Handy | Kiosk | Anmerkung |
|---|---|---|---|---|
| Testetiketten-Blatt herunterladen | ✓ | ✓ | n. v. | nur mit Demo-Daten, Verwaltung › Einstellungen › Etiketten und „Etiketten auf Vorrat“; siehe [DEMO.md](DEMO.md) |

## Menü

Seit Phase 1 kann ein Bereich des Menüs aufklappbare Gruppen haben (`Navigation::addGroup`, siehe [MODULES.md](MODULES.md)). Selten genutzte Seiten liegen in **Verwaltung › Einstellungen**. Der Kiosk nutzt das Menü nicht, er hat eigene Kacheln (`Navigation::addKioskTile`, Route `kiosk.…`). Die Seite Kiosk-Geräte liegt seit Phase 4 unter Verwaltung › Einstellungen und kommt vom Modul.
