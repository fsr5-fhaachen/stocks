# Etiketten und Scan

Jeder Gegenstand, jede Box und jeder Standort bekommt ein Etikett mit einem Code. Stocks erzeugt das Etikett aus einer selbst gestalteten Vorlage und gibt es auf einem Niimbot-Etikettendrucker oder einem normalen Drucker aus. Der Code führt über einen Kurzlink zurück: angemeldet auf die Seite in Stocks, sonst auf eine öffentliche Ansicht. Etiketten gehören zum Kern, wie das Inventar.

## Inhalt

- [Kurzlink und Code](#kurzlink-und-code)
- [Öffentliche Ansicht](#öffentliche-ansicht)
- [Vorlagen](#vorlagen)
- [Variablen](#variablen)
- [Editor und Zeichnen](#editor-und-zeichnen)
- [Drucken](#drucken)
- [Drucker und Treiber](#drucker-und-treiber)
- [Etiketten auf Vorrat](#etiketten-auf-vorrat)
- [Scannen](#scannen)
- [Box-Inhaltsliste als PDF](#box-inhaltsliste-als-pdf)
- [Web-App](#web-app)
- [Rechte](#rechte)
- [Code](#code)

## Kurzlink und Code

Der Code auf jedem Etikett ist ein Kurzlink, z. B. `https://stocks.example/s/FSR5-004218` oder `https://stocks.example/s/EU-014-R03.4`. Jede Handykamera und jeder 2D-Handscanner liest ihn.

| Wer öffnet `/s/{code}` | Ergebnis |
|---|---|
| angemeldet mit `inventory.view` | Weiterleitung auf Gegenstand, Box oder Standort |
| angemeldet mit `inventory.edit`, reservierte Nummer | Formular „Gegenstand anlegen“ mit dieser Nummer |
| ohne Anmeldung | [öffentliche Ansicht](#öffentliche-ansicht) |
| unbekannter Code | Hinweis, bei vertippter Nummer mit der Prüfziffer-Meldung; mit `inventory.edit` dazu „Gegenstand anlegen“ |

Ein zurückgebuchter Teil ist ausgemustert; sein altes Etikett öffnet angemeldet die Seite des Teils mit dem Verweis auf den Ursprung.

**Code-Art je Vorlage:** QR-Code (Vorgabe, jede Handykamera öffnet ihn) oder Data Matrix (kleiner, die iPhone-Kamera-App liest ihn nicht; Handscanner und der Scan in Stocks schon). Beide tragen denselben Kurzlink.

**Scan in Stocks:** `App\Support\Labels\ShortLink::codeOf()` macht aus `…/s/FSR5-004218` die Eingabe `FSR5-004218`, egal unter welcher Adresse. `CodeLookup` nutzt das überall (Umlagern, Scannen, Suche), so funktionieren alte Etiketten auch nach einem Umzug der Instanz.

**Adresse auf Etiketten:** Einstellung `labels.base_url` (Verwaltung › Einstellungen › Allgemein, Abschnitt „Etiketten“), leer bedeutet `APP_URL`. Ändert sich die Adresse, öffnet die Handykamera alte Etiketten nicht mehr. Deshalb fragt die Druckvorschau einmal nach, ob die Adresse stimmt (`labels.base_url_confirmed`), und erneut, wenn sie sich ändert.

**Rate Limit:** `throttle:short-links`, ohne Anmeldung 30 Aufrufe je Minute und IP, angemeldet 120 je Minute und Konto (`AppServiceProvider`). Die Seiten tragen `X-Robots-Tag: noindex` und ein `robots`-Meta-Tag.

## Öffentliche Ansicht

`Public/Show` mit `PublicLayout` (Marke oben, kein Menü). Standort, Entleiher und Verlauf bleiben verborgen.

| Gescannt | Sichtbar |
|---|---|
| Einzelstück, Mengenartikel | Name, Nummer, erstes Foto, „Eigentum von {Organisation}“, Kontaktadresse (`legal.contact_email`) als Mail-Link |
| Box mit „Inhalt öffentlich“ (`items.public_contents`) | dazu die Inhaltsliste mit Mengen und Fotos, Boxen in Boxen eingerückt, jede Zeile zum Abhaken |
| Box ohne Freigabe | wie ein Einzelstück |
| Standort | Kennziffer und „Lagerplatz von {Organisation}“ |
| ausgemustert | Name, Nummer, „Nicht mehr im Bestand“ |
| reservierte Nummer | Nummer und „Eigentum von {Organisation}“ |

Abgehakt wird nur im Browser (`localStorage`, Schlüssel `stocks.checklist.<Nummer>`), in Stocks ändert sich nichts. Steckt die Box in einer bestätigten oder ausgegebenen Buchung, zeigt das Modul Verleih darunter das Feld „Pack-PIN“; mit der PIN wird die Kontrolle mit Namen und den Haken gespeichert (siehe [LOANS.md](LOANS.md#pack-pin)). Fotos laufen über signierte Links (`/s-photos/{id}`, eine Stunde gültig), damit niemand Fotos über fortlaufende Ids abruft. „Anmelden“ führt über `/s/{code}?login=1` zur Anmeldung und danach zurück auf die volle Seite.

Die Nummern sind fortlaufend; wer eine errät, sieht Name und Foto. Das Rate Limit bremst das, verhindert es aber nicht (entschieden, siehe Detailplan).

## Vorlagen

Tabelle `label_templates` (`App\Models\LabelTemplate`), verwaltet unter Verwaltung › Einstellungen › Etiketten (`labels.manage`).

| Spalte | Bedeutung |
|---|---|
| `name` | frei |
| `target` | `item`, `box`, `location` oder `reserve` (`App\Enums\LabelTarget`); bestimmt die Variablen |
| `width_mm`, `height_mm` | Größe, frei oder aus den Etikettengrößen der Druckermodelle |
| `elements` | JSON, siehe unten |
| `is_default` | beim Drucken vorausgewählt; je Art genau eine (`makeDefault()`) |

Die Migration legt je Art eine Vorlage in 50 × 30 mm für den B1 an. Vorlagen lassen sich duplizieren und löschen; wird die Standardvorlage gelöscht, wird die älteste andere ihrer Art Standard. Änderungen stehen im Audit.

**Elemente** (`App\Support\Labels\LabelElements`, Typ `LabelElement` in `resources/js/types/labels.d.ts`): Position und Größe in mm ab der oberen linken Ecke, `rotation` 0, 90, 180 oder 270 (gedreht wird um die Mitte des Kastens).

| `type` | Felder | Inhalt |
|---|---|---|
| `text` | `text`, `font_size` (pt), `bold`, `align`, `valign`, `overflow` (`shrink` verkleinert bis 4 pt, `clip` schneidet ab) | Text mit Variablen |
| `code` | `symbology` (`qrcode`, `datamatrix`) | immer der Kurzlink |
| `logo` | – | Druck-Logo der Organisation, ohne eigenes das normale Logo |
| `image` | `path` (`labels/…` auf S3) | freies Bild, hochgeladen im Editor (`POST /labels/images`, PNG/JPG/WebP bis 2 MB, kein SVG) |
| `photo` | – | erstes Foto des Gegenstands; ohne Foto bleibt es weg |
| `line` | `stroke` (mm) | waagerechte Linie durch die Mitte des Kastens; gedreht senkrecht |
| `rect` | `stroke` (mm) | Rahmen entlang des Kastens |

Unbekannte Schlüssel entfernt `LabelElements::clean()` beim Speichern. Bilder werden beim Löschen einer Vorlage nicht gelöscht, weil Kopien dasselbe Bild nutzen können.

## Variablen

Variablen stehen in Texten in geschweiften Klammern. Die Werte liefert der Server (`App\Support\Labels\LabelData`), das Frontend setzt sie nur ein (`fillVariables`). Unbekannte Variablen bleiben stehen.

| Variable | Gegenstand, Box | Standort | Vorrat |
|---|---|---|---|
| `{name}` | Name | Name | – |
| `{number}`, `{code}` | Artikelnummer | Kennziffer | Nummer |
| `{category}` | Kategorie mit Oberkategorie | – | – |
| `{quantity}` | Menge mit Einheit, bei Einzelstücken „1“ | – | – |
| `{home}` | Stammplatz | – | – |
| `{location}` | aktueller Ort | übergeordneter Standort | – |
| `{description}` | Beschreibung | Beschreibung | – |
| `{condition}` | Zustand | – | – |
| `{hint}` | Hinweis fürs Etikett | – | – |
| `{count}` | Zahl der Gegenstände in der Box (nur Box) | – | – |
| `{owner}`, `{contact}`, `{date}`, `{url}` | Organisation, Kontaktadresse, Druckdatum, Kurzlink in Klarschrift | ebenso | ebenso |

**Hinweis fürs Etikett:** Spalte `items.label_hint` (bis 100 Zeichen), im Formular des Gegenstands. Ein Text-Element mit `{hint}` bleibt weg, wenn der Hinweis leer ist. Ein Warnzeichen legt man als freies Bild in die Vorlage. In der Druckvorschau lässt sich der Hinweis nur für diesen Druck ändern.

## Editor und Zeichnen

`resources/js/labels/render.ts` zeichnet ein Etikett auf ein Canvas in jeder Auflösung: im Editor vergrößert, beim Druck in den Punkten des Druckers. So ist die Vorschau genau das Druckbild. Die Schrift ist Inter (mitgeliefert), Codes kommen aus `bwip-js` und werden auf ganze Pixel gerundet, damit sie auf dem Thermodrucker scharf bleiben.

Der Editor (`LabelsEditor`, `resources/js/components/labels/Editor.vue`) dient für Vorlagen (`Labels/Editor`) und für die Druckvorschau (`Labels/Print`):

- Elemente hinzufügen, mit Maus oder Finger verschieben (Raster 0,5 mm), an den Ecken in der Größe ziehen.
- Pfeiltasten rücken um 1 mm, mit Umschalt um 0,1 mm; Entf löscht, Esc hebt die Auswahl auf.
- Rechts die Eigenschaften: Position und Größe als Zahlen, Text mit Variablen-Knöpfen, Schriftgröße, fett, Ausrichtung, „Drehen“, Kopie, Entfernen.
- Ein Beispiel aus dem Inventar füllt die Variablen; genommen wird der Gegenstand, die Box und der Standort mit dem längsten Namen, in einem leeren Inventar erfundene Daten.
- „Vorschau und Testdruck für“ einen Niimbot zeigt das Etikett in Schwarz-Weiß in den Punkten des Druckers und schraffiert den Rand, den der Druckkopf nicht erreicht.
- **Testdruck** (seit Review Phase 5, Karte unter der Vorlage): druckt die Vorlage, wie sie gerade in der Vorschau steht (auch ungespeichert), auf dem gewählten Drucker: Papier über den Druckdialog, Niimbot direkt per Bluetooth/USB oder als Bild für die Niimbot-App. Die Daten sind immer erfunden (`TemplateController::testSamples()`): Code und Nummer `TEST`, ein langer Name; der Code führt auf `…/s/TEST`, also auf keinen Gegenstand. Nichts wird als gedruckt vermerkt, keine Nummer reserviert. Die Druckwege teilen sich Druckseite und Editor (`resources/js/composables/useLabelPrinting.ts`).

**Warnungen:** Element ragt über den Rand; Element liegt außerhalb der Druckbreite des Niimbot (der B1 druckt 48 mm in der Mitte eines 50 mm breiten Etiketts); Code-Punkte kleiner als 0,4 mm; Text passt nicht und wird abgeschnitten.

**Schwarz-Weiß:** Für Niimbot-Drucker wird hart umgerechnet (`toMonochrome`, Schwelle 50 %). Fotos sind darauf nur grob erkennbar, auf Papier gut.

## Drucken

Gedruckt wird immer über die Vorschau `GET /labels/print` (`labels.print`) mit diesen Parametern, kombinierbar:

| Parameter | Etiketten |
|---|---|
| `items=1,2,3` | Gegenstände und Boxen (Auswahl in der Liste, „Etikett drucken“ am Gegenstand) |
| `box=5` | ganzer Inhalt der Box, Boxen in Boxen eingeschlossen („Etiketten für den Inhalt“) |
| `locations=7` | Standorte („Etikett drucken“ am Standort) |
| `below=7` | alle Lagerplätze und Fächer unter dem Standort |
| `reserved=10,11` | Etiketten auf Vorrat |

Höchstens 500 Etiketten je Druck. Bei mehreren Etiketten wählt man „Alle drucken“ oder „Einzeln“: Dann zeigt eine Liste alle Etiketten zum Ankreuzen, gedruckt (und als gedruckt vermerkt) werden nur die angekreuzten; ein Tipp auf eine Zeile zeigt das Etikett in der Vorschau. Jede Zeile hat ihre eigene Anzahl (1 bis 100, z. B. Box 1×, Kabel 3×); sie zu ändern kreuzt die Zeile an, und unter der Liste steht die Summe. Das gemeinsame Feld „Anzahl je Etikett“ gilt dann nicht und ist ausgeblendet. Die Anzahl gilt für Papier (auch A4-Bogen und PDF) und den Niimbot-Direktdruck; das Bild für die Niimbot-App bleibt ein Bild je Etikett, die Anzahl stellt man in der App ein. Jede Art druckt mit ihrer Vorlage (vorausgewählt die Standardvorlage), Anpassungen gelten für den ganzen Stapel; „Als Vorlage speichern“ übernimmt sie (`labels.manage`). Durch einen Stapel blättert man mit den Pfeilen. Der zuletzt benutzte Drucker liegt im Browser (`localStorage.labelPrinter`), weil ein Bluetooth-Drucker zu einem Gerät gehört.

Nach dem Druck setzt `POST /labels/printed` `items.label_printed_at` bzw. `locations.label_printed_at` (als Abfrage, ohne Audit und ohne `updated_at`). Ein heruntergeladenes Bild zählt auf der Druckseite als Druck. Beim [Erfassen](INVENTORY.md#erfassen) nicht: Dort zählen nur der Direktdruck (bei Abbruch nur die gedruckten Etiketten) und das Häkchen „Etikett wurde aufgeklebt“; `useLabelPrinting` gibt dafür nach dem Direktdruck die Zahl der gedruckten Etiketten an `afterPrint` weiter. Die Gegenstandsliste und die Standortliste haben den Filter „Etikett“ (fehlt, gedruckt, bewusst ohne); die Seite eines Gegenstands zeigt das Datum und bietet „Etikett drucken“ und „Kein Etikett nötig“ an, solange nie gedruckt wurde.

**Kein Etikett nötig** (seit 27.11.2026): Gegenstände, Boxen und Standorte lassen sich als bewusst ohne Etikett markieren (Spalte `no_label`, Häkchen im Formular, im Standort-Dialog und im Erfassen; am Gegenstand auch im Hinweis, Recht `inventory.edit`). Der Stand eines Etiketts ist `App\Enums\LabelStatus`: `missing` (fehlt), `printed`, `none` (bewusst ohne; gewinnt gegen „gedruckt“). Sammeldrucke über `box=` und `below=` lassen markierte weg, über `items=`/`locations=` ausdrücklich gewählte werden gedruckt. `POST /labels/printed` nimmt die Markierung wieder weg, wer druckt, hat ja ein Etikett. Gedacht für Kabel, Kleinkram, Fächer ohne Platz für ein Etikett. Nach dem Teilen eines Mengenartikels bietet die Erfolgsmeldung „Etikett drucken“ für den neuen Teil an (Flash `label`).

## Drucker und Treiber

Verwaltung › Einstellungen › Drucker (`labels.manage`). Tabelle `printers` mit `driver` (`App\Enums\PrinterDriver`) und `settings` (JSON, je Treiber, Vorgaben in `Printer::DEFAULT_SETTINGS`).

| Treiber | Druckt über | Einstellungen |
|---|---|---|
| `paper` | Druckdialog des Browsers, jeder Drucker | `page`: `single` (ein Etikett je Seite in Etikettengröße, für Etikettendrucker am PC) oder `sheet` (A4 mit `columns`, `rows`, `margin_top`, `margin_left`, `gap_x`, `gap_y` in mm) |
| `niimbot` | direkt per Bluetooth oder USB mit `@mmote/niimbluelib` (Bluetooth in Chrome und Edge am PC, Mac und Android und im Browser Bluefy auf iPhone und iPad: dort zeigen Druckseite und Testdruck einen Hinweis mit Link zum App Store, nicht am Kiosk; USB bzw. seriell in Chrome und Edge, seit 26.11.2026 bestätigt auch in Firefox über HTTPS); sonst PNG für die Niimbot-App | Modell, `density` 1–5, `offset_x`, `offset_y` (mm), `rotation`; Versatz und Drehung gelten nur für den Direktdruck, das Bild für die Niimbot-App bleibt aufrecht und mittig (seit 27.11.2026) |

Papier rendert mit 12 Punkten je mm (etwa 300 dpi) in einen eigenen Container `#stocks-print` der Seite; ein Stylesheet mit `@page` blendet beim Drucken alles andere aus, dann `window.print()` (seit v0.1.1; vorher ein unsichtbares iframe, das Safari auf iOS und manche Android-Browser ignorierten: sie druckten die ganze Seite). In der Home-Bildschirm-App und in Bluefy auf iPhone und iPad gibt es keinen Druckdialog (`window.print()` tut dort nichts; Bluefy lädt auch nichts herunter), siehe `usesFileViewer()`. Das Bild für die Niimbot-App kommt dort als PNG-Dateien in die Vorschau (`imageFiles()`), deren Teilen-Knopf sie zusammen weitergibt. Für Papier gilt: dort schreibt `drivers/pdf.ts` die Etiketten in ein PDF (JPEG je Etikett, gleiche Seiten wie beim Druckdialog aus `paperPages()`, ohne Paket), das in der Vorschau `UiFileViewer` aufgeht und über deren Teilen-Knopf gedruckt wird (seit v0.2.0). Der Container bleibt am Bildschirm unsichtbar und verschwindet beim nächsten Tippen oder Tastendruck nach dem Druck (iOS meldet `afterprint`, bevor es die Seite übernommen hat). **Geräteauswahl Bluetooth (seit v0.2.0):** Stocks öffnet die Auswahl selbst (`drivers/niimbot.ts`, `connect()`) und übergibt das Gerät an NiimBlueLib (`connect({ authorizedDevice })`). Gefiltert wird nur nach dem Namensanfang: dem Modell des Druckers in Stocks (B1 → `B1`), bei unbekanntem Modell den Anfangsbuchstaben aller Modelle der Bibliothek; der Niimbot-Dienst `e7810a71-…` steht in `optionalServices`. Grund: Der B1 kündigt seinen Dienst vor dem Verbinden nicht an (nur den Namen `B1-…`), und die Auswahl von NiimBlueLib mischt etwa 20 Namensfilter mit einem Dienstfilter, womit Bluefy auf dem iPhone gar kein Gerät anzeigt (getestet 26.11.2026). Der B1 hat zwei Bluetooth-Teile: Bluetooth LE (`B1-…`, für Webseiten) und klassisches Bluetooth (unter Windows „Drucker“ bzw. als COM-Port „Slave“, nutzbar über den seriellen Weg, am iPhone für Webseiten nicht erreichbar). Der Niimbot-Treiber rechnet in den Punkten des Modells (B1: 203 dpi, 50 × 30 mm → 400 × 240 Punkte), dreht und verschiebt nach den Einstellungen und schneidet beim Direktdruck auf die Druckkopfbreite zu (B1: 384 Punkte). Das PNG für die Niimbot-App behält die volle Etikettengröße. Mehrere Bilder kommen als ZIP (`resources/js/labels/zip.ts`, ohne Paket). Ein Stapel druckt nacheinander mit Fortschritt und „Abbrechen“ (wirkt vor dem nächsten Etikett).

**Druckermodelle** (`printer_models`) sind eine eigene Liste, damit neue Niimbot-Modelle ohne Programmieren dazukommen: Name, Auflösung, Druckbreite, Drucktyp von NiimBlueLib (`B1`, `D110`, `B21V1`, …) und Etikettengrößen. Ein Modell, das Drucker nutzen, lässt sich nicht löschen. Mitgeliefert: B1 mit 50 × 30 mm, dazu die Drucker „Niimbot B1“ und „Normaler Drucker“.

**Neuer Treiber** (z. B. Brother, Zebra): Fall in `PrinterDriver`, Vorgaben in `Printer::DEFAULT_SETTINGS`, Prüfregeln in `PrinterController::validated()`, Felder in `Labels/Printers.vue` und eine Ausgabe in `resources/js/labels/drivers/`.

NiimBlueLib ist inoffiziell und im Alpha-Stand. Der Direktdruck muss mit dem echten B1 getestet werden; der Bild-Export ist der sichere Weg.

## Etiketten auf Vorrat

Verwaltung › Einstellungen › Etiketten auf Vorrat (`labels.print`): Anzahl wählen (höchstens 200), Stocks reserviert so viele Nummern (`App\Actions\Labels\ReserveNumbers`, Tabelle `reserved_numbers`) und öffnet die Vorschau mit der Vorlage „Vorrat“. Die Nummern kommen aus demselben Zähler wie alle Artikelnummern.

Wer eine reservierte Nummer scannt und `inventory.edit` hat, landet in „Gegenstand anlegen“ mit genau dieser Nummer (`/inventory/items/create?number=…`, Feld `reserved_number`). `CreateItem` sperrt die Reservierung in der Transaktion und markiert sie als benutzt (`used_at`), eine Nummer geht also nur einmal. Offene Reservierungen lassen sich erneut drucken oder freigeben (`released_at`); freigegebene Nummern werden nie neu vergeben, damit kein altes Etikett auf einen fremden Gegenstand zeigt.

## Scannen

**Kamera:** `InventoryCameraScanner` mit dem Paket `barcode-detector` (ZXing als WebAssembly, liest QR-Code und Data Matrix, auch auf dem iPhone). Die `.wasm`-Datei gehört zum Build; ohne die Einstellung in `createDetector()` lüde das Paket sie von jsDelivr. Unter dem Bild liegt eine Leiste wie die untere Navigation: in der Mitte groß **Scannen** (liest das Quadrat sofort, auch mit Automatisch und auch denselben Code noch einmal), links in einem eigenen Kasten Automatisch und Licht, rechts Wechseln, Einträge der Seite über den Slot `actions` (auf „Scannen“: Kamera groß) und Aus; Licht und Wechseln nur, wo das Gerät es kann. Nichts liegt auf dem Bild außer dem Quadrat. Gelesen wird nur der Bildausschnitt im Quadrat (`insideFrame()` rechnet ihn aus der `object-cover`-Darstellung zurück), Codes daneben zählen nicht. Mit dem Schalter **Automatisch** liest die Kamera laufend; ausgeschaltet liest ein Tippen aufs Bild oder auf „Scannen“ das Quadrat einmal (mehrere Bilder, gut eine Sekunde), sonst erscheint „Kein Code im Quadrat“. Die Wahl bleibt je Gerät (`localStorage.scanAuto`). Automatisch löst derselbe Code erst nach 2,5 Sekunden Pause wieder aus, per Tippen sofort; jeder Treffer piept und vibriert. Die Kamera braucht HTTPS (lokal geht `localhost`); verweigert der Browser sie, erklärt die Komponente, wie man sie freigibt.

**Handscanner:** wie bisher über Eingabefelder. Auf `/inventory/scan` nimmt `useScannerInput` den Scanner auch ohne angeklicktes Feld an (Tasten bis Enter, eine Pause über eine Sekunde beginnt neu).

**Seite „Scannen“** (`/inventory/scan`, `inventory.view`): Kamera, am PC die Karte daneben. Am Handy füllt die Kamera den Bildschirm und wird bei einem Treffer oben kleiner, die Karte steht darunter; „Kamera groß“ blendet sie aus. Die Daten kommen aus `GET /inventory/lookup`.

| Gescannt | Aktionen (je nach Recht) |
|---|---|
| Gegenstand | Umlagern (der nächste Scan ist das Ziel; Umschalter „Ort / Stammplatz / Beides“ mit `inventory.edit`), Verbraucht, Zustand, Etikett, Öffnen; bei Mengenartikeln der Bestand je Stelle und „Von“ fürs Umlagern |
| Box | dasselbe, „Inhalt“ öffnet die Seite der Box |
| Standort | Hierher umlagern (jeder folgende Gegenstand wird dorthin gebucht, bis man beendet; mit dem Umschalter auch als Stammplatz oder nur als Stammplatz), Etikett, Öffnen |
| reservierte Nummer | Gegenstand anlegen |

Die Dialoge für Verbraucht und Zustand sind dieselben Komponenten wie auf der Seite des Gegenstands (`InventoryConsumeModal`, `InventoryConditionModal`). Die Kamera startet beim nächsten Besuch von selbst, wenn sie zuletzt an war (`localStorage.scanCamera`).

Die Seite „Umlagern“ hat einen Kamera-Knopf; der erste Scan wählt den Gegenstand, der zweite das Ziel.

Untere Leiste am Handy: Dashboard, Gegenstände, Scannen, Mehr („Umlagern“ liegt unter „Mehr“). Am PC steht „Scannen“ als Knopf oben in der Seitenleiste.

## Box-Inhaltsliste als PDF

„Inhaltsliste (PDF)“ auf der Seite einer Box öffnet einen Dialog; mit „Vorschaubilder mitdrucken“ kommt das Vorschaubild der Box über die Tabelle und das jedes Gegenstands klein in seine Zeile (`GET /inventory/items/{id}/contents.pdf?photos=1`, `inventory.view`). Erzeugt wird sie mit dompdf (`resources/views/pdf/box-contents.blade.php`).

Oben stehen Druck-Logo, Name der Organisation, Box, Datum, Anzahl und der QR-Code des Kurzlinks mit „Scannen: Inhaltsliste digital öffnen und abhaken“.

Mit **„Als Brief (DIN 5008)“** (`letter=1`) wird die erste Seite ein Geschäftsbrief nach DIN 5008, Form B, passend für einen Fensterumschlag DIN lang. Im Dialog gibt man dazu die Anschrift des Empfängers ein (`recipient`, Zeilen durch Zeilenumbrüche getrennt); bleibt sie leer, steht dort die eigene Anschrift.

- Briefkopf oben links: Druck-Logo, Name der Organisation und Kontaktadresse. Die Anschrift (`organization.address`) steht nur einmal, im Anschriftfeld.
- Anschriftfeld (20 mm von links, 45 mm von oben, 85 × 45 mm): Rücksendezeile mit der Anschrift der Organisation, leere Vermerkzone und die Anschrift des Empfängers. Der Text im Anschriftfeld beginnt wie der Rest der Seite bei 25 mm. Die Rücksendezeile wird gemessen: Passt sie nicht in 80 mm, wird die Schrift kleiner (bis 5 pt), dann bleiben nur Name, Straße und Ort. Die Anschrift bekommt eine Schriftgröße, bei der keine Zeile umbricht (10 bis 6 pt).
- Informationsblock ab 125 mm: Name und Nummer der Box, Datum, Anzahl, QR-Code des Kurzlinks mit „Scannen: Inhaltsliste digital öffnen und abhaken“.
- Faltmarken bei 105 und 210 mm, Lochmarke bei 148,5 mm am linken Rand.

Darunter die Tabelle: Abhakkästchen, optional Foto, Name mit Kennzeichen „Box“ und „Verbrauchsmaterial“, Beschreibung und Notiz, Nummer, Menge; Boxen in Boxen eingerückt. Jede Seite hat unten Organisation, Kontakt und die Nummer der Box. Bilder werden mit GD in PNG bzw. JPEG umgerechnet, weil dompdf nicht jedes Format liest (z. B. WebP). Die öffentliche Ansicht bekommt den Knopf nicht.

## Web-App

`/manifest.webmanifest` und `/web-app/icon-{180|192|512}.png` (auch für Gäste, `WebAppController`). Die Symbole entstehen mit GD aus dem Logo (Logo zu 80 % auf Weiß), ohne Logo eine Box auf der Akzentfarbe; sie liegen eine Woche im Cache. Auf dem Handy lässt sich Stocks zum Startbildschirm hinzufügen und läuft im Vollbild (`display: fullscreen`). Einen Betrieb ohne Netz gibt es nicht. Damit Android „App installieren“ anbietet, registriert jede Seite den Service Worker `/sw.js` (Seitenaufrufe aus dem Netz, ohne Netz ein kurzer Hinweis).

## Rechte

| Recht | Erlaubt | FSR-Mitglied | Vorstand |
|---|---|---|---|
| `labels.print` | Etiketten drucken, Sammeldruck, Etiketten auf Vorrat | ja | ja |
| `labels.manage` | Vorlagen, Bilder, Drucker und Druckermodelle verwalten; „Als Vorlage speichern“ | – | – (nur Admin) |

Scannen braucht `inventory.view`, die Aktionen die Rechte des Inventars. Einen Gegenstand aus einer reservierten Nummer anlegen darf, wer `inventory.edit` hat. Bestehende Instanzen: Admin bekommt die Rechte mit `stocks:sync`, den übrigen Rollen gibt man sie in der Rollenverwaltung.

## Code

| Ort | Inhalt |
|---|---|
| `app/Models` | `LabelTemplate`, `Printer`, `PrinterModel`, `ReservedNumber` |
| `app/Enums` | `LabelTarget` (mit Variablen je Art), `PrinterDriver` |
| `app/Support/Labels` | `ShortLink`, `LabelData` (Werte der Variablen), `LabelElements` (Prüfregeln) |
| `app/Actions/Labels/ReserveNumbers.php` | Nummern reservieren |
| `app/Http/Controllers/Labels` | Vorlagen, Drucker, Modelle, Vorschau, Vorrat |
| `app/Http/Controllers/ShortLinkController.php` | Kurzlink und öffentliche Ansicht |
| `app/Http/Controllers/Inventory/ScanController.php`, `ContentsPdfController.php` | Scan-Seite, Box-PDF |
| `app/Http/Controllers/WebAppController.php` | Manifest und Symbole |
| `resources/js/labels` | `render.ts` (Zeichnen), `drivers/` (Papier, Niimbot, Bild), `zip.ts` |
| `resources/js/components/labels` | Editor, `Preview` (nur ansehen), Inhaltsliste der öffentlichen Ansicht |
| `resources/js/pages/Labels`, `resources/js/pages/Public` | Seiten |
| `database/migrations/2026_11_11_000000_create_label_tables.php` | Tabellen, Spalten und mitgelieferte Daten |
| `tests/Feature/Labels` | Tests |
