# Entscheidungsprotokoll

Warum Stocks so gebaut ist, wie es gebaut ist. Neue Einträge oben; jeder Eintrag mit Datum, Entscheidung, Grund und verworfener Alternative.

## 2026-12-21 · Schichtplan: Auslosen, Einteilen, Veröffentlichen (Schritt 4)

- **Einteilungen als eigene Tabelle** `shift_assignments` mit `source` (`auto`/`manual`): „Neu auslosen“ ersetzt nur Gelostes, von Hand Eingeteilte bleiben. Welche Plätze Verstärkung sind, folgt aus der Reihenfolge (die ersten `capacity` je Schicht sind benötigt); keine eigene Spalte, die beim Austragen nachgezogen werden müsste. Verworfen: Spalte „ist Verstärkung“, sie wäre nach jedem Austragen falsch.
- **Auslosen als reine Rechnung** (`Support\ShiftAssigner`, ohne Datenbank, Zufall `Random\Engine\Mt19937` mit Losnummer): knappste Schicht zuerst, fairer Anteil vor Wunsch, danach bis zu drei Umsetz-Runden, Verstärkung zuletzt (F20). Die gleiche Losnummer gibt bei gleichen Angaben das gleiche Ergebnis, so lässt sich ein Ergebnis nachvollziehen. 500 Schichten × 300 Personen unter 3 Sekunden (Test). Verworfen: Optimierung über ein lineares Programm, braucht ein Paket und ist für FSR-Pläne unnötig.
- **Höchstens N je Tag** (F17) gilt nur fürs Auslosen; von Hand darüber mit Rückfrage. Überschneidungen sind auch von Hand nie erlaubt (eine Person kann nicht an zwei Orten sein).
- **Warnung von Hand als zweiter Schritt im selben Fenster** statt eines zweiten Fensters über dem ersten: zwei gestapelte Dialoge bringen Fokus und Escape durcheinander.
- **Veröffentlichen schließt den Anmeldelink nicht** (F19); Nachzügler werden beim Speichern der Wünsche eingeteilt, wenn es passt (gleiche Regeln, nur für diese Person), sonst stehen sie unter „Zu prüfen“. Mail 2 genau einmal je Person (`published_mail_at`), keine Änderungsmails (F22); deshalb zeigt die persönliche Seite „Uhrzeit geändert am …“ und die Kalenderdatei trägt `SEQUENCE`.
- **Kalenderdatei selbst geschrieben** (`ShiftCalendar`, RFC 5545: UTC, Escaping, Zeilen falten) statt eines Pakets; als Anhang der Mail und unter `…/kalender.ics` am persönlichen Link.
- **Demo**: Der „Tag der offenen Tür“ ist ausgelost, aber nicht veröffentlicht (Demo schickt keine Mails), damit „Einteilen“ mit offenen Plätzen zu sehen ist.

## 2026-12-20 · Darstellung des Moduls Veranstaltungen in allen Größen

Durchgang durch alle Seiten des Moduls (Handy 390 px, Tablet 820 px, PC 1440 px, hell und dunkel), auf Maurices Hinweis vom 17.12.

- **„Wie letztes Mal“ als Suchfeld mit Vorschlägen** (Maurice 17.12.): Ohne Eingabe stehen Pläne gleichnamiger Veranstaltungen oben, dann die neuesten, zusammen höchstens 8; Tippen sucht serverseitig in allen Plänen mit Schichten (`GET /events/{id}/plan/earlier?q=`, höchstens 20). Neuer Kern-Baustein `UiSearchSelect` (Headless UI Combobox, kein neues Paket); die Liste steht im Fluss der Seite statt schwebend, weil `UiModal` Überstehendes abschneidet. Verworfen: nur die letzten 10 ohne Suche, alte Pläne wären unerreichbar.
- **Zeitfenster je Tag als eigene Zeile**: Tag und „Ende am Folgetag“ oben, Von und Bis nebeneinander darunter. Vorher verschob die Checkbox unter „Bis“ die Felder gegeneinander, auf dem Handy ragte „Bis“ aus dem Fenster.
- **Knöpfe der Helfenden unter Name und Angaben**: Neben sechs Knöpfen blieb für den Namen auf Tablet und PC nur eine schmale Spalte.
- **Kalender**: Spaltenkopf mit Namen über die volle Breite, Ort und Knöpfe in der zweiten Zeile. Kurze Blöcke zeigen nur so viele Zeilen, wie hineinpassen (`UiTimeGrid` gibt `lines` an den Slot), bei einer Zeile Name und Zeit nebeneinander; Personen vor dem Ort, weil sie für die Planung wichtiger sind.
- **„Ende am Folgetag“ als eigene Checkbox mit Erklärung** unter Von und Bis (Schicht anlegen, Mehrere anlegen), damit beide Felder auf einer Höhe stehen; die Zähler (Länge, Personen, Verstärkung) brechen um statt abgeschnitten zu werden.
- **Vorschau von „Mehrere anlegen“** (Maurice 18.12.): gleich breite Kacheln ohne Zusammenfassungszeile; Schichten ab Mitternacht unter „Folgetag“ statt „(+1)“ an jeder Zeit; ein Hinweis, wenn ein gewählter Tag die Zeit nicht fasst (der Server lehnt das ab).
- **Schichtplan als PDF wie der Kalender** (Maurice 18.12.: ein Tag passt auf eine Seite in der Höhe, Umbruch in die Breite): Zeitfenster auf die Höhe skaliert statt einer Zeile je Raster; zu viele Spalten auf weitere Seiten, gleichmäßig verteilt, Zeitspalte auf jeder Seite. Verworfen: Tabelle mit einer Zeile je Raster, sie lief bei langen Tagen über mehrere Seiten nach unten.
- **Reiterleiste ohne senkrechten Scrollbalken** (`UiTabs`): Der Rand der Reiter ragte 1 px heraus, Windows zeigte dafür einen Balken.
- **Pflichtfeld Fachbereich sichtbar**: `UiSelect` kann jetzt `required` (Stern wie `UiInput`).
- **Fenster im Dev-Server**: Ein HTML-Kommentar direkt in `TransitionRoot as="template"` (Modal.vue) wurde mit `npm run dev` zum zweiten Kind, Headless UI brach ab, kein Fenster ging auf. Der Build entfernt Kommentare, deshalb lief es auf dev.stocks und live.

## 2026-12-20 · Anmeldung zum Schichtplan (Schritt 3 von 4)

- **Zwei Links ohne Konto**: ein Anmeldelink je Plan und ein persönlicher Link je Person, beide mit Schlüsseln aus `APP_KEY` und einer Version (nicht gespeichert, wie die Verleihseite). Verworfen: Codes oder Passwörter (mehr Hürde, kein Gewinn bei Schichten).
- **Der Anmeldelink ist zu, bis die Orga ihn öffnet**, damit ein halbfertiger Plan keine Anmeldungen bekommt.
- **Gleiche Namen sind nicht erlaubt** (F18), mit eindeutigem Index auf dem normalisierten Namen. Die Meldung verrät, dass der Name schon da ist; das nehmen wir in Kauf, weil die Antwort F18 genau diese Meldung will.
- **E-Mail Pflicht, ohne Bestätigung der Adresse** (F22): Die Mail enthält nur den Link der eigenen Anmeldung und schaltet nichts frei; höchstens 3 Personen je Postfach und Plan. Mail 1 nennt den eingegebenen Namen nicht.
- **Fachbereich als eigene Liste** in den Einstellungen (F16), nicht die Fachschaften des Verleihs; Vorgabe die zehn Fachbereiche der FH Aachen und „Anderer / extern“.
- **„Mitschichtler zeigen“ jederzeit änderbar, Vorgabe an** (F8). Verworfen (Konzept): nur bis zur ersten Anmeldung änderbar.
- **Zeiten und Wünsche für eine Person** ändert die Orga über deren persönlichen Link („Angaben öffnen“): angemeldete Mitglieder mit Recht am Plan dürfen dort auch nach dem Anmeldeschluss speichern. Verworfen: eigene Formulare im Reiter (doppelter Code).
- **Liste der Helfenden ohne `UiTable`**: der Reiter lädt seine Daten als JSON wie der Schichtplan und sucht im Browser (höchstens 500 Personen je Plan). `UiTable` braucht eine eigene Inertia-Seite.
- **Spamschutz und Mail-Text in den Kern gezogen** (`App\Support\SpamGuard`, `App\Support\Notifications\MailText`), damit Katalog und Veranstaltungen dieselben Regeln nutzen.
- **Löschen alter Helferdaten auch bei ausgeschaltetem Modul** (`events:prune`), weil Löschfristen nicht am Schalter hängen.
- **Demo**: „Tag der offenen Tür“ hat einen Plan mit offenem Anmeldelink und 18 Helfenden in allen Ständen. Weil die Demo einen gemeinsamen Zufallsstrom hat, ändern sich danach Werte des Testetiketten-Blatts.

## 2026-12-19 · Schichtplan-Editor (Schritt 2 von 4)

- **Zeiten als Wanduhrzeit**: Tag plus Minuten seit Mitternacht (1560 = 02:00 am Folgetag), nicht als Zeitpunkt. So bleibt „bis 02:00“ eindeutig, und Nächte der Zeitumstellung rechnen richtig (`ShiftPlanDay::at()` setzt die Uhrzeit, statt Minuten zu addieren). Uhrzeiten, die es im März nicht gibt, lehnt der Server ab.
- **Raster ist nur Zeichnung**: gespeichert wird jede 5-Minuten-Zeit, so geht „Bierausschank bis 13:30“ bei 45 Minuten. Der Kalender schraffiert den Rest des Slots.
- **Recht `events.shifts.manage`** (F4) zusätzlich; das Orga-Team (mit `events.create`) darf den Plan der eigenen Veranstaltung auch ohne. `events.manage` allein reicht nicht. Bestehende Rollen mit `events.manage` bekommen es beim Update.
- **Änderungen im Kalender werden sofort gespeichert**, mit „Rückgängig“ für 6 Sekunden; das Fenster speichert erst mit „Speichern“.
- **Spalten umsortieren mit Pfeilen** im Spaltenkopf statt Ziehen der Köpfe (Konzept 6.2). Grund: weniger Fehlgriffe neben dem Ziehen der Schichten; Ziehen kann später dazukommen.
- **Der Reiter lädt seine Daten als JSON** wie die Reiter anderer Module; jede Änderung antwortet mit dem ganzen Plan.
- **Plan mitverschieben** (Konzept R2 Punkt 11) kommt nicht in diesem Schritt: Wird die Veranstaltung verschoben, passt man die Tage über „Plan einstellen“ an.

## 2026-12-18 · Modul Veranstaltungen: aus dem Verleih herausgelöst (Schritt 1 von 4)

Maurice (17.12.): Veranstaltungen sollen ein eigenes Modul werden, in dem man sie plant (später mit Schichtplan); Eigenbedarf gehört dazu. Konzept, Entwurf und zwei Reviews liegen in den Projektdateien (`ideen/veranstaltungen-schichtplan.md`, `reviews/review-veranstaltungen-schichtplan-*.md`). Umsetzung in vier PRs; dieser ist der erste.

- **Eigenes Modul `events`, das nichts braucht; der Verleih braucht es** (`"requires": ["events"]`). So kennt das Modell `Modules\Events\Models\Event` keine Buchungen; der Verleih hängt Beziehungen (`resolveRelationUsing`), den Reiter „Material“, Abzeichen, Angaben und die Löschsperre über `EventExtensions` an. Verworfen: Veranstaltungen braucht Verleih (dann gäbe es keine Veranstaltungen ohne Verleih und der Schichtplan hinge am Verleih).
- **Die Tabelle `events` bleibt** (Migration des Verleihs). Neu sind `responsible_user_id` (verantwortliches Mitglied), `created_by` und `event_organizers` (Orga-Team). Der bisherige verantwortliche Kontakt bleibt in `responsible_contact_id` als vorgeschlagene ausleihende Person für neue Buchungen; das ist eine Sache des Verleihs. Verworfen: Daten in eine neue Tabelle kopieren (bricht Fremdschlüssel von `loans.event_id`).
- **Übernahme beim Update** (`EventTakeover`): Ist der Verleih an, geht das Modul an; `loans.view` gibt `events.view`, `loans.manage` gibt `events.create` und `events.manage`; Protokolleinträge wechseln den Klassennamen (es gibt keine Morph-Map). Alte Adressen `/loans/events…` leiten dauerhaft um.
- **Rechte:** `events.view`, `events.create` (anlegen, eigene ändern: angelegt, verantwortlich oder Orga-Team), `events.manage` (alle). Freies Mitglied sieht, FSR-Mitglied und Vorstand dürfen alles.
- **Eigener Menübereich „Veranstaltungen“** (F12, `Navigation::SECTIONS`).
- **Eigenbedarf ohne Veranstaltung bleibt erlaubt** (F2). Verworfen: Pflicht-Veranstaltung beim Eigenbedarf (Vorschlag im Konzept).
- **„Buchung dazu“ wählt das verantwortliche Mitglied der Veranstaltung vor** (F3), dazu wie bisher Zeitraum und die vorgeschlagene ausleihende Person.
- **Einrichtung schaltet Abhängigkeiten mit ein**, auch über mehrere Stufen (Öffentliche Seite → Verleih → Veranstaltungen); vorher nur die gewählten Module.
- **Neue Kern-Komponente `UiTabs`**: Reiter als Links mit eigener Adresse, damit ein Reiter verlinkbar ist und das Neuladen ihn behält.

Antworten von Maurice am 17.12. (gelten für die nächsten Schritte, alle im Konzept oben): F1 ja; F4 eigenes Recht für den Schichtplan; F5 ein Schichtplan je Veranstaltung; F6 wie im Entwurf; F8 Mitschichtler zeigen ist eine Einstellung, Vorgabe an; F9 „Will gar nicht“ nur von Hand mit Warnung; F10 keine Pause zwischen Schichten; F11 90 Tage; F13 „Wie letztes Mal“ schon in der ersten Fassung; F14 gleiches Icon; F15 `/schichten/…`; F16 Suche in Helfendenliste und Auswahl, Pflichtfeld Fachbereich bei der Anmeldung (nicht Fachschaftsrat); F17 höchstens n Schichten je Person und Tag bei der Auslosung, Vorgabe 3; F18 gleiche Namen nicht erlaubt; F19 Nachmelden nach dem Veröffentlichen bleibt möglich, automatisch eingeteilt wenn es passt, sonst von Hand; F20 Verstärkung wird zuletzt ausgelost; F21 eigene Springerschicht; F22 E-Mail Pflicht, Mails nur bei der Anmeldung (Link) und beim Veröffentlichen; Link erneut senden nur durch die Orga im Reiter „Helfende“.

## 2026-12-02 · Home-Bildschirm-App startet auf der Startseite

Maurice: Fügt man Stocks zum Home-Bildschirm hinzu, landet man beim Start im Login statt auf der Startseite. Ursache: Das Manifest startete auf `/dashboard`, das nur Angemeldete sehen; Gäste kamen deshalb immer zur Anmeldung. Jetzt ist `start_url` `/` (Wunsch von Maurice): Angemeldete kommen wie bisher zum Dashboard, Gäste zur öffentlichen Startseite (ohne Katalog zur Anmeldung). Die `id` bleibt `/dashboard`, damit schon installierte Apps dieselbe App bleiben. Auf dem iPhone gilt die neue Startadresse erst, wenn man die App neu zum Home-Bildschirm hinzufügt (iOS liest das Manifest nur beim Hinzufügen). Der Kiosk hat ein eigenes Manifest und bleibt unverändert.

## 2026-12-02 · „Ausleihende Person“ und „Ausgeliehen für“ (Korrektur zu #57)

Maurice: „Verantwortliche Person“ ist nicht eindeutig (klingt nach dem Mitglied, das ausgibt), und „Entleiher ist die Person, die ausleiht, nicht die Fachschaft; am besten ‚Ausleihende Person‘“. Das hebt die Ablehnung von „Ausleihende Person“ im Eintrag darunter auf: Die zwei Rollen bleiben, sie heißen nur so, dass man sie nicht verwechselt.

- **„Ausleihende Person“** ist der Kontakt `responsible_contact_id`, der abholt, unterschreibt und haftet, überall, wo es zählt: Formular, Buchungsseite, Liste (Spalte), Buchungsfenster, Kontakte, Verleihseite (Karte Kontakte, Chat), Ausgabe (Schritt „Ausleihende Person: Wer holt ab?“, Unterschriftsfeld, Meldung „Hier fehlt die Unterschrift der ausleihenden Person.“), Zeile unter der Unterschrift in Leihvertrag und Materialliste (`SignatureRole::label()`, die PDFs lesen sie von dort), Meldungen, Feldnamen (`lang/de/validation.php`), Änderungsprotokoll, „Überfällig“ an den FSR, Nachrichten-Protokoll. Im Chat schreibt die Verleihseite als „Name (ausleihende Person)“.
- **„Ausgeliehen für“** ist der optionale zweite Kontakt `borrower_contact_id` (Fachschaft, Verein, auch eine Privatperson); der Haken im Formular heißt „Für jemand anderen ausgeliehen“. Fehlt er, leiht die ausleihende Person für sich selbst aus. Auf der Ausgabe steht dann „Ausgeliehen wird für …“.
- **Die Spalte der Liste** heißt auch bei Eigenbedarf „Ausleihende Person“ und zeigt dort das verantwortliche Mitglied; es leiht ja für den FSR aus. Verworfen: „Ausleihende Person / Mitglied“ (zu lang für eine Spalte).
- **Unterschriften alter Dokumente** bleiben richtig: Gespeichert ist die Rolle (`loan_signatures.role`, z. B. `responsible`), die Zeile kommt beim Erzeugen der PDF aus `SignatureRole::label()`. Schon unterschriebene Dokumente zeigen deshalb die neue Zeile; der Snapshot und seine Prüfsumme enthalten sie nicht.
- **Vertrag auch (Maurice: „Ja“, er muss auch für Personen ohne Fachschaft gelten):** Vertragspartei im mitgelieferten Vertrag (`resources/contract.txt`) ist die ausleihende Person mit Anschrift und Kontaktdaten. Leiht sie für eine Fachschaft, einen Verein oder eine andere Stelle aus, nennt der Kopf sie über die neue Variable `{on_behalf}` („, ausleihend für …“, sonst leer), und § 4 lässt diese Stelle den Pflichten beitreten; beide haften als Gesamtschuldner wie vorher Entleiher und verantwortliche Person. Ohne zweiten Kontakt gilt der Vertrag für die Person allein. Der Personenblock der PDFs zeigt „Ausleihende Person“ und „Ausgeliehen für“ nur, wenn das ein anderer Kontakt ist (auch für ältere Dokumente). Eigene Vertragstexte aus den Einstellungen bleiben unverändert, `{borrower}` gibt es weiter. Ebenso bleiben „Verantwortliches Mitglied“ bei Eigenbedarf, „Verantwortlich“ an Veranstaltungen (dort leiht niemand), Spalten und Namen im Code.

Verworfen: „Entleiher“ für die Person und „Entleiht für“ für den zweiten Kontakt (kurz ausprobiert): Maurice findet „Ausleihende Person“ klarer, und solange der Vertrag „Entleiher“ für die Vertragspartei nutzt, hieße das Wort in Oberfläche und Vertrag zweierlei. „Organisation“ oder „Einrichtung“ für den zweiten Kontakt (kann auch eine Privatperson sein).

## 2026-12-02 · Ausgabe: „Verantwortliche Person“ bleibt und wird erklärt (#57)

Rückmeldung aus dem Test: „Wer holt ab?“ sei unklar (wer leiht oder wer aus dem Lager holt?), die vielen Angaben zur Person wirkten unnötig, „verantwortliche Person“ klinge nach dem Mitglied, das ausgibt, und die Meldungen bei fehlender Unterschrift waren uneinheitlich.

- **Der Begriff „Verantwortliche Person“ bleibt.** Er steht im Leihvertrag, in den PDFs, den Mails und auf der Verleihseite. Stattdessen erklärt der Schritt „Person“ den Ablauf: Titel „Verantwortliche Person: Wer holt ab?“, darunter, dass sie abholt, den Leihvertrag unterschreibt und (mit dem Entleiher, falls es ein anderer ist) haftet, wie § 4 des Vertrags es sagt, und dass bei einer anderen abholenden Person diese über „Jemand anderes holt ab“ die verantwortliche wird. An jedem Unterschriftsfeld steht, wer dort unterschreibt („Die Person, die abholt und haftet.“, „Du, weil du ausgibst.“, bei der Rückgabe entsprechend). Verworfen: Umbenennen in „Ausleihende Person“, weil der Entleiher (oft eine Fachschaft) und die verantwortliche Person zwei verschiedene Rollen sind.
- **Volle Kontaktdaten bleiben Pflicht** (`Contact::REQUIRED`: Name, E-Mail, Telefon, Straße, PLZ, Ort). Grund: Die Person schließt den Leihvertrag und haftet; ohne Anschrift und Telefon ist der Vertrag nichts wert. Der Hinweis heißt jetzt „Für den Leihvertrag fehlen noch: …“. Verworfen: nur die E-Mail der abholenden Person.
- **Eine Meldung je Unterschrift, unter ihrem Feld.** Vorher kam für das leere Feld die rohe Laravel-Meldung („… muss ausgefüllt sein, wenn on_paper nicht true ist“, für die verantwortliche Person mit dem Feldschlüssel statt eines Namens) und aus der Aktion „Die Unterschrift fehlt.“. Jetzt hat jede Rolle einen Satz derselben Form (`SignatureRole::missingMessage()`): „Hier fehlt die Unterschrift der verantwortlichen Person.“, „Hier fehlt die Unterschrift der Person, die zurückgibt.“ und für Ausgabe und Annahme, die immer das angemeldete Mitglied unterschreibt, „Hier fehlt deine Unterschrift.“; ein Bild, das kein PNG oder zu groß ist: „Die Unterschrift ließ sich nicht lesen. Bitte noch einmal unterschreiben.“ Regeln und Aktion nutzen dieselben Texte (`SignatureInput::messages()`, `ensureSigned()`), bei Ausgabe, Nachausgabe, Rückgabe und „Ungeprüft annehmen“, am Kiosk wie am PC (dieselben Seiten). Verworfen: die allgemeinen Texte in `lang/de/validation.php` ändern, weil sie für alle Formulare gelten.

## 2026-12-02 · Fenster: kein Schließen per Klick daneben, über der Seitenleiste

Zwei Meldungen von einem Tablet im Querformat (Issues #59 und #60).

**Fenster schließen nicht mehr durch einen Klick daneben (#59).** In „Veranstaltung anlegen“ landete der Tipp, der die Datumsauswahl des Browsers schließen sollte, auf dem dunklen Hintergrund; das Fenster ging zu und die Eingaben waren weg. `UiModal` schließt jetzt nur noch über das X, Escape und die Knöpfe seines Inhalts (Speichern, Abbrechen). Ein Klick daneben schließt nur Fenster mit `dismissible`: Hilfe (`UiHelpButton`), Rückfragen (`UiConfirmModal`), Info-Fenster eines Gegenstands, Menü „Mehr“, Warenkorb, QR-Code der Verleihseite und die PIN-Eingabe der Kiosk-Sperre. Grund für diese Richtung: Fast alle Fenster sind Formulare; wer bei einem neuen das Attribut vergisst, verliert so keine Eingaben, sondern höchstens eine Bequemlichkeit. Verworfen: ein OK-Knopf für das Datum (Vorschlag der Meldung). Die Auswahl gehört dem Browser und sieht je Gerät anders aus; ein eigener Knopf daneben würde sie nicht schließen, und eine eigene Datumsauswahl wäre ein neues Paket für ein Problem, das am Fenster liegt. Ebenfalls verworfen: `dismissible` als Standard und nur Formulare ausnehmen (jedes vergessene Formular wäre wieder der Fehler).

**Fenster liegen über Seitenleiste und Leisten (#60).** Die Hilfe (breites Fenster) lag am Tablet im Querformat unter der Seitenleiste: Das Fenster hatte `z-10`, die Seitenleiste `z-20`. Die Ebenen sind jetzt: `z-10` obere und untere Leiste am Handy sowie haftende Köpfe und Leisten innerhalb der Seite, `z-20` Seitenleiste am PC und die Warenkorb-Leiste des Katalogs, `z-30`/`z-40` Hintergrund und Blatt der Filter (`UiFilterMenu`, vorher 40/50), `z-50` Fenster (`UiModal`) samt Hintergrund, `z-[60]` Vollbild-Vorschau (`UiFileViewer`). Die Vorschau öffnet bisher nicht aus einem offenen Fenster: Headless UI setzt solange den Rest der App auf `inert`, und die Vorschau hängt in der App. Menüs innerhalb eines Fensters liegen in dessen Ebene und damit darüber. Alle Fenster nutzen `UiModal`, es gibt keinen zweiten Dialog.

## 2026-12-02 · „Zurück“ auf jeder Seite

Wunsch von Maurice: ein Zurück-Knopf, der wie der des Browsers den Stand der vorherigen Seite behält. Als Home-Bildschirm-App hat Stocks keinen Zurück-Knopf des Browsers, und nur wenige Seiten hatten einen eigenen.

**Ein Knopf im Layout:** `LayoutBackButton` steht einmal in `AppLayout`, oben links über dem Seitentitel, am PC, Tablet und Handy und auf allen Seiten der Module. Nicht in der oberen Leiste am Handy, nicht am Kiosk (eigenes „Zurück“ in der Kopfzeile) und nicht auf den öffentlichen Seiten. Verworfen: ein Knopf je Seite im Seitenkopf (jede neue Seite müsste daran denken).

**Verlauf des Tabs, sonst eine Ebene höher** (`useBackNavigation`): Ist der Eintrag davor im Verlauf dieses Tabs eine Seite des angemeldeten Bereichs, ruft der Knopf `history.back()` auf. Inertia stellt die Seite dann wieder her: Suche, Filter und Sortierung (stehen in der Adresse), Position und schon nachgeladene Einträge. Sonst (Link, gescannter Code, neuer Tab, frisch gestartete App, Seite davor ist die Anmeldung oder eine öffentliche Seite) geht er eine Ebene höher: zum nächsten Menüeintrag über der Adresse (`/inventory/items/5/edit` → `/inventory/items`), sonst zum Dashboard. Dieser Sprung ersetzt den Eintrag im Verlauf, damit das nächste „Zurück“ weiter nach oben führt und nicht wieder zurück. Auf dem Dashboard erscheint der Knopf nur, wenn es eine Seite davor gibt. Der Knopf verlässt Stocks nie. Verworfen: die Adresse stückweise kürzen (`/admin/roles/5` gibt es als Seite nicht; Adressen aus dem Menü gibt es immer, und der Nutzer darf sie öffnen).

**Nach dem Zurückgehen wird die Seite neu geladen** (Nachtrag von Maurice, 02.12.2026: sonst fehlen Aktualisierungen). Inertia stellt eine Seite aus dem Verlauf wieder her, ohne den Server zu fragen; sie ist so alt wie der Moment, in dem man sie verlassen hat (bearbeiteter Gegenstand, geänderter Status einer Buchung). Der Knopf merkt sich deshalb vor `history.back()` in `sessionStorage`, dass neu geladen werden soll, und `reloadAfterBack()` holt nach dem Wiederherstellen (Inertia-Ereignis `navigate` vom Typ `history`) die Seite einmal frisch vom Server; Adresse (Suche, Filter, Sortierung) und Position bleiben. Dasselbe gilt für eine Seite, die der Browser aus seinem Zwischenspeicher zurückholt (bfcache, `pageshow`, kein `navigate`). Der Merker gilt nur für die nächste Seite: jedes `navigate` und jeder erfolgreiche Seitenaufruf (z. B. wenn Inertia einen fehlenden Verlaufseintrag selbst lädt) löscht ihn, damit kein späteres Vor/Zurück des Browsers neu lädt. Das Neuladen ersetzt den Eintrag nicht ausdrücklich (gleiche Adresse ersetzt ohnehin): leitet der Server um (abgelaufene Anmeldung), bekommt das Ziel einen eigenen Eintrag. Eine Seite ohne Liste wird dabei neu aufgebaut, damit auch Formulare und anderer Zustand, der aus den Daten entsteht, frisch sind. Eine Seite mit Liste (`UiTable`) behält ihren Zustand, und die Zeilen der Liste werden nicht neu geholt (`except`): nachgeladene Einträge und Position bleiben, die Zeilen aktualisiert das Live-Update der Tabelle, das nach dem Neuladen sofort läuft (geänderte Zeilen an Ort und Stelle, gelöschte verschwinden, für neue erscheint der Hinweis „Aktualisieren“). `sessionStorage` statt einer Variable, weil „Zurück“ zu einem Eintrag von vor einem vollen Neuladen des Tabs die Seite ganz neu lädt und Inertia sie auch dann aus dem Verlauf nimmt. Der Zurück- und der Vor-Knopf des Browsers bleiben, wie sie sind (sofort, ohne Anfrage). Inertia 3 hat dafür keine eigene Einstellung. Verworfen: die Liste mit neu laden (`reset`): nur die erste Seite käme zurück, und die Position spränge. Verworfen: `router.reload()` auf jeder Seite (Formulare blieben auf dem alten Stand).

**Woher der Knopf den Verlauf kennt:** `AppLayout` merkt sich je Tab (`sessionStorage`), welche Einträge es gezeigt hat. Mit der Navigation API (Chrome, Edge, Safari ab 26.2, Firefox ab 147) sind das die Schlüssel der Einträge des Browsers; ältere Browser bekommen eine eigene Liste der Seiten seit dem letzten vollen Laden des Tabs, nur im Speicher (`trackHistory()` in `app.ts`): nach Neuladen oder einer fremden Seite geht der Knopf dort eine Ebene höher. Im Zweifel gilt „keine Seite davor“. Verworfen: die Liste in `sessionStorage` über Neuladen und Vor/Zurück hinweg nachzuführen (viel Code, Rückkehr von fremden Seiten war trotzdem nicht sicher zu erkennen). Verworfen: `history.length` (zählt auch fremde Seiten und die Anmeldung) und der `Referer`.

**Doppelte Knöpfe entfernt:** „Zurück“ im Seitenkopf von „Gegenstand bearbeiten/anlegen“ und „Rolle bearbeiten“ entfällt; auf „Etikett drucken“ steht es nur noch am Kiosk. Geblieben sind Knöpfe mit festem, benanntem Ziel („Alle Vorlagen“, „Zur Buchung“, „Zur Liste“) und „Zurück“ als Schritt in Erfassen, Ausgabe und Rückgabe.

## 2026-12-02 · Gegenstände: Karten im Raster, sobald die Tabelle nicht passt

Nachtrag von Maurice zum Eintrag darunter: keine feste Grenze (1024 px), sondern umschalten, sobald die Tabelle nicht mehr in die Breite passt; die Karten stehen dann in einem Raster mit Abstand, das die Breite füllt (`repeat(auto-fill, minmax(20rem, 1fr))`, am Handy eine Spalte). `UiTable` mit `stacked-until="fit"` misst dafür: Ist die Tabelle breiter als ihr Platz (`scrollWidth`), merkt sie sich diese Breite und zeigt Karten; erst wenn der Platz wieder so breit ist, kommt die Tabelle zurück und wird erneut geprüft (`ResizeObserver`, auch nach neuen Zeilen). Aufgeklappte Boxen zeigen ihren Inhalt in den Karten innerhalb der Karte der Box, mit einer Linie links je Ebene. Verworfen: Container-Queries, weil die nötige Breite von den Inhalten (Namen, Abzeichen) abhängt und keine feste Zahl ist.

## 2026-12-02 · Gegenstände: Karten auch am Tablet, „Mangel“ unter Zustand

Wunsch von Maurice: Die Liste „Gegenstände“ (und „Ohne Platz“) zeigt am Tablet die Karten wie am Handy statt der Tabelle. Die Tabelle erscheint erst ab 1024 px Breite (`lg`, `UiTable` mit `stacked-until="lg"`), vorher ab 640 px (`sm`). Grund: Fünf Spalten mit Abzeichen sind am Tablet im Hochformat zu eng. Die anderen Listen (Buchungen, Kontakte, Anfragen) bleiben bei `sm`, weil sie keine eigene Karte haben und ihre Zellen nur untereinander stellen. Verworfen: die Grenze für alle Tabellen zu verschieben. Die Filter-Knöpfe bleiben ab `sm` wie bisher.

Das Abzeichen „Mangel“ (unter Mindest- oder Sollmenge) stand in der Spalte „Ort“; es steht jetzt unter „Zustand“, neben „ausgemustert“. In der Karte stand es schon neben dem Zustand.

## 2026-12-02 · Web-App auf Android installierbar

Stocks ließ sich auf Android nicht als App installieren: Das Manifest war in Ordnung, aber der Service Worker wurde nur beim Einschalten von Push registriert und hatte keinen `fetch`-Handler. Chrome, Edge und Samsung Internet bieten „App installieren“ erst mit einem Worker an, der die Seite steuert. Jetzt registriert jede Seite (auch Gäste, Kiosk, Verleihseite) `/sw.js` mit dem Scope `/`; der Worker holt Seitenaufrufe weiter aus dem Netz und zeigt ohne Netz nur einen kurzen Hinweis statt der Fehlerseite des Browsers. Weiterhin kein Cache und kein Offline-Betrieb. Die Manifeste von Stocks und Kiosk haben eine feste `id` (= `start_url`), damit eine installierte App erhalten bleibt, wenn sich die Startadresse einmal ändert.

## 2026-12-02 · Anzahl je Etikett beim Sammeldruck

Wunsch von Maurice: Bei „Einzeln“ (z. B. Box und Inhalt) soll jedes angekreuzte Etikett seine eigene Anzahl haben. Einzelheiten in [LABELS.md](LABELS.md#drucken).

**Anzahl in jeder Zeile, gemeinsames Feld weg:** Jede Zeile der Liste hat einen Zähler (1 bis 100, Start 1); ihn zu ändern kreuzt die Zeile an. Im Modus „Einzeln“ ist „Anzahl je Etikett“ ausgeblendet, bei „Alle drucken“ und einem einzelnen Etikett gilt es wie bisher. Verworfen: das gemeinsame Feld als Startwert neuer Zeilen (zwei Stellen für dieselbe Zahl). Technisch trägt jedes Etikett seine Anzahl (`PrintLabel.copies`); Papier, PDF und Niimbot-Direktdruck nutzen sie, sonst gilt die gemeinsame Zahl. Das Bild für die Niimbot-App bleibt eines je Etikett.

## 2026-12-02 · Angenommene Anfragen 3 Monate nach der Buchung löschen

Frage aus dem Review: Angenommene Anfragen blieben mit Name, E-Mail und Telefon des Gastes für immer stehen. Maurice: die Daten bleiben als Nachweis zur Buchung, die Datenschutzerklärung sagt das, und nach 3 Monaten werden sie gelöscht. `catalog:prune` löscht eine angenommene Anfrage 3 Monate nach dem Ende ihrer Buchung (zurück oder storniert) bzw., wenn es die Buchung nicht mehr gibt, 3 Monate nach der Entscheidung. Die Buchung behält ihre Notiz „Aus Anfrage A-…“, nur der Link entfällt. Verworfen: nur auf Anfrage löschen (DSGVO verlangt eine Frist) und E-Mail und Telefon beim Löschen des Kontakts entfernen (Vorschlag, nicht gewünscht).

## 2026-12-01 · Positionen nachträglich ändern

Antworten von Maurice (Übergabe `handoffs/buchung-bearbeiten-teilausgabe-2026-12-01.md`, Entwurf `entwuerfe/buchung-bearbeiten-entwurf.html` in den Projektdateien). Einzelheiten in [LOANS.md](LOANS.md#buchungen-und-positionen).

**Positionen auch unter „Bearbeiten“** (Entscheidungskarte): Die Karte „Positionen“ der Buchung steht unter dem Formular, als gemeinsame Komponente. Änderungen gelten sofort wie auf der Buchung. Verworfen: nur ein Hinweis im Formular.

**Nach der Ausgabe kommt Neues als Rest dazu** und geht über die vorhandene Nachausgabe raus (Materialliste „Nachtrag“, beide unterschreiben, kein neuer Vertrag). Ausgegebene Zeilen bleiben, wie sie unterschrieben sind; weniger nur über die Rückgabe. Mehr Stück eines ausgegebenen Mengenartikels werden eine eigene Rest-Zeile. Bis zum Rückgabetermin, danach erst verlängern. Verworfen: zweite Buchung in derselben Veranstaltung (bisheriger Weg).

**Änderungsprotokoll:** Hinzufügen, Menge, Entfernen, Ausbuchen und „Streichen“ schreiben einen Eintrag „Positionen: alt → neu“ an der Buchung (`AuditRecorder`, Ereignis „Geändert“). Die Positionen selbst werden nicht auditiert (zu viele technische Felder).

**Keine Nachricht an den Entleiher** bei geänderten Positionen (Maurice). Die Verleihseite zeigt den Rest als „kommt noch“ (Annahme, nicht ausdrücklich bestätigt).

**„Hinzufügen“ per Suche bei der Ausgabe** mit `loans.manage`, nicht am Kiosk (dort gibt es keine Suche von Gegenständen).

## 2026-12-01 · Anzahl für Mengenartikel im Inhalt einer Box bei der Ausgabe

Rückmeldung von Maurice: Bei der Ausgabe ließ sich bei Mengenartikeln die Stückzahl nicht bestimmen, gemeint waren Stücke im Inhalt einer Box, auch in Boxen in Boxen (Übergabe in den Projektdateien, `handoffs/buchung-bearbeiten-teilausgabe-2026-12-01.md`).

**Mengenzeilen im Inhalt einer Box bekommen „Anzahl ausgeben … von n in der Box“** (1 bis n). Die übrigen Stücke bleiben hier und kommen beim Abschluss aus der Box, wie ein Teil ohne Haken. Gespeichert wird die gewählte Anzahl (`loan_items.issue_quantity`), nicht der Rest: Der Inhalt wird bis zum Abschluss mit der Box abgeglichen, eine gewählte Anzahl bleibt so gültig, auch wenn jemand nachpackt. Verworfen: den Rest als eigene Position abteilen wie bei einer Mengen-Position (die Stücke liegen physisch in der Box und könnten nicht später mitgehen).

**Was hierbleibt, kommt an den Platz der äußersten Box, die mitgeht**, nicht mehr an den Platz der Box, in der es lag. Vorher landete ein Teil ohne Haken aus einer Box in einer Box in der äußeren Box, die mit ausgegeben wurde, ohne in der Buchung zu stehen. Was in einer Box liegt, die selbst hierbleibt, geht mit ihr und wird nicht einzeln umgelagert.

**Die Verfügbarkeit zählt bis zum Abschluss die ganze Menge der Box**; erst der Abschluss gibt die übrigen Stücke frei. Verworfen: Rest schon beim Abhaken freigeben (die Box kann sich bis zum Abschluss noch ändern).

**Das Feld der Mengen-Position heißt jetzt auch „Anzahl ausgeben … von n gebucht“.**

## 2026-12-01 · Review Duplizieren: Sperren, Fotos nach dem Speichern, Löschen fragt die Module

Review nach dem Merge (`reviews/review-duplizieren-2026-12-01.md` in den Projektdateien). Selbst entschieden, da Review-Korrekturen kein „Los“ brauchen:

- **Bestandszeilen werden für Änderungen gesperrt gelesen** (`ItemStock::for(..., lock: true)` in `StockBook`). Grund: Unter MySQL liest eine Transaktion ohne Sperre ihren alten Schnappschuss; zwei gleichzeitige Kopien aus dem Eingang hätten Stücke erfunden. Verworfen: alle Mengenartikel vorab sperren (deckt die Mehrfachaktion nicht).
- **Fotos der Kopien erst nach dem Speichern** (`DuplicateItem::copyPhotos`). Grund: kein Datei-Müll nach einem Abbruch, die Sperre der Artikelnummern hält nur so lange wie die Zeilen. Folge: Fällt der Speicher dabei aus, bleiben die Kopien ohne Fotos, die Meldung sagt es. Verworfen: Fotos in der Transaktion und Dateien beim Fehler löschen (hält die Nummernsperre weiter lang).
- **Nummerieren sperrt den Namen ohne Zahl bis zum Speichern** (`ItemNames::locked`, Cache-Sperre). Verworfen: eindeutiger Index auf Namen (gleiche Namen sind erlaubt).
- **Löschen fragt die Module** (`ItemInfoProvider::usedBy`): Ein Gegenstand in einem Verleih, auch im Entwurf, wird nur ausgemustert. Vorher brach das Löschen am Fremdschlüssel mit einem Fehler ab.
- **Häkchen in der Liste mit jedem Recht der Leiste**, nicht nur mit `labels.print`. **Filter oder Suche leeren die Auswahl**, damit Ausmustern und Löschen nichts Unsichtbares treffen.
- **Zahl am Namensende ohne Geschwister gehört zum Namen** (Maurice, Entscheidungskarte): „iPhone 12“ dupliziert wird „iPhone 12 1“, „iPhone 12 2“; gibt es schon nummerierte Stücke auf dem Stamm, wird weitergezählt. Verworfen: Haken bei Zahl am Ende standardmäßig aus; alles lassen.
- In der Mehrfachaktion zählt „nichts zu tun“ als übersprungen, Inhalt kommt beim Ausmustern vor seiner Box, ein Gegenstand in einer mitgewählten Box wird nicht doppelt dupliziert.

## 2026-12-01 · Duplizieren und Mehrfachaktionen in der Liste

Antworten von Maurice auf die Rückfragen und den Entwurf (Übergabe in den Projektdateien, `stocks-kontext/artefakte/duplizieren-uebergabe.md`). Einzelheiten in [INVENTORY.md](INVENTORY.md#duplizieren).

**Duplizieren am Gegenstand und per Mehrfachauswahl in der Liste**; die Liste bekommt dazu weitere Aktionen für die Auswahl (Umlagern, Kategorie, Zustand, Kein Etikett nötig, Ausmustern, Löschen). Mengenartikel lassen sich nicht duplizieren (eine Nummer, Bestand je Stelle; mehr Stück kommen über Nachbuchen).

**Das Original wird „Name 1“, die Kopien bekommen die freien Zahlen, Lücken zuerst** (Maurice: „Lücken auffüllen“). Ausgemusterte geben ihre Zahl frei. Hat das Original schon eine Zahl, bleibt sein Name. Gleiche Regel bei „Anzahl gleicher Stücke“ im Erfassen. Verworfen: immer nach der höchsten Zahl weiterzählen.

**Zustand wie das Original, ohne Zustandsverlauf**; der Dialog sagt das. **Übernommene Bestandteile gelten als geprüft.**

**Zu wenig im Eingang sperrt**, mit dem Knopf „Trotzdem erstellen, Sollmenge festlegen“: Die Kopie bekommt, was da ist, und eine Sollmenge, „Auffüllen“ holt den Rest. Verworfen: still mit weniger anlegen.

**Kein Etikettendruck danach**; die Kopien zeigen „Etikett fehlt“. **Grenze 200 neue Gegenstände**, Mengenartikel zählen nicht mit.

**Mehrfachaktionen überspringen, was nicht geht, und nennen es**; Duplizieren ist alles oder nichts (Annahme). Gebuchtes wird beim Ausmustern und bei „defekt“ übersprungen statt nachzufragen (das fragt die Seite des Gegenstands). **Keine neue Spalte für die Herkunft einer Kopie**, sie steht als „Kopie von <Nummer>“ im Verlauf (Annahme).

## 2026-12-01 · Box und Eintrag im Warenkorb: die Zeile kommt obendrauf

Wunsch von Maurice: Kollisionen im Warenkorb direkt erkennen und sichtbar umrechnen. Konzept vorher von einem eigenen Agenten durchdacht (`handoffs/catalog-warenkorb-umrechnen-2026-12-01.md` in den Projektdateien), Antworten von Maurice:

- **Die Menge einer Zeile kommt immer zum Inhalt gewählter Boxen dazu** (Box mit 12 plus 5 = 17, Box mit 1 plus 300 = 301). Der Warenkorb zeigt die Summe und die Aufteilung. Verworfen: die Zeile als Gesamtmenge lesen (Fables Vorschlag) oder auf den Inhalt der Box anheben.
- **Einzeln gewählte Teile einer Box zählen genauso mit** („Insgesamt 305: 5 aus „Partybox“, 300 einzeln.“).
- **Die Zeile bleibt oben auf eigener Ebene**, unter der Box stehen nur ihre Teile.
- **Ganze Box statt Teile:** Box mit 300 Bechern, 6 daraus plus 300 über die Zeile: die ganze Box wird gebucht, 6 aus dem übrigen Bestand, aber nur wenn nur dieser Artikel in der Box liegt; sonst werden die Stücke gebucht. Verworfen: immer die ganze Box (brächte ungefragt anderes mit) und nie (die Box würde nur angebrochen).
- Gespeichert wird weiter die Menge der Zeile, die Aufteilung rechnet `SelectionCheck` jedes Mal neu; keine Spalte, keine Migration. Dabei behoben: Box in gewählter Box zählte ihren Bestand doppelt, eine als Teil gewählte Box zählte im Warenkorb nicht als Box, Teil und Zeile konnten dasselbe Stück zweimal planen, und im Verleih zählte der Bestand einer gebuchten Box nicht, sobald die Buchung denselben Mengenartikel auch einzeln hatte.

## 2026-12-01 · Storno des Entwurfs einer Anfrage meldet sich beim Gast

Fehler von Maurice: Wurde eine Anfrage angenommen und ihr Entwurf dann storniert, bekam der Gast keine Mail (ein Entwurf hat keine Verleihseite, also schickt der Verleih nichts). Jetzt wird die Anfrage dabei „abgelehnt“ mit dem Grund der Stornierung, und der Gast bekommt die bekannte Mail der Ablehnung, genau einmal. Eine bestätigte Buchung meldet sich wie bisher selbst. Verworfen: „Buchung storniert“ an den Kontakt eines Entwurfs schicken (der Gast kennt keine Buchung, nur seine Anfrage).

## 2026-12-01 · Warenkorb rechts, Boxen und ihr Inhalt im Verleih

Wünsche und Antworten von Maurice; Randfälle vorher von einem eigenen Agenten untersucht (Übergabe in den Projektdateien, `handoffs/catalog-randfaelle-box-2026-12-01.md`). Einzelheiten in [CATALOG.md](CATALOG.md#boxen-und-inhalt).

**Freigegebener Inhalt einer Box ist ein eigener Eintrag.** Vorher waren solche Gegenstände unsichtbar, obwohl sie freigegeben waren. Verworfen: unsichtbar lassen und nur am Gegenstand „Offline“ zeigen.

**Eine Box mit verliehenem Teil bleibt frei** (Maurice: „es kann ja noch der Rest von der Box verliehen werden“), mit Hinweis „Teilweise verliehen“. Verworfen: Box für Gäste als belegt.

**Box und Teil in einer Auswahl: die Box gewinnt**, der Teil steht unter ihr; beim Annehmen nie doppelt gebucht, Boxen zuerst (vorher konnte die Box ganz aus dem Entwurf fallen). Verworfen: Weitergehen sperren.

**Einzelne Teile aus einer Box wählen**, nur bei „Inhalt öffentlich“; Bestandteile gehen immer komplett mit; die eigenen Bestandteile der Box nur mit der ganzen Box (Annahme). Ohne neue Spalte: der Teil wird als Gegenstand mit „(aus „Box“)“ im Namen gespeichert.

**Mengenartikel in einer gebuchten Box zählen ab der Bestätigung als belegt** (`Availability`, gilt für den ganzen Verleih); vorher erst ab „Vorbereiten“ der Ausgabe, dazwischen ließ sich überbuchen.

**Vermisste Einzelstücke stehen nicht im Katalog.**

**Der Warenkorb speichert nur Kennung, Name und Menge**; Bild, frei und Hinweise kommen bei jeder Änderung frisch vom Server (`/auswahl`), weil die Bildlinks nach 60 Minuten ablaufen und Kennungen von Gruppen wechseln können. Verworfen: `localStorage` mit Ablauf (der Warenkorb bleibt je Tab).

## 2026-12-01 · Anfrage als Warenkorb in zwei Schritten

Wunsch von Maurice: wie in einem Shop zuerst sehen, was man gewählt hat, dann die Anfrage stellen. Der Knopf der Leiste heißt „Warenkorb“; die Seite `/anfrage` hat zwei Schritte (Warenkorb, Deine Angaben) ohne neue Route, die Auswahl bleibt im Browser. Verworfen: eigene Route je Schritt (der Server prüft ohnehin alles beim Senden, eine zweite Seite brächte nur einen weiteren Ladevorgang).

## 2026-12-01 · Öffentliche Seite aus dem Dashboard, Freigabe per Schalter

Wunsch von Maurice: aus dem Dashboard zum öffentlichen Verleih kommen und einen Gegenstand direkt öffentlich oder für FSR freigeben.

**Die Namen der Portale in der Kachel sind Links, angemeldete Mitglieder brauchen das FSR-Passwort nicht.** Grund: wer angemeldet ist, sieht in Stocks ohnehin mehr als das Portal zeigt. Verworfen: eigene Seite „Vorschau“ im Bereich der Mitglieder.

**Auf der Seite des Gegenstands je Portal eine Zeile wie in der Kachel des Dashboards** (Abzeichen „Online“ / „Offline“, Knopf „Einschalten“ / „Ausschalten“; zuerst waren es zwei Knöpfe, deren Zustand Maurice nicht erkennen konnte); ein Klick schaltet ein Portal um und lässt das andere, über denselben Endpunkt wie „Freigabe setzen“ der Liste (Protokoll je Gegenstand). Verworfen: Umweg über das Formular.

## 2026-12-01 · Öffentliche Seite (Phase 6)

Alle Annahmen der Übergabe hat Maurice am 01.12. bestätigt; Einzelheiten in [CATALOG.md](CATALOG.md).

**Eigenes Modul `catalog`, braucht den Verleih.** Die Startseite für Gäste kommt über den neuen Erweiterungspunkt `GuestHome`, damit der Kern kein Modul kennt. Angemeldete kommen auf `/` zum Dashboard; ohne Modul führt `/` zur Anmeldung. Verworfen: Startseite im Kern mit Prüfung auf das Modul.

**Freigabe als zwei Spalten am Gegenstand im Kern** (`catalog_public`, `catalog_councils`), gepflegt im Formular, in „Erfassen“ und für mehrere in der Liste. Grund: Filter und Formular des Kerns brauchen sie ohne Join; ohne Modul ignoriert `ItemInput` sie. Verworfen: eigene Tabelle im Modul.

**Gleiche Einzelstücke sind ein Eintrag** (gleicher Name ohne Groß- und Kleinschreibung, gleiche Kategorie). Mengenartikel und Boxen sind je ein Eintrag. Gegenstände in Boxen stehen nicht einzeln im Katalog, die Box zeigt sie (auch verschachtelt, Wunsch von Maurice). Verworfen: eigene „Katalogartikel“ zum Pflegen (doppelte Arbeit).

**Auswahl im Browser** (`sessionStorage` je Portal) statt Warenkorb auf dem Server. Grund: keine Sitzung und keine Daten, solange niemand etwas sendet.

**Passwort für Fachschaftsräte als Hash in den Einstellungen, gilt je Browser-Sitzung höchstens 24 Stunden** und endet, wenn sich das Passwort ändert. Verworfen: Konten für Fachschaftsräte (zu viel Pflege für ein gemeinsames Passwort).

**Spamschutz ohne Dritte:** verstecktes Feld, Mindestzeit, Grenzen je Adresse und E-Mail, Bestätigung per Mail. Die harten Grenzen zählen nur gesendete Anfragen, nicht Tippfehler. Verworfen: Captcha-Dienste (Daten an Dritte).

**Anfragen blockieren nichts.** Erst „Annehmen“ macht einen Entwurf, erst „Bestätigen“ reserviert. Nicht freie Positionen dürfen angefragt werden; beim Annehmen nimmt Stocks zuerst freie Stücke, den Rest meldet es als Warnung. Kontakte werden über die E-Mail gefunden, sonst angelegt.

**Link der Anfrage statt Konto:** ein Token (nur als Hash gespeichert) bestätigt, zeigt den Stand und führt nach der Bestätigung der Buchung zur Verleihseite. Die Ablehnungsmail hat keinen Link, weil der Token nicht wiederherstellbar ist; der Link der ersten Mail zeigt die Begründung. Verworfen: neuen Token bei Ablehnung (zwei gültige Links).

**Fachschaften unter Fachschaftsräten** (`faculties`), ein Kontakt hat eine Fachschaft und damit ihren Rat. Vertrag und Dokumente zeigen weiter den Fachschaftsrat. Die Pflege zog von Verwaltung › Einstellungen › Verleih nach Verleih › Fachschaften, weil sie zu den Kontakten gehört.

**„Aus Anfrage …“ mit Link an der Buchung** (Wunsch von Maurice): über den Erweiterungspunkt `LoanOrigins` des Verleihs, in den sich das Modul `catalog` einträgt; der Verleih kennt das Modul nicht. Die Notiz des Entwurfs nennt die Anfrage zusätzlich.

**FSR-Passwort mindestens 8 Zeichen** (Entscheidung von Maurice), Versuche 5 je Minute und Adresse und 100 je Stunde insgesamt.

**Unbestätigte und abgelehnte Anfragen werden nach 30 Tagen gelöscht** (`catalog:prune`, einstellbar), angenommene bleiben bei ihrer Buchung.

## 2026-12-01 · Offene Fragen geklärt, Aufräumen

**„Erinnerung senden“ von Hand erzwingt die E-Mail** (Entscheidung von Maurice): Schickt ein Mitglied eine Nachricht von Hand, geht die E-Mail an den Entleiher, auch wenn er sie auf der Verleihseite abgeschaltet hat (`LoanEventNotification::forcesMail()`). Push folgt weiter seinen Einstellungen. Das Fenster sagt das ausdrücklich; ohne E-Mail-Adresse warnt es, dass nur Push rausgeht. Automatische Erinnerungen folgen weiter den Einstellungen. Grund: Wer von Hand schickt, will, dass es ankommt. Verworfen: auch Push erzwingen; Einstellung immer beachten (dann käme beim Knopfdruck nichts an).

**Abholort:** Es gilt, was in den Einstellungen unter `loans.pickup_place` steht (leer: Anschrift der Organisation). Keine weitere Logik.

**Tabellen-Import gestrichen** (Entscheidung von Maurice): Der Import aus einer Tabelle (Phase 1) kommt nicht. Gegenstände kommen über „Erfassen“ ins System.

**Push-Test auf echten Geräten bleibt auf der Warteliste.** Push ist gebaut und automatisch getestet; der Test am iPhone, Android und PC folgt später.

**Keine SMS, vorerst** (Entscheidung von Maurice): Nachrichten gehen per E-Mail und Push. SMS ist Future Work und kommt vielleicht irgendwann; der Kern (`NotificationEvents`, `StocksNotification`) ist darauf vorbereitet, einen weiteren Kanal aufzunehmen.

**Neue Dev-Adresse `dev.stocks.fsr5.de`** statt `stocks-dev.proxy.sntg.eu` (Workflow `deploy-dev.yml`, `DEPLOY.md`). Runner-Gruppe und Label `stocks-dev` bleiben.

**Paketnamen `fsr5-fhaachen/stocks`** (Composer) und `@fsr5-fhaachen/stocks` (npm) statt eines persönlichen Namens.

## 2026-11-28 · Boxen immer zum Aufklappen, kein Schalter „Nach Boxen“

**Der Schalter „Nach Boxen gruppieren“ entfällt** (Entscheidung von Maurice): Boxen sind in der Liste immer zugeklappt und laden ihren Inhalt beim Aufklappen, auch mit Suche und Filtern (vorher war die Liste dann flach und „Art: Boxen“ zeigte keinen Inhalt). Ohne Suche und Filter steht der Inhalt nur unter seiner Box. Ersetzt die Einträge vom 23.11. und 26.11. (Schalter, Cookie).

## 2026-11-28 · Nachbuchen in „Erfassen“, Seite „Mengenartikel“

**„Wareneingang“ gibt es nicht mehr** (Entscheidung von Maurice): Der Name klang nach allem, was ankommt, galt aber nur für Mengenartikel. Neue Stücke eines vorhandenen Mengenartikels bucht man jetzt in „Erfassen“ („Mengenartikel nachbuchen“, Suche auch nach Name); die Seite heißt „Mengenartikel“ und zeigt, was im Eingang liegt und was unter Mindest- oder Sollmenge ist. Legt man einen Mengenartikel neu an, den es nach Barcode oder Name schon gibt, bietet „Erfassen“ das Nachbuchen an. Verworfen: umbenennen in „Mengen einbuchen“ (zwei Orte zum Erfassen), „Wareneingang für alles“ (zweiter Weg für Einzelstücke neben „Erfassen“).

## 2026-11-28 · Zahlenfelder und Abhaken für Finger

**Zahlen werden mit „−“ und „+“ eingegeben, überall** (Entscheidungen von Maurice): Kleine Zahlenfelder mit Browser-Pfeilen, rechts an den Rand gedrückt, sind am Handy und Tablet kaum zu treffen. Dafür gibt es wiederverwendbare Bausteine in `resources/js/components/ui`:

- **`UiStepper`**: Zahl mit „−“ und „+“ (mindestens 44 Pixel, mit der Maus kleiner: `[@media(pointer:fine)]`, nicht nach Bildschirmbreite, damit Tablets groß bleiben), tippen geht auch (Ziffernblock), gedrückt halten wiederholt. `v-model` folgt jedem Schritt, `@commit` kommt erst, wenn die Zahl ruht: Seiten, die jede Änderung an den Server schicken, senden so eine Anfrage für mehrere Tipper.
- **`UiCheckRow`**: Zeile zum Abhaken von Unterpunkten, der ganze Text ist die Tippfläche; Aktionen (Slot `actions`) rutschen am Handy unter den Text statt ihn zu quetschen.
- **`UiToggleButton`**: Knopf, der gedrückt bleibt (z. B. „fehlt“).
- **`UiHelpButton`**: „?“ oben rechts in einer Karte (Slot `help` von `UiCard`), öffnet ein Fenster mit Symbol, Name und Zweck jedes Knopfs und Symbols (zuerst: Inhalt einer Box). Symbol-Knöpfe ohne Text tragen dazu `title` für den Mauszeiger.

**Eine Bedeutung je Farbe** (Entscheidungen von Maurice): `UiNote` (Symbol und Text) mit `tone`, im Verleih überall gleich. **Rot** (`danger`): Mangel, Schaden, Verlust oder etwas, das nicht geht (Kollision); auch ein Mangel, der schon bei der Ausgabe vermerkt wurde („Mangel ist Mangel“, der Text sagt „bei der Ausgabe“). **Gelb** (`warning`): Hinweis ohne Schaden (ungeprüft, bleibt hier, Kontrolle per Pack-PIN, fehlte schon bei der Ausgabe). **Grün** (`success`): erledigt. Abzeichen „fehlt“ an Bestandteilen sind rot. Formularfehler bleiben am Feld. Verworfen: Farbe nach Haftung (Ausgabe gelb, Rückgabe rot), weil dieselbe Sache sonst zwei Farben hat.

Gilt auch für Verwaltung und Etiketten (Entscheidung von Maurice), nicht nur für Zählstellen. Bestandteile mit Menge 1 bekommen nur den Schalter „fehlt“, mehrere „fehlt etwas“ mit Stepper. Verworfen: Zahlenfelder behalten und nur vergrößern (Pfeile bleiben winzig, am Handy fehlen sie ganz).

## 2026-11-28 · Bestand von Mengenartikeln je Stelle

**Ein Mengenartikel hat keinen Ort mehr, sein Bestand liegt je Stelle** (Entscheidungen von Maurice, Testrunde 27.11.2026 Punkt 1). Tabelle `item_stocks`: je Gegenstand und Stelle (Standort `L<id>`, Box `B<id>` oder virtuelles Fach „Eingang“ `IN`) eine Menge und eine optionale Sollmenge. `items.quantity` ist der ganze Bestand: Summe der Stellen plus ausgegeben, vermisst und zurück, aber noch nicht eingeräumt. Alle Mengenänderungen laufen durch `StockBook` (sperrt die Zeile des Gegenstands, schreibt den Bewegungsverlauf). Grund: Kabel in drei Kisten waren drei Gegenstände mit drei Nummern; jetzt ist es einer mit einer Nummer, der an drei Stellen liegt. Verworfen: Abteilen behalten.

- **Abteilen und Zurückbuchen entfallen ganz** (`MergeItem`, Bewegung `split`/`merge` nur noch im alten Verlauf). Die Migration (`StockMigration`) führt bestehende Teile zusammen: Wurzel ist der Ursprung, ist er ausgemustert, der älteste aktive Teil (behält seine Nummer); die übrigen werden als „zusammengeführt“ ausgemustert, `merged_into_id` zeigt auf die Wurzel, ihr Scan führt dorthin (Entscheidung von Maurice).
- **Stammplatz ist nur ein Vorschlag** (Entscheidung von Maurice): fürs Einräumen nach dem Verleih und später fürs Auffüllen.
- **Buchung reserviert nur eine Anzahl, abgezogen wird bei der Ausgabe** (Entscheidung von Maurice), von der gewählten Stelle (`loan_items.source_key`) oder der einzigen. Umlagern von Stücken fragt deshalb nicht mehr nach, wenn eine Buchung damit rechnet.
- **Einräumen nach dem Verleih: der Scan entscheidet die Stelle** (Entscheidung von Maurice); vorgeschlagen wird die Stelle, von der die Stücke kamen, sonst der Stammplatz. Zurück, aber noch nicht eingeräumt, darf gleich wieder ausgegeben werden: die Ausgabe räumt diese Stücke dann an der Quelle ein. Gefundene vermisste Stücke landen im Eingang.
- **Ganz verbraucht heißt nicht ausgemustert**: ein Mengenartikel mit 0 Stück bleibt, damit er wieder aufgefüllt werden kann. Ausmustern als Ganzes geht weiter über „Ausmustern“ ohne Menge.
- **Das Formular ändert die Menge nicht mehr**; sie folgt den Stellen (Wareneingang, „+“ aus dem Eingang, Verbraucht, Ausmustern). Ein eigenes Zählen gibt es nicht (Entscheidung von Maurice): ein falsch erfasster Bestand wird über Ausmustern oder Wareneingang korrigiert.

## 2026-11-27 · Barcode der Verpackung beim Erfassen

**Nur kostenlose Quellen, UPCitemdb zuerst** (Entscheidungen von Maurice): UPCitemdb (Free-Plan) kennt Technik am besten, Open Food Facts und Open Products Facts eher Verbrauchsmaterial. Verworfen: EAN-Search (bezahlt, ohne Produktbilder), Go-UPC und Barcode Lookup (bezahlt).

**Bilder auch von UPCitemdb, vom Server heruntergeladen** (Entscheidung von Maurice). Die Bedingungen von UPCitemdb verlangen keine Namensnennung, die Rechte an den Shop-Bildern liegen aber bei Shops und Herstellern; Stocks merkt sich deshalb Quelle und Host je Foto (`item_photos.source_host`), damit sich Bilder eines Shops finden und entfernen lassen. Bilder von Open Food Facts stehen unter CC BY-SA und tragen Urheber und Lizenz.

**Quellenangaben so unauffällig wie erlaubt** (Entscheidung von Maurice): eine kleine Zeile unter dem Treffer, ein kleines „©“ am Foto, nichts in Listen und auf Etiketten.

**EAN am Gegenstand, Vorschläge abwählbar, abschaltbar in den Einstellungen; die Seite „Scannen“ erkennt EANs nicht** (Entscheidungen von Maurice).

**Treffer 30 Tage im Cache, „nichts gefunden“ einen Tag**: schont das Tageslimit von UPCitemdb, ein unbekanntes Produkt wird am nächsten Tag neu gesucht.

## 2026-11-27 · Geführtes Erfassen

**Neue Gegenstände entstehen in einem geführten Ablauf mit Druck am Ende** (Entscheidungen von Maurice, siehe [INVENTORY.md](INVENTORY.md#erfassen)): Einstieg über die Navigation, Schritte Daten → Bilder → Ort (→ Stammplatz) → Etikett → Übersicht, ein Knopf „Erstellen und drucken“. Grund: Beim Einpflegen vieler Gegenstände auf der Live-Instanz war Anlegen und danach Drucken auf einer anderen Seite zu mühsam. Verworfen: das Formular um einen Druckknopf erweitern (bleibt eine lange Seite ohne Führung).

- **Stammplatz** standardmäßig gleich dem Ort; ohne Häkchen ein eigener Schritt, damit nie zwei Scanner auf einer Seite stehen.
- **Übersicht** zeigt das Etikett nur an; ändern heißt einen Schritt zurück.
- **Etikettiert** nur nach Direktdruck oder mit dem Häkchen „Etikett wurde aufgeklebt“ (Vorgabe aus); anders als auf der Druckseite zählt ein heruntergeladenes Bild nicht. Ohne `labels.print` wird nur angelegt.
- **Anzahl gleicher Stücke** nur für Einzelstücke; Mengenartikel bleiben ein Gegenstand.
- **Keine Etiketten auf Vorrat** im Ablauf (sie tragen keinen Namen), **kein Kiosk** in dieser Runde.
- **Untere Leiste am Handy mit fünf Plätzen**, mehr nie; die Symbole werden nur bei fünf Plätzen kleiner.
- Kleinere Festlegungen (Recht `inventory.edit`, höchstens 50 Stücke, was „Nächster Gegenstand“ behält, Runde im `sessionStorage`, `capture_key` gegen doppeltes Anlegen) hat Maurice im Übergabedokument bestätigt.

## 2026-11-27 · Mengenartikel im Verleih ohne Abteilen

**Ein Mengenartikel wird für eine Buchung nicht mehr abgeteilt** (Entscheidung von Maurice). Die Zeile hält fest, wie viele draußen (`quantity`), zurück (`returned_quantity`) und vermisst (`missing_quantity`) sind; der Gegenstand behält Bestand, Ort und Nummer. Grund: Ein verliehener Teil liegt nirgends und braucht keine eigene Nummer; das Abteilen brauchte Sonderwege (Rückgabe-Scan über den Ursprung, Zurückbuchen beim Einräumen, Rückbuchen vor der Ausgabe, vermisste Teile) und erzeugte Nummern ohne Etikett. Der Kern erfährt über `ItemAwayProvider::awayQuantities()`, wie viele Stücke weg sind, und begrenzt Umlagern einer Teilmenge, Verbrauchen und Ausmustern darauf. Eine beschädigte Teilmenge bleibt eine Notiz am Mangel (Entscheidung von Maurice). Einräumen bestätigt den Ort per Scan, ein anderer Ort wird abgelehnt (Entscheidung von Maurice). Die Migration bucht bestehende abgeteilte Teile in ihren Ursprung zurück (ausgemustert als „zusammengeführt“, Nummer bleibt) und entfernt `issued_item_id`. Verworfen: Abteilen behalten und nur `label_printed_at` beim Teil leeren.

**Abgeteilte Teile gelten als unetikettiert.** Beim Umlagern einer Teilmenge kopierte `replicate()` `label_printed_at` mit; der Teil fehlte im Filter „noch nicht etikettiert“.

## 2026-11-25 · Schnellere Tests

**Die Tests nutzen eine SQLite-Datei statt `:memory:`** (`database/testing.sqlite`, angelegt von `tests/bootstrap.php`). Mit `:memory:` migriert `RefreshDatabase` vor jedem Test neu, bei über 450 Tests und allen Migrationen von Kern und Modulen der größte Grundaufwand; mit einer Datei migriert es einmal je Lauf und rollt jeden Test in einer Transaktion zurück. Verworfen: Schema-Dump (muss bei jeder Migration neu erzeugt werden).

**Ein Generator-Lauf je Demo-Test** (Wunsch von Maurice: CI zu langsam). Ein Lauf des Demo-Generators dauert mehrere Sekunden; die neun Demo-Tests riefen ihn elfmal auf, gut 40 % der Laufzeit. Jetzt prüft je Datei ein Test alles an denselben Daten (Kern und Kiosk: ein Lauf in einer Transaktion für den Vergleich gleicher Startwert, ein zweiter bleibt für die übrigen Prüfungen; Verleih: ein Lauf), zusammen fünf Läufe. Der Vergleich nutzt jetzt den Standard-Startwert statt 7. Verworfen: Tests parallel mit paratest (neue Abhängigkeit, erst wenn es noch nicht reicht).

## 2026-11-25 · Klon auf einem Windows-Laufwerk

**Mit dem Klon auf einem Windows-Laufwerk (z. B. `P:`) gilt Weg C1** (Entscheidung von Maurice): PHP und Node nativ, nur MariaDB, Redis und MinIO in Docker. `./vendor/bin/sail` scheitert dort, weil WSL den Pfad nicht übersetzen kann; ein Container, der die App direkt von diesem Laufwerk ausführt, ist spürbar langsamer als `php artisan serve` nativ, weil er jede Datei über die Freigabe von Docker Desktop liest. `WWWUSER`/`WWWGROUP` haben in `docker-compose.sail.yaml` die Vorgabe 1000, damit `docker compose` ohne Sail nicht an einer leeren Gruppen-ID scheitert. Verworfen: eigener Weg „Docker aus PowerShell“ mit `sail.ps1` (zu langsam), `vendor/` in einem Docker-Volume (IDE sieht die Pakete nicht mehr).

## 2026-11-24 · Version und „Update verfügbar“ im Menü

**Die Version kommt aus dem Image** (`STOCKS_VERSION`, Build-Argument der Workflows): der Tag des Releases oder `dev-<commit>`. Einzige Quelle sind die Git-Tags; `package.json` und `composer.json` bleiben unberührt. Verworfen: Version von Hand in einer Datei pflegen.

**Neueres Release fragt der Scheduler alle 30 Minuten bei GitHub ab** (`stocks:update-check`, Entscheidung von Maurice), das Menü liest nur den Cache und wartet nie auf das Netz. Fehler beim Abruf behalten den letzten Stand. Drafts und Pre-Releases zählen nicht, dev-Stände bekommen nie einen Update-Hinweis. Ohne Token reichen 60 Abfragen pro Stunde. Verworfen: Abfrage im Browser (jeder Besucher fragt GitHub).

**Version für alle, „Update verfügbar“ nur mit `settings.manage`**; nur eine Zeile „Stocks“, keine Modulversionen (Module gehören zum selben Release); der Knopf öffnet das Release auf GitHub. Sitzt in der Seitenleiste zwischen Abmelden und Impressum/Datenschutz, am Handy im Menü „Mehr“, nicht am Kiosk (Entscheidungen von Maurice).

## 2026-11-24 · Keine Mails im Debug-Modus

**Mit `APP_DEBUG=true` verlässt keine Mail den Server** (Entscheidung von Maurice). Vorher stellte `MailSettings::apply()` auf SMTP um, sobald in den Einstellungen ein Mailserver eingetragen war, und überstimmte damit `MAIL_MAILER=log`; stocks-dev schickte deshalb echte Mails. Jetzt setzt `MailSettings::blockSendingInDebug()` im Debug-Modus `mail.default` auf `log`: beim Start (Konsole, Scheduler) und in `apply()` (Requests, Queue). Der Mailserver wird trotzdem vorbereitet, damit die Verbindungsprüfung weiter geht. Ausnahme nur ausdrücklich mit `MAIL_SEND_IN_DEBUG=true`, etwa zum Prüfen des Mail-Designs; die Tests setzen es, damit sie den Mailaufbau prüfen können. Push bleibt im Debug-Modus an. Verworfen: Kopplung an `APP_ENV` (dev läuft mit `production`).

## 2026-11-24 · Dev-Instanz über GitHub Actions statt GitLab

**GitLab fällt weg** (Entscheidung von Maurice). Der Pull-Mirror braucht eine GitLab-Lizenz, und zwei CI-Systeme bauten jeden Push auf `dev` doppelt. Jetzt baut `deploy-dev.yml` das Image auf einem GitHub-Runner nach `ghcr.io` und ein **self-hosted Runner auf dem Dev-Server** spielt es ein ([DEPLOY.md](DEPLOY.md)). Der Server bleibt ohne eingehende Verbindung. Der Runner steckt in einer Runner-Gruppe, die nur `deploy-dev.yml` auf `dev` ausführen darf, weil das Repository öffentlich ist. Verworfen: Timer auf dem Server, der `:dev` holt (kein Status in GitHub), SSH über NetBird von GitHub aus (Setup-Key als Secret, mehr bewegliche Teile).

**Deploy in `/opt/stocks`, Compose-Projekt `stocks`** (24.11.). Dort lief die Dev-Instanz schon von Hand; gleicher Ordner und Projektname heißt gleiche Volumes, also kein Umzug von Datenbank und Fotos. Verworfen: neuer Ordner `/opt/stocks-dev` mit Dump und Import.

**Kein automatisches Wiederholen** (Entscheidung von Maurice). Ein fehlgeschlagener Lauf bleibt fehlgeschlagen. Kein bauender Workflow hat einen Zeitplan; `concurrency` sorgt dafür, dass ein neuer Push einen alten Lauf ersetzt statt ihn zu stapeln.

**`docker-release.yml` ohne `pozetroninc/github-action-get-latest-release`.** Die Action brach mit „No valid releases“ ab, wenn es nur Drafts oder Pre-Releases gab. Jetzt entscheidet der Workflow selbst: Tag des Releases immer, `:latest` nur wenn es kein Pre-Release ist und `releases/latest` genau dieses Release liefert.

## 2026-11-23 · Review Phase 5 (Code-Review und Rückmeldungen von stocks-dev)

Gehört zu Phase 5, keine neue Phase. Entscheidungen von Maurice vom 15.11. und 23.11.2026; Plan: Übergabedokument „Stocks – Review Phase 5“.

**Zwei Logos.** Das bisherige Logo ist das für dunkle Hintergründe. Neu ein Logo für helle Hintergründe, im hellen Modus überall und als Icon auf dem Home-Bildschirm; ohne helles Logo ein weißes „S“ auf der Akzentfarbe. Das Druck-Logo bleibt getrennt. Verworfen: ein Logo automatisch einfärben.

**Archiv nur von Hand, eigenes Recht `loans.archive`.** Archivierbar sind abgeschlossene, mit Mängeln abgeschlossene und stornierte Buchungen; Zurückholen geht. Das Archiv nimmt sie nur aus der Buchungsliste; Verlauf, Kontaktseite, Kalender, Dashboard und Verleihseite bleiben. Verworfen: automatisch nach einer Frist.

**Kontakte auch mit Buchungen löschen, Recht `loans.contacts.delete`.** Der Name (mit Fachschaft) bleibt als Text an Buchungen und Veranstaltungen, E-Mail, Telefon, Anschrift und Notiz gehen verloren, auch aus dem Protokoll. Nicht bei offener Buchung (ein Entwurf ist offen). Kein Papierkorb. Verworfen: Kontakt nur „anonymisieren“ und behalten.

**Gebäude als optionale Stufe** zwischen Adresse und Raum; je Gebäude „Im Code zeigen“ (Vorgabe aus, damit ein neues Gebäude keine Codes ändert). Alte Codes werden nach einer Änderung nicht aufgelöst, Etiketten werden neu gedruckt. Verworfen: Einstellung für die ganze Instanz, Weiterleitung alter Codes.

**Testdruck im Editor mit erfundenen Daten** (Code TEST), zählt nicht als gedruckt. **Mails im Design der App**, immer hell, mit Druck-Logo.

**„Ohne Platz“ ohne ausgegebene Gegenstände** (23.11.). Zurück, aber nicht eingeräumt, und vermisst bleiben dort. Umgesetzt als Erweiterungspunkt `ItemAwayProvider`, weil der Kern den Verleih nicht kennt. Verworfen: eigene Spalte „unterwegs“ am Gegenstand.

**„Nach Boxen gruppieren“ als Schalter** in „Gegenstände“ und „Ohne Platz“ (23.11.), je Gerät und Liste gemerkt; Boxen aufklappbar, bei Suche und Filtern flach. Verworfen: Gruppierung als Vorgabe.

**Gruppierung doch als Vorgabe, Wahl als Cookie** (26.11., v0.1.1). „Nach Boxen gruppieren“ ist an, bis man es auf einem Gerät ausschaltet; die Wahl liegt in einem Cookie, das der Server setzt und liest, damit schon die erste Seite richtig kommt. Verworfen: weiter `localStorage` (die Seite lud erst flach und dann gruppiert).

**Vorschaubilder für Fotos auf dem Server** (26.11., v0.1.1). Zu jedem Foto ein JPEG bis 256 Pixel neben dem Foto; die Migration erzeugt sie für vorhandene Fotos, fehlende entstehen beim ersten Abruf. Die Fotos selbst bleiben, wie der Browser sie hochgeladen hat (1600 Pixel). Grund: Listen und der Inhalt großer Boxen luden sonst je Zeile ein volles Foto.

**Direktdruck am iPhone über Bluefy** (26.11., v0.1.1). Safari und alle Browser auf iOS haben kein Web Bluetooth; der Browser Bluefy hat es. Stocks zeigt dort einen Hinweis mit Link zum App Store. Verworfen: Safari-Erweiterung WebBLE mit Polyfill (Beta, neues Paket), eigene App.

**Betrieb:** Akzentfarbe nur aus den Einstellungen (vorher von `app.css` je nach Ladereihenfolge überschrieben); Mailserver-Status prüft der Scheduler alle 5 Minuten; `queue:work --memory=512`; `pint --test` in der CI; `TRUSTED_PROXIES` mit Vorgabe `*`, in Produktion die Adresse des Proxys; alte Images nach einer Woche löschen; Palette-PNGs behalten ihre Transparenz.

## 2026-11-12 · Dev-Instanz über GitLab CI/CD (abgelöst am 2026-11-24)

**GitLab spiegelt GitHub, der Runner läuft auf dem Dev-Server** (Entscheidung von Maurice). Jeder Push auf `dev` baut ein Image je Commit ins GitLab-Registry und startet es mit Docker Compose in `/opt/stocks-dev` ([DEPLOY.md](DEPLOY.md)). Grund: Der Server ist nur über NetBird erreichbar. Der Runner verbindet sich ausgehend, die Pipeline braucht deshalb keinen SSH-Zugang. Verworfen: SSH-Deploy von einem Shared Runner, nur Deploy des GitHub-Images (`ghcr.io/…:dev`).

**`STOCKS_IMAGE` in `docker-compose.yaml`**, Vorgabe bleibt `ghcr.io/fsr5-fhaachen/stocks:latest`. Der Deploy setzt das Image des Commits; Zurückrollen heißt, einen alten Deploy neu zu starten.

## 2026-11-12 · E-Mails an Mitglieder nur nach Einschalten

**Mitglieder schalten E-Mails selbst ein** (Wunsch von Maurice: sonst wird man zugespamt). Die Nachrichten des Verleihs an Mitglieder (Chat, Verlängerung angefragt, Überfällig) sind per Mail vorab aus; Push bleibt vorab an, weil er ohnehin nur auf selbst eingeschaltete Geräte kommt. Entleiher bekommen weiter alles vorab. Hat keiner der Beteiligten Mail oder Push, bekommt niemand die Nachricht (Menü-Zähler und Dashboard zeigen sie); die Kontaktadresse springt wie bisher nur ein, wenn es gar keine Beteiligten gibt. Verworfen: Kontaktadresse als Rückfall, auch Push vorab aus.

## 2026-11-12 · Review von Phase 5

**Erinnerungen hängen am Termin.** Das Protokoll merkt sich, um welche Abholung bzw. Rückgabe es ging (`loan_notifications.due_at`). Grund: Nach einer Verlängerung kam sonst keine Rückgabe-Erinnerung und keine Überfällig-Stufe mehr. Verworfen: Protokoll bei jeder Verlängerung leeren (es soll vollständig bleiben).

**Limits der Verleihseite je Adresse und Buchung.** Viele Entleiher teilen sich eine Adresse (Hochschul-WLAN); 60 Abfragen je Minute und Adresse reichten dann für etwa fünf offene Seiten. Gegen das Durchprobieren von Links gibt es zusätzlich 600 je Adresse.

**Zurückgekommene Teilmengen bucht die Ausgabe selbst zurück** (Entscheidung von Maurice; abgelöst am 27.11.2026, Mengenartikel werden nicht mehr abgeteilt). Sie zählen schon vor dem Einräumen als frei; fehlt dem Ursprung Menge, holt die Ausgabe sie wie beim Einräumen zurück. Verworfen: erst nach dem Einräumen frei, oder nur ein Hinweis bei der Ausgabe.

**Offene Verlängerungsanfragen erledigen sich** bei Rückgabe oder Storno (Status `done`, Chat-Eintrag, keine Mail; Entscheidung von Maurice). Verworfen: automatisch ablehnen mit Mail, stehen lassen.

**Mängel auf der Verleihseite erst nach dem Buchen**, mit Notiz wie auf dem Rückgabebeleg (Entscheidung von Maurice). Während der Rückgabe kann sich eine Markierung noch ändern.

**QR-Code der Verleihseite bleibt auf allen PDFs** (Entscheidung von Maurice). Wer eine Papierkopie weitergibt, gibt den Zugang mit; dagegen hilft „Neuer Link“ auf der Buchung.

## 2026-11-12 · Rückmeldungen zu Phase 5

**Hintergrund-Abfragen werden nicht zur „vorigen Seite“.** Json-GETs (Live-Update, Chat, Nachschlagen) gelten als Ajax (Middleware `KeepPreviousPage` vor der Session), sonst landete `back()` nach einem Formular auf dem Json („All Inertia requests must receive a valid Inertia response“). Verleihseite und Buchung leiten nach ihren Aktionen zusätzlich fest auf ihre Seite.

**Teil einer Box zurücklassen.** Ein wieder offener Inhalt einer abgehakten Box bleibt hier, statt die Ausgabe zu blockieren; er kommt aus der Box und steht danach am Platz der Box (Entscheidung von Maurice, Variante A; verworfen: „Ohne Platz“). Das gilt auch für etwas, das nach dem Abhaken in die Box gelegt wurde; der Hinweis „bleibt hier“ steht vor dem Unterschreiben an der Zeile. Verworfen: wie bisher die Ausgabe ablehnen.

**Frühe Abholung prüft nur, was mitgeht.** Der Rest und nicht Abgehaktes zählen nicht; der Schritt Material nennt die Kollision schon an der Zeile.

**Teilrückgabe gibt frei.** Ein zurückgegebenes Teil einer Box, die noch draußen ist, und zurückgegebene, noch nicht eingeräumte Teile eines Mengenartikels zählen wieder als frei.

**Seeden verschickt nichts.** Was direkt danach fällig wäre, steht als „Demo, nicht verschickt“ im Protokoll; die Warteschlange wird geleert. Spätere Ereignisse verschicken normal (Entscheidung von Maurice; verworfen: mit Demo-Daten nie an Kontakte).

**Badge im Menü unter dem Titel**, damit längere Titel wie „Benachrichtigungen“ ihn nicht verdecken.

## 2026-11-12 · Phase 5 (Verleihseite und Nachrichten)

**Schlüssel der Verleihseite berechnet statt als Hash gespeichert.** HMAC-SHA-256 aus `APP_KEY`, Buchung und einer Versionsnummer, 32 Byte. Grund: Mit nur einem Hash in der Datenbank könnte Stocks den Link nicht erneut in Mails und auf PDFs schreiben. Neu ausstellen erhöht die Version. Folge: Ein neuer `APP_KEY` macht alle Links ungültig. Verworfen: Hash in der Datenbank (Gesamtplan).

**Link gilt während der ganzen Leihe, danach 30 Tage** (`loans.page_days_after_close`, Entscheidung von Maurice). Gezählt ab Abschluss, Storno oder dem Abschluss der Mängel.

**Dokumente ohne E-Mail-Code, Kontaktdaten sichtbar.** Wer den Link hat, lädt die PDFs und sieht Telefon, E-Mail und Anschrift beider Seiten, für den FSR die zentrale Nummer (`organization.phone`) und die beteiligten Mitglieder mit Namen (Entscheidungen von Maurice). Gegenmittel sind Sperren und Neu ausstellen.

**Drei Reiter Chat, Übersicht, Material, Aussehen wie Stocks** (Rückmeldungen zum Entwurf): Komponenten des Kerns, Pack-PIN in einer Zeile mit Auge und Stift, Dokumente wie auf der Buchung, Chat wie ein Messenger, der auf den Bildschirm passt.

**Empfänger im FSR sind die Beteiligten.** Wer angelegt, ausgegeben oder im Chat geantwortet hat, mit aktivem Konto und `loans.manage`, nach eigener Einstellung. Abgeschaltet heißt abgeschaltet; `legal.contact_email` nur, wenn es keine aktiven Beteiligten gibt (Entscheidung von Maurice). Verworfen: alle mit `loans.manage`.

**Einstellungen je Ereignis und Kanal.** Mitglieder im Profil, Entleiher auf der Verleihseite (an der Buchung, gilt für alle mit dem Link). Bestätigung, Ausgabe, Rückgabebeleg und Überfällig kommen immer per Mail.

**Push über die Web-App, für Mitglieder und Entleiher.** Paket `laravel-notification-channels/webpush`, Service Worker nur für Push, VAPID-Schlüssel nur aus der `.env`. Die Verleihseite hat ein eigenes Manifest je Buchung, damit sie am iPhone als eigene App auf den Home-Bildschirm kommt. Push-Endpunkte nur von bekannten Diensten. Der Test auf echten Geräten steht noch aus (siehe unten).

**Helfer im Kern statt im Verleih.** `NotificationEvents` (Erweiterungspunkt), `StocksNotification` (Basisklasse), Protokoll über `sent()`; dazu `stocks:notify-test` und ein Knopf im Profil (Entscheidung von Maurice: beides). Grund: Anfrage-Website und SMS nutzen ihn später.

**Erinnerungen per Protokoll entdoppelt.** `loans:remind` läuft alle 15 Minuten und schickt, was in `loan_notifications` fehlt. Vor jeder Erinnerung steht eine Zeile „ausgelöst“, auch wenn niemand sie bekommt (alles abgeschaltet, keine Adresse); sonst käme sie alle 15 Minuten neu.

**Chat-Nachrichten gebündelt** (eine Benachrichtigung je 15 Minuten und Seite, solange nichts gelesen wurde), über einen Cache-Schlüssel, den das Lesen löscht.

**Abholort als Einstellung** (`loans.pickup_place`, leer: Anschrift der Organisation), **Zusatztexte je Nachricht** statt frei gestalteter Mails. Abholort und SMS entschieden am 01.12.2026 (siehe dort).

**Kein Webpush ohne Paketquelle in der Entwicklungsumgebung:** Packagist war aus der Cloud nicht erreichbar; `composer.lock` wurde aus den Quellen auf GitHub mit denselben Adressen wie bei Packagist erzeugt (9 neue Pakete, keine bestehenden geändert). `php-http/discovery` bringt ein Composer-Plugin mit, das in `allow-plugins` abgeschaltet ist; es wird nicht gebraucht.

**Ergebnis des Push-Tests auf echten Geräten:** auf der Warteliste (01.12.2026). Geprüft wird auf der Dev-Instanz iPhone (vom Home-Bildschirm), Android und PC (Profil › „Push auf diesem Gerät einschalten“, „Testbenachrichtigung senden“). Ergebnis hier eintragen.

## 2026-11-12 · Review von Phase 3 und 4

**Doppelt gesendete Vorgänge laufen einmal.** Ausgabe, Rückgabe, Prüfung, Mängel abschließen, Einräumen und „Wieder da“ sperren ihre Zeile in der Transaktion und prüfen den Stand dort neu. Was erst prüft und dann reserviert, läuft nacheinander über eine Cache-Sperre (`Availability::exclusively()`), weil zwei Entwürfe für denselben Gegenstand keine gemeinsame Zeile haben. Grund: Doppeltipp am Tablet und wiederholte Anfragen ergaben zwei Verträge und doppelte Bewegungen. Verworfen: nur den Knopf in der Oberfläche sperren.

**Nach der Ausgabe stehen Art, Personen und Zeitraum fest.** Änderbar bleiben Anlass, Notiz, Veranstaltung (Entscheidung von Maurice). Grund: Der Vertrag nennt die Person; eine nachträgliche Umstellung auf Eigenbedarf hätte die Rückgabe ohne Unterschrift erlaubt.

**Unterschriebene Dokumente nur mit Ausgeben oder Verwalten.** Vertrag, Listen, Belege und Unterschriftsbilder sehen `loans.issue` und `loans.manage` (Entscheidung von Maurice). Grund: Sie enthalten Anschrift und Telefon, die `loans.view` schon auf der Seite nicht sieht.

**Gebuchtes Material: Rückfrage statt Sperre.** Ausmustern, Verbrauchen, Abteilen und ein Schadenszustand fragen nach, wenn eine bestätigte Buchung oder ein Rest damit rechnet, und gehen nach „Ja, trotzdem“ durch (Entscheidung von Maurice). Die Rückfrage sitzt in den Controllern, nicht in den Actions, damit der Verleih seine eigenen Buchungen ohne Rückfrage bearbeitet. Verworfen: Sperre wie bei ausgegebenem Material, nur Anzeige.

**Rest und nicht abgeholte Buchung geben nach dem Rückgabetermin frei.** Ein nie ausgegebener Rest und eine nie abgeholte bestätigte Buchung reservieren nach `return_at` nichts mehr; der Rest lässt sich dann nur streichen, die Buchung stornieren, beides oder ein neuer Zeitraum (Entscheidung von Maurice). „Nicht abgeholt“ ist kein neuer Status, sondern ergibt sich aus Status und Termin, wie „überfällig“. Überfällig ist eine Buchung nur, solange etwas draußen ist. Verworfen: automatisch streichen oder stornieren, weiter reservieren.

**Pack-PIN: Wartezeit statt Sperre.** Fünf falsche PINs lassen das Feld der Box 15 Minuten warten, je Box und Adresse; die PIN muss niemand neu setzen (Entscheidung von Maurice). Grund: Die Dauersperre konnte jeder ohne Konto auslösen.

**Kiosk: Koppeln meldet ab, Link bleibt wiederverwendbar.** Koppeln beendet eine normale Anmeldung im Browser des Tablets (Entscheidung von Maurice). Kein Abmelden beim Sperren und kein Einmal-Link: Am PC mit Kiosk im selben Browser soll die eigene Anmeldung bleiben, und ein Gerät neu zu koppeln bleibt einfach.

**Prüfsumme bleibt, wie sie ist.** Sie liegt neben dem Inhalt und zeigt nur versehentliche Änderungen, keine absichtliche mit Datenbankzugriff. Für einen Verein reicht das; eine Signatur mit Schlüssel außerhalb der Datenbank wäre der nächste Schritt.

## 2026-11-14 · Rückmeldungen zu Phase 4

**Teilausgabe statt Pflicht zum vollständigen Abhaken.** Was bei der Ausgabe nicht abgehakt ist, bleibt als Rest; weniger Stück eines Mengenartikels teilen die Position. Der Rest wird später nachausgegeben (eigene Materialliste „Nachtrag“ mit Unterschriften, der Leihvertrag gilt weiter) oder gestrichen. Eine Teilausgabe ist kein Mangel. Grund: Oft wird in Etappen abgeholt oder etwas fehlt kurzfristig (Wunsch von Maurice). Jede Zeile weiß, wann und mit welcher Materialliste sie ging (`loan_items.issued_at`, `issue_document_id`). Verworfen: Rest verfällt automatisch, oder eine zweite Buchung für den Rest.

**Mängel schon bei der Ausgabe.** Beschädigt, verschmutzt oder unvollständig wird an der Zeile vermerkt (mit Notiz und Fotos; beschädigt ändert den Zustand) und auf Wunsch zurückgehalten. Der Mangel steht auf der Materialliste und bei der Rückgabe, damit niemand für einen vorhandenen Mangel geradesteht. „Unvollständig“ gibt es seitdem auch bei der Rückgabe. Die Folgen eines Mangels für den Gegenstand liegen in einer Action (`RecordDefect`) für Ausgabe und Rückgabe.

**Ausgabe und Rückgabe in Schritten, überall.** Ein Strahl oben zeigt die Schritte (Ausgabe: Material, Person, Dokumente, Unterschriften; Rückgabe: Material, Übersicht, Unterschriften); Unterschriften gibt es erst, wenn das Material abgehakt ist. Grund: klare Reihenfolge, niemand unterschreibt für Material, das noch nicht gezählt ist. Gilt für PC, Handy und Kiosk, weil es dieselben Seiten sind. Verworfen: alles auf einer Seite (bisher) und Schritte nur am Kiosk (zwei Abläufe).

**Kiosk-Startseite nach Aufgaben.** Nach üblichen Selbstbedienungs-Terminals: eine Frage („Was möchtest du tun?“), eine Kachel je Aufgabe mit einem Satz und der Zahl, wie viel zu tun ist, gruppiert nach Bereich; „Zurück“ und „Startseite“ immer in der Kopfzeile. Verworfen: Kacheln nur mit Titel.

## 2026-11-14 · Phase 4

**Der Kiosk ist ein Modul.** Gerätekopplung, Sperrbildschirm, Kiosk-Sitzung und Geräteverwaltung liegen in `modules/Kiosk` und lassen sich ausschalten. Im Kern bleiben die PIN der Konten (Spalte, Regel, Zurücksetzen) und die Oberfläche als Begriff. Grund: Viele Fachschaften brauchen kein Tablet; der Gesamtplan zählt den Kiosk zu den Modulen. Verworfen: Kiosk weiter im Kern (Phase 0).

**Eine Oberfläche statt eigener Kiosk-Seiten.** Der Kiosk nutzt dieselben Controller, Actions und Seiten wie PC und Handy, unter `/kiosk` und mit eigenem Layout. Welche Routen es dort gibt, steht je Modul in `routes/kiosk.php` (Liste des Erlaubten); Rechte gelten wie am PC. Seiten bauen ihre Adressen mit `url()` aus `useSurface()`, ein Test sucht feste Adressen. Grund: Jeder Vorgang hat so genau eine Umsetzung; eigene Kiosk-Seiten wären bei jeder Änderung nachzuziehen und liefen auseinander. Verworfen: eigene Kiosk-Controller und -Seiten je Vorgang (Phase 0, Beispielmodul), und alle Routen automatisch auf den Kiosk spiegeln (dann wären Einstellungen und Löschen am Tablet erreichbar).

**Die Person am Kiosk ist für die Anfrage angemeldet.** Die Middleware `kiosk` setzt die entsperrende Person mit `Auth::setUser()` nur für diese Anfrage und vergisst sie danach; in der Sitzung steht weiter nur die Kiosk-Sitzung. So sehen Controller, `can:`, Actions und Änderungsprotokoll `$request->user()` wie am PC, und die PIN öffnet trotzdem nicht das übrige Stocks. Unter Octane setzt `FlushAuthenticationState` die Wächter ohnehin je Anfrage zurück. Verworfen: das Request-Attribut `kioskUser` in jedem Controller abfragen.

**Nach einem Vorgang zur Startseite.** Ausgabe, Rückgabe und Prüfung enden über `Surface::finish()` auf `/kiosk/done`; dort geht der Kiosk zur Startseite oder sperrt (Einstellung `kiosk.lock_after_task`). Vorgabe seit den Rückmeldungen zu Phase 4: Startseite, weil oft mehrere Vorgänge hintereinander kommen (Wunsch von Maurice); vor fremder Nutzung schützt die Sperrzeit ohne Bedienung. Zuerst war sperren die Vorgabe. Die Sperrzeit ohne Bedienung ist einstellbar (30 bis 3600 Sekunden) und steht als Restzeit in der Kopfzeile.

**Plattform je Gerät statt Browsererkennung.** Ein Gerät ist Android-Tablet, iPad, PC oder anderes Gerät. Danach richten sich Direktdruck (iPad: nur Bild für die Niimbot-App) und der Hinweis zum Vollbild. Grund: Geräte stehen fest an ihrem Platz, die Angabe ist zuverlässiger als die Kennung des Browsers. „Anderes Gerät“ lässt den Browser entscheiden.

## 2026-11-11 · Rückmeldungen zu Phase 3

**Mailserver in den Einstellungen statt in der `.env`.** Wer Stocks betreibt, soll den Mailserver ohne Zugang zum Server ändern können. Das Passwort liegt mit `APP_KEY` verschlüsselt in `settings`, die Umgebung bleibt als Rückfall. Der Status im Menü kommt aus dem Cache (5 Minuten), damit keine Seite auf den Mailserver wartet. Verworfen: nur `.env` (Wunsch von Maurice), Status bei jedem Seitenaufruf prüfen (zu langsam).

**Vermisst statt sofort verloren.** Was bei der Rückgabe fehlt, bleibt im Bestand, aber ohne Ort und gesperrt für Buchungen, bis es wieder auftaucht („Wieder da“) oder beim Abschließen der Mängel als verloren ausgemustert wird. Grund: Meist taucht etwas ein paar Tage später auf; eine abgeschlossene Buchung soll aber keinen Bestand im Nirgendwo zurücklassen. Verworfen: sofort ausmustern (dann ist ein Fund ein neuer Gegenstand) und „Mängel abschließen“ als reine Notiz (Bestand bleibt falsch).

**Eine Box hakt ihren Inhalt mit ab.** Bei Ausgabe und Rückgabe hakt eine abgehakte Box ihren Inhalt ab, der letzte Inhalt die Box; „Alles vollständig“ und `complete-box` entfallen. Ausnahmen: eine ungeprüft zurückgekommene Box und die spätere Prüfung, dort zählt jede Zeile einzeln.

## 2026-11-11 · Phase 3

**Inhalt einer Box als Zeilen statt als JSON.** Bei der Ausgabe wird der Inhalt jeder Box zu eigenen Zeilen in `loan_items` mit `parent_id`. So lässt sich jeder Gegenstand der Box bei Ausgabe, Rückgabe und Prüfung einzeln abhaken, mit Mangel vermerken und sperren, mit denselben Spalten wie eine Position. Verworfen: `loan_items.contents` als JSON (stand im Detailplan).

**PDFs entstehen beim Herunterladen aus dem eingefrorenen Inhalt.** Gespeichert werden je Dokument der Inhalt (`snapshot`) und seine SHA-256-Prüfsumme; das PDF rendert dompdf daraus bei jedem Download. Grund: Das PDF zeigt so immer genau das Unterschriebene, es gibt keine zweite Kopie, die abweichen kann, und Ausgabe und Rückgabe hängen nicht an S3. Verworfen: PDFs bei der Ausgabe auf S3 ablegen (Detailplan). Nur das Foto eines auf Papier unterschriebenen Blatts liegt auf S3.

**Unterschriften als Bild in der Datenbank.** Ein PNG der Unterschrift hat wenige Kilobyte und liegt als Data-URI in `loan_signatures.image`. Verworfen: `image_path` auf S3 (Detailplan), aus demselben Grund wie oben.

**„Verschmutzt“ als Verlaufseintrag ohne neuen Zustand.** Fotos hängen nach dem Detailplan an einer Zustandsänderung. Für „verschmutzt“ schreibt die Rückgabe einen Eintrag mit gleichem altem und neuem Zustand, damit Notiz und Fotos im Verlauf des Gegenstands stehen. Verworfen: eigene Tabelle für Fotos von Mängeln.

**Ausgabe über `MoveItem::takeAway()`.** (Seit 27.11.2026 nur für Einzelstücke und Boxen; Mengenartikel behalten ihren Ort.) Der Kern bekommt eine Methode, die einen Gegenstand ohne neuen Ort wegnimmt und bei Mengen abteilt, mit der Bewegungsart des Aufrufers (`issue`). Grund: Teilen bleibt an einer Stelle. Verworfen: eigene Mengenlogik im Modul.

**„Noch nicht eingeräumt“ wird abgeleitet.** Eine zurückgebuchte Position ohne `stowed_at`, deren Gegenstand keinen Ort hat (oder deren abgeteilter Teil noch besteht), wartet aufs Einräumen. Wer den Gegenstand auf anderem Weg an einen Ort bringt, hat ihn damit eingeräumt. Verworfen: ein Listener im Kern, der `stowed_at` setzt.

**Zeitzone `Europe/Berlin` als Vorgabe.** Abholung und Rückgabe werden als Ortszeit eingegeben und gedruckt; `config/app.php` liest `APP_TIMEZONE` (Vorgabe `Europe/Berlin`). Vorher galt UTC aus dem Framework. Noch keine Instanz läuft im Betrieb, gespeicherte Zeiten müssen nicht umgerechnet werden.

**Start-Rechte von Modulen in der `module.json`.** `start_roles` gibt den Startrollen bei der Einrichtung Rechte des Moduls. Grund: Ein Modul bleibt in seinem Ordner, `config/stocks.php` kennt keine Modulrechte. Verworfen: die Rechte des Verleihs in `config/stocks.php`.

**Ids in Routen des Moduls nur als Zahlen.** `Route::patterns` für `loan`, `position`, `row` usw., damit `/loans/settings` nicht als Buchung „settings“ gelesen wird.

**Basisklasse der Modultests per `autoload-dev`.** Der Ordner heißt wie beim Beispielmodul `tests`; nach `"Modules\\": "modules/"` müsste der Namensraum `Modules\Loans\Tests` aber im Ordner `Tests` liegen, was unter Linux nicht passt. Ein Eintrag in `composer.json` macht `LoansTestCase` ladbar. Verworfen: `require_once` in jedem Test.

**Demo-Daten mit verstellter Uhr.** Der Generator lässt jede Buchung zu ihrer Zeit durch die Actions laufen (`Carbon::setTestNow`), damit Dokumente und Verlauf echte Daten tragen. Mengenartikel teilen sich mehrere Buchungen; reicht die Menge nicht, bleibt eine Buchung als Entwurf mit Kollision stehen (ein Pflichtfall ohnehin). Der Generator leert vorher den Cache, weil nach `migrate:fresh` Einstellungen und Rechte im Cache veraltet sind.

**Pack-PIN nach richtiger Eingabe in der Sitzung.** Die öffentliche Seite merkt sich die PIN je Box in der Sitzung des Browsers, um Buchung und Kontrollen zu zeigen und die Kontrolle zu speichern. Fehlversuche werden ohne Transaktion gezählt, sonst rollt die Ablehnung den Zähler zurück.

**Kontakte im Formular per JSON anlegen.** Der Dialog „Neu“ im Kontaktfeld schickt JSON an `/loans/contacts` und wählt den neuen Kontakt sofort, ohne die Seite neu zu laden. Sonst nutzt das Modul Inertia-Besuche.

## 2026-11-11 · Phase 2

**Etiketten im Kern.** Wie im Gesamtplan („Kern inklusive Etiketten und Scan“). Verworfen: eigenes Modul.

**Gezeichnet wird auf Canvas statt als SVG.** Eine Funktion (`resources/js/labels/render.ts`) zeichnet Vorschau, Druckbild und Bild-Export in der jeweiligen Auflösung; der Editor legt nur die Griffe darüber. Grund: Ein SVG lädt als Bild weder die mitgelieferte Schrift noch Bilder, die Umrechnung in Schwarz-Weiß braucht ohnehin Pixel, und so ist die Vorschau genau das Druckbild. Verworfen: SVG im Editor und eine zweite Umrechnung für den Druck (stand im Detailplan).

**Warnung zur Druckbreite nur für Elemente außerhalb.** Der B1 druckt 48 mm in der Mitte eines 50 mm breiten Etiketts. Eine Warnung bei jedem breiteren Etikett hätte schon die mitgelieferten Vorlagen ständig angemahnt; gewarnt wird, wenn ein Element in den Rand reicht, und der Editor schraffiert den Rand. Verworfen: Warnung allein nach der Etikettenbreite (Detailplan).

**PNG für die Niimbot-App in voller Etikettengröße, Direktdruck auf Druckkopfbreite zugeschnitten.** Die App erwartet das ganze Etikett (400 × 240 Punkte), NiimBlueLib die Breite des Druckkopfs (384 Punkte).

**Kamera-Scan mit `barcode-detector`, WebAssembly im Build.** Das Paket lädt ZXing sonst von jsDelivr; mit der eigenen Datei gehen keine Daten an Dritte (wie bei der Schrift). Verworfen: `qr-scanner` (liest kein Data Matrix).

**ZIP ohne Paket.** Mehrere PNG werden unkomprimiert gepackt (`resources/js/labels/zip.ts`, rund 60 Zeilen); PNG sind schon komprimiert. Verworfen: JSZip.

**Fotos der öffentlichen Ansicht über signierte Links.** Eine Stunde gültig, damit niemand Fotos über fortlaufende Ids abruft. Verworfen: Fotos der öffentlichen Ansicht ohne Prüfung ausliefern.

**Zeitpunkt des letzten Drucks ohne Audit.** Gespeichert als Abfrage, damit weder das Änderungsprotokoll noch `updated_at` sich ändern (Detailplan).

**Neue Rechte über die Startrollen, Admin über `stocks:sync`.** Wie in Phase 1: `labels.print` für FSR-Mitglied und Vorstand, `labels.manage` nur Admin. Bestehende Entwicklungsdatenbanken: `stocks:sync` gibt Admin die Rechte, den anderen Rollen vergibt man sie in der Rollenverwaltung.

## 2026-11-10 · Phase 1

**Inventar im Kern statt als Modul.** Der Gesamtplan zählt das Inventar zum Kern; Verleih, Kiosk und öffentliche Seite bauen darauf auf, ein Abschalten ergibt keinen Sinn. Der Detailplan nannte an zwei Stellen noch `modules/Inventory`. Verworfen: eigenes Modul.

**Rechte für das Inventar über die Startrollen.** Die neuen Rechte stehen in `config/stocks.php` und in den Startrollen. Grund: Es gibt noch keine Instanz im Betrieb; eine lokale Entwicklungsdatenbank wird mit `migrate:fresh --seed` neu aufgebaut. Verworfen: eine Zuordnung beim ersten Einschalten (stand im Detailplan für ein Modul). Bestehende Instanzen müssten die Rechte in der Rollenverwaltung vergeben; Admin hat sie automatisch.

**Kein Check-Constraint für „Standort oder Box“.** Die Actions setzen Ort und Stammplatz nur über `Item::setPlace()`/`setHome()`, die immer einen der beiden Werte leeren. Grund: Laravel legt Check-Constraints nicht an, und SQLite (Tests) kann sie nachträglich nicht hinzufügen. Verworfen: rohes SQL je Datenbank.

**Kategorien direkt im Controller.** Wie bei Kiosk-Geräten (seit Phase 4 im Modul Kiosk): Anlegen, Ändern, Löschen mit je einer Regel, keine Actions.

**Ein Endpunkt fürs Umlagern.** Scan-Seite und Dialog auf der Detailseite schicken beide Gegenstand und Ziel-Code an `POST /inventory/move`. Der Server löst den Code auf (`CodeLookup`), so funktionieren Handscanner, Tippen und Vorschläge gleich.

**Mengenartikel als ganze Zahlen.** Meter oder Rollen werden gezählt, nicht gemessen. Verworfen: Dezimalzahlen, die beim Teilen Rundungsfragen aufwerfen.

**Präfix nur in den Einstellungen.** Der Einrichtungsassistent fragt das Präfix nicht ab; leer gilt der Kurzname, den der Assistent schon abfragt. Grund: ein Feld weniger beim ersten Start.

**MinIO wie in Portals.** `docker-compose.yaml` und `docker-compose.sail.yaml` starten MinIO (`ghcr.io/coollabsio/minio`) und legen den Bucket mit `minio-setup` an, übernommen aus dem Portals-Zweig `feat/missing-s3-service`. Abweichung: kein `container_name`, damit mehrere Instanzen auf einem Server laufen können.

**Zustände als Tabelle, verwaltet von Admins.** Statt fester Werte im Code stehen die Zustände in `item_conditions`; nur Admin hat `inventory.options.manage`. Der Verlauf speichert Namen statt Verweise, damit Umbenennen und Löschen ihn nicht verändern. Ein Zustand mit Gegenständen lässt sich nicht löschen. Verworfen: beim Löschen alle Gegenstände auf einen Ersatz umstellen, weil das einen Zustandswechsel ohne Begründung wäre.

**Verlaufseinträge löschbar, nur mit eigenem Recht.** Anlass: Zustandswechsel, deren Fotos S3 nie erreicht haben. Gelöscht wird nur der Eintrag; Ort und Zustand bleiben, damit Löschen nichts am Bestand verändert. Verworfen: Einträge nur ausblenden, weil kaputte Fotos dann weiter Fehler erzeugen.

**Untermenü „Einstellungen“.** Selten genutzte Seiten (Allgemein, Kategorien, Zustände, Einheiten, Module, Kiosk-Geräte, Styleguide) liegen in einer aufklappbaren Gruppe unter Verwaltung, damit das Menü kurz bleibt. Neue Listen dieser Art kommen mit `group: 'settings'` dazu.

**Einheiten als Liste, Gegenstände speichern den Namen.** Wie bei Zuständen pflegen Admins die Liste; anders als dort speichert der Gegenstand den Namen statt eines Verweises, damit Meldungen und Verlauf ohne Nachschlagen lesbar sind. Umbenennen zieht die Gegenstände mit.

**Teilmengen ausbuchen ohne neuen Gegenstand.** „Verbraucht“ zieht Menge ab und schreibt eine Bewegung `retire` mit Menge. Verworfen: den verbrauchten Teil als eigenen ausgemusterten Gegenstand abteilen; das würde für jede Packung Kabelbinder eine Nummer verbrauchen.

**Zustände und Einheiten mit einem Recht.** `inventory.options.manage` (hieß zwischendurch `conditions.manage`) deckt beide Listen ab.

**Logo und Favicon auf S3, ausgeliefert durch Stocks.** Wie die Fotos liegen sie im privaten Bucket; Stocks liefert sie auch an Gäste aus. Grund: eine Instanz im Docker-Container hat kein beschreibbares `public/`. Verworfen: SVG als Logo, weil es Skripte enthalten kann.

**Teilmengen mit Kopie der Fotos.** Ein abgeteilter Teil bekommt Kopien der Fotos des Ursprungs (eigene Dateien auf S3), damit Löschen bei einem die Fotos des anderen nicht berührt. Kann S3 eine Datei nicht kopieren, fehlt das Foto beim Teil; das Umlagern gilt trotzdem. Verworfen: dieselbe Datei für beide, weil dann jedes Löschen prüfen müsste, wer die Datei noch nutzt.

## 2026-11-10 · Phase 0

**Validierung im Controller statt Form Requests.** Eingaben werden mit `$request->validate()` im Controller geprüft. Grund: In Phase 0 nutzt keine Validierung mehr als ein Controller; eine eigene Klasse je Formular wäre mehr Code ohne Gewinn. Verworfen: Form Requests für alles. Sobald eine Validierung zweimal gebraucht wird, wandert sie in einen Form Request.

**Keine Policies, Regeln in Actions.** Einzelrechte prüft die Route (`can:`), alles darüber hinaus (Vergaberegel, letzter Admin) die Action. Grund: Die Regeln hängen an Vorgängen, nicht an Modellen. Verworfen: Policies je Modell.

**Einfaches Anlegen und Löschen ohne Action.** Kiosk-Geräte und Einladungen werden direkt im Controller angelegt oder gelöscht. Grund: Dort gibt es keine Regeln, eine Action wäre eine Zeile Weiterreichen. Sobald eine Regel dazukommt, wird es eine Action.

**FormKit und PrimeVue entfernt.** Formulare nutzen drei eigene Felder (`UiInput`, `UiSelect`, `UiCheckbox`) mit Inertias `useForm`. Grund: FormKit musste die Fehlermeldungen von Inertia an jedem Feld einzeln verdrahten; die eigenen Felder sind kürzer als Theme und Konfiguration. PrimeVue war nur in einer Diagramm-Komponente im Einsatz. Ebenfalls entfernt: Heroicons, chart.js, lodash, axios (ungenutzt oder je eine Fundstelle).

**Tabellenzellen über Slots, kein `v-html`.** Grund: Öffentliche Anfragen bringen später fremden Text in Tabellen; mit Slots ist Maskieren von Hand nicht mehr nötig. Die Basisklasse für seitenweises Laden und Live-Update ist aus Portals übernommen.

**Module abschalten per Middleware.** Routen aller Module sind registriert, `module:<key>` antwortet mit 404. Grund: Octane hält die Routenliste bis zum Neustart. Verworfen: Routen ausgeschalteter Module nicht registrieren (stand so im Projektplan).

**Migrationen laufen auch für ausgeschaltete Module.** Grund: Ausschalten soll keine Daten löschen und Einschalten keine Nacharbeit brauchen.

**Anmeldung mit Laravel-Bordmitteln.** Login, Passwort-Reset und Einladung ohne Fortify oder Breeze. Grund: Zusammen rund 200 Zeilen, dafür kein Paket, dessen Abläufe man erst verstehen muss. Ein zweiter Faktor kommt später.

**Passwörter ab 12 Zeichen, keine Zeichenregeln.** Prüfung gegen geleakte Passwörter nur mit `CHECK_LEAKED_PASSWORDS=true`, weil sie einen externen Dienst fragt.

**Frische Migrationen statt der Historie von Portals.** Grund: Die rund 60 Migrationen beschrieben die Geschichte eines anderen Programms.

**Ein Einrichtungsschlüssel für `/setup`.** Grund: Sonst könnte jemand eine frisch gestartete Instanz vor den Betreibern einrichten und Admin werden.

**Kiosk-PIN mit sechs Ziffern, getrennte Kiosk-Sitzung.** Aus dem Strichlistensystem übernommen: Gerätekopplung per Cookie, Sperre je Person und je Gerät. Neu: sechs statt vier Ziffern, nur Konten mit `kiosk.use`, keine Anmeldung im übrigen Stocks durch die PIN.

**Keine Avatare in Phase 0.** Das Datenmodell hat keine Bildspalte; Konten zeigen Initialen. Grund: Avatare brauchen S3 und Bildverarbeitung, ohne dass Phase 0 sie nutzt.

**Ansible und Terraform von Portals entfernt.** Sie richteten einen einzelnen Server für die Erstiwoche ein (CSV-Import, Avatare). Instanzen von Stocks laufen über das Docker-Image, siehe [SETUP.md](SETUP.md). Ein Hosting-Werkzeug für viele Instanzen folgt, sobald das Hosting geklärt ist.

**Inter mitgeliefert.** Portals lud Schriften von `rsms.me` und `fonts.cdnfonts.com`; damit gingen Besucherdaten ungefragt an Dritte.

**RoadRunner entfernt, nur Swoole.** Grund: Dockerfile und Ansible von Portals nutzten bereits Swoole.

**PHP 8.5.** Laravel 13 unterstützt 8.3 bis 8.5; alle 418 Tests von Portals liefen vor dem Entkernen ohne Fehler und ohne Hinweise auf 8.5.

## 2026-11-09 · Projektplan

Grundentscheidungen aus dem Projektplan: eine Instanz je Organisation statt Mandanten; Kern plus Module Verleih, Kiosk, Öffentliche Seite; Einzelstücke und Mengenartikel; eigene Konten mit Passwort; Code und Kommentare auf Englisch, Dokumentation auf Deutsch.
