# Verleih

Das Modul `modules/Loans` (Schlüssel `loans`) verwaltet, wer was von wann bis wann leiht: Kontakte, Buchungen mit Verfügbarkeit, Kalender, Ausgabe und Rückgabe per Scan mit Leihvertrag und Unterschrift. Im Code heißt die Buchung `Loan`. Ausgabe und Rückgabe laufen am PC und Handy und mit dem Modul Kiosk auch am Tablet ([KIOSK.md](KIOSK.md#verleih-am-kiosk)); seit Phase 5 gibt es die Verleihseite für Entleiher mit Chat und die Nachrichten per E-Mail und Push.

## Inhalt

- [Ablauf einer Buchung](#ablauf-einer-buchung)
- [Kontakte, Fachschaften, Veranstaltungen](#kontakte-fachschaften-veranstaltungen)
- [Buchungen und Positionen](#buchungen-und-positionen)
- [Verfügbarkeit](#verfügbarkeit)
- [Kalender](#kalender)
- [Ausgabe](#ausgabe)
- [Dokumente und Unterschrift](#dokumente-und-unterschrift)
- [Pack-PIN](#pack-pin)
- [Verleihseite](#verleihseite)
- [Chat](#chat)
- [Nachrichten an Entleiher und FSR](#nachrichten-an-entleiher-und-fsr)
- [Rückgabe](#rückgabe)
- [Prüfung und Einräumen](#prüfung-und-einräumen)
- [Bestandteile](#bestandteile)
- [Am Gegenstand](#am-gegenstand)
- [Archiv](#archiv)
- [Einstellungen](#einstellungen)
- [Rechte](#rechte)
- [Datenbank](#datenbank)
- [Routen](#routen)
- [Sicherheit](#sicherheit)
- [Code](#code)

## Ablauf einer Buchung

| Status | Wert | Bedeutung | Belegt Gegenstände |
|---|---|---|---|
| Entwurf | `draft` | wird zusammengestellt | nein; im Kalender schraffiert, an den Gegenständen als Vormerkung |
| Bestätigt | `confirmed` | ausleihende Person vollständig, alles frei, Pack-PIN gesetzt | ja |
| Ausgegeben | `issued` | gescannt und unterschrieben, die Frist läuft | ja |
| Angenommen, ungeprüft | `unchecked` | alles zurück, Prüfung offen | nein; Boxen mit Hinweis neu verleihbar |
| Abgeschlossen | `closed` | zurück und geprüft, ohne Mängel | nein |
| Abgeschlossen mit Mängeln | `defects` | etwas fehlt, ist beschädigt oder verschmutzt; offen bis `loans.cancel` die Mängel mit Notiz abschließt | nein |
| Storniert | `cancelled` | mit Grund, nur vor der Ausgabe | nein |

„Überfällig“ ist kein Status: Eine ausgegebene Buchung ist überfällig, sobald `return_at` vorbei ist und noch etwas draußen ist (`Loan::isOverdue()`, Tage mit `overdueDays()`). Sie belegt, was draußen ist, bis die Rückgabe gebucht ist. Ein Rest, der nie ausgegeben wurde, macht sie nicht überfällig und belegt nach dem Rückgabetermin nichts mehr.

„Nicht abgeholt“ ist ebenfalls kein Status: Eine bestätigte Buchung, deren Rückgabetermin vorbei ist (`Loan::isNotPickedUp()`, Scope `notPickedUp`). Sie reserviert nichts mehr, lässt sich nicht mehr ausgeben, steht in Listen als „Nicht abgeholt“ und bietet auf ihrer Seite das Stornieren an; mit einem neuen Zeitraum (Bearbeiten) gilt sie wieder.

Den Status ändern nur die Actions in `modules/Loans/Actions`. Entwürfe lassen sich löschen, alles andere wird storniert.

## Kontakte, Fachschaften, Veranstaltungen

**Kontakt** (`contacts`): Ausleihende Personen und die, für die sie ausleihen (Fachschaft, Verein), haben kein Konto. Name, E-Mail, Telefon, Anschrift, Fachschaft oder privat, Notiz. „Vollständig“ heißt Name, E-Mail, Telefon, Straße, PLZ und Ort (`Contact::REQUIRED`); nur ein vollständiger Kontakt kann ausleihende Person einer Buchung sein. Kontakte legt man auch im Formular der Buchung an (Dialog, JSON an `POST /loans/contacts`).

**Kontakt löschen** (`DeleteContact`, seit Review Phase 5): Ohne Buchungen und Veranstaltungen reicht `loans.manage`. Mit ihnen braucht es `loans.contacts.delete`, und jede Buchung des Kontakts muss abgeschlossen, mit Mängeln abgeschlossen oder storniert sein; sonst nennt die Meldung die offenen Nummern (ein Entwurf ist offen). Beim Löschen kommt der Name, bei einer Fachschaft als „Name (Fachschaft)“, als Text an die Buchungen (`borrower_name`, `responsible_name`) und Veranstaltungen (`responsible_name`); die Verweise werden leer (`nullOnDelete`). E-Mail, Telefon, Anschrift und Notiz sind weg, auch aus dem Protokoll (frühere Einträge werden bereinigt, der Eintrag „gelöscht“ behält nur den Namen). Push-Abos der Verleihseiten dieser Buchungen enden. Danach zeigen Buchung, Liste, Verleihseite und Veranstaltung den Namen ohne Link und ohne Kontaktdaten (`Loan::borrowerName()`, `responsibleName()`); unterschriebene PDFs kommen aus dem Snapshot und bleiben, wie sie sind. Kein Papierkorb. Aufbewahrungsfristen kommen später. Kontaktdaten sieht nur, wer `loans.manage` hat, alle anderen sehen in Buchungen nur den Namen (`Contact::summary(false)`).

**Fachschaftsrat** (`councils`, seit Phase 6 so benannt): Nummer, Name, aktiv. Die Migration legt FSR 1 bis FSR 10 an. **Fachschaft** (`faculties`, seit Phase 6): Name, Fachschaftsrat, aktiv; ein Fachschaftsrat hat mehrere Fachschaften (z. B. FSR 5: Elektrotechnik, Medizintechnik). Beide gepflegt unter Verleih › Fachschaften (`loans.settings`, `ContactSettingsController`); mit Kontakten oder Fachschaften lässt sich ein Eintrag nur ausschalten, nicht löschen. Ein Kontakt hat eine Fachschaft (dann gilt ihr Fachschaftsrat, `Contact` setzt `council_id` beim Speichern), nur einen Fachschaftsrat oder ist privat; verschiebt man eine Fachschaft zu einem anderen Rat, ziehen ihre Kontakte mit. Listen zeigen „Fachschaft (FSR x)“ (`Contact::affiliation()`), Vertrag und Dokumente weiter den Fachschaftsrat. Ist keiner aktiv, bleibt nur „privat“. Die öffentliche Seite fragt die Fachschaft ab ([CATALOG.md](CATALOG.md#anfrage)).

**Veranstaltung**: seit 18.12.2026 im eigenen Modul Veranstaltungen ([EVENTS.md](EVENTS.md)); der Verleih braucht es. Er hängt an jede Veranstaltung den Reiter „Material“ mit den Buchungen, der gemeinsamen Materialliste und der vorgeschlagenen ausleihenden Person; „Buchung dazu“ übernimmt Zeitraum, diese Person und das verantwortliche Mitglied der Veranstaltung (für Eigenbedarf) als Vorschlag. Eigenbedarf ohne Veranstaltung bleibt erlaubt.

## Buchungen und Positionen

**Begriffe (seit 02.12.2026, siehe [DECISIONS.md](DECISIONS.md)):** In der Oberfläche, an den Unterschriften und in den Nachrichten heißt die Person, die abholt, unterschreibt und haftet, „Ausleihende Person“ (im Code `responsible`). Der Kontakt, für den sie ausleiht, heißt „Ausgeliehen für“ (im Code `borrower`). Auch der mitgelieferte Vertrag nennt so die Vertragspartei; eine Stelle unter „Ausgeliehen für“ tritt bei (§ 4). Bei Eigenbedarf bleibt es beim „verantwortlichen Mitglied“, bei Veranstaltungen bei „Verantwortlich“.

Eine Buchung hat eine Nummer (`B-2026-0042`: Präfix aus `loans.number_prefix`, Jahr, Zähler je Jahr in `number_sequences`), die Art (`external` = Verleih, `internal` = Eigenbedarf), die ausleihende Person (Kontakt `responsible_contact_id`: holt ab, unterschreibt, haftet) und optional „Ausgeliehen für“ (Kontakt `borrower_contact_id`, z. B. eine Fachschaft; fehlt er, leiht die ausleihende Person für sich selbst aus), bei Eigenbedarf stattdessen ein verantwortliches Mitglied, Abholung und Rückgabe mit Uhrzeit, optional eine Veranstaltung, Anlass und Notiz.

Positionen (`loan_items`) sind Gegenstände, Boxen oder eine Anzahl eines Mengenartikels. Sie kommen per Suche (mit der Verfügbarkeit im Zeitraum) oder per Scan dazu, auch aus dem Scan-Tab („Zur Buchung hinzufügen“ → Seite zur Wahl der Buchung oder neue Buchung damit). Die Karte „Positionen“ (`PositionsCard.vue`) steht auf der Buchung und seit 01.12.2026 auch unter „Bearbeiten“ (unter dem Formular; Änderungen gelten sofort, nicht erst mit „Speichern“). Jede Änderung steht im Änderungsprotokoll der Buchung (Feld „Positionen“, alt → neu, auch „Streichen“ bei der Ausgabe). Regeln (`ChangePositions`):

- Ausgemusterte und defekte Gegenstände (Zustand mit `is_defect`) sind nicht verleihbar.
- Ein Einzelstück nur einmal; ein Mengenartikel ein zweites Mal erhöht die Anzahl.
- Was in einer Box der Buchung liegt, kommt nicht noch einmal einzeln dazu. Eine Box steht bis zur Ausgabe für ihren aktuellen Inhalt.
- Ein Entwurf nimmt alles und zeigt Kollisionen; eine bestätigte Buchung nimmt nur, was frei ist.
- Nach der Ausgabe ist der Zeitraum fest. Positionen kommen bis zum Rückgabetermin weiter dazu (seit 01.12.2026): Sie werden **Rest**, reservieren ab jetzt bis zur Rückgabe und gehen mit „Rest ausgeben“ raus (Nachausgabe mit Materialliste „Nachtrag“). Mehr Stück eines ausgegebenen Mengenartikels werden eine eigene Rest-Zeile, eine vorhandene Rest-Zeile wächst. Ändern und Entfernen geht nur am Rest (Entfernen auch nach dem Rückgabetermin); was ausgegeben ist, wird nur über die Rückgabe weniger. Die Verfügbarkeit des Rests zählt die eigenen Stücke, die draußen sind, mit. Ist sonst alles zurück, schließt das Entfernen oder Ausbuchen des letzten Rests die Buchung. Ein zurückgegebenes Einzelstück darf erneut dazukommen. Die ausleihende Person bekommt keine Nachricht, die Verleihseite zeigt den Rest mit „kommt noch“.
- Mengenartikel (seit 28.11.2026): „Zur Buchung hinzufügen“ fragt bei Stücken an mehreren Stellen „Von“; die Stelle steht an der Position (`source_key`) und ist bei der Ausgabe vorgewählt; ohne Wahl ist der Eingang zuerst, dann die Stellen nach Code. Eine Box, die in derselben Buchung ganz mitgeht (auch eine Box darin), steht nicht unter „Von“ und wird abgelehnt („Die Stücke in … gehen schon mit der Box mit.“), sonst fehlten ihr Stücke (seit 01.12.2026). Die Buchung reserviert nur, die Stücke bleiben bis zur Ausgabe dort. Vor der Ausgabe (und am Rest einer ausgegebenen Buchung bis zum Rückgabetermin) lassen sich Stücke einer Mengen-Position als verbraucht oder ausgemustert ausbuchen (Knopf an der Position, `ChangePositions::takeOff`, Recht `inventory.move` für verbraucht, sonst `inventory.retire`): sie gehen von ihrer Stelle ab, die Position wird kleiner, bei 0 entfällt sie. Doppelt gesendet zieht nur einmal ab (Buchung und Position gesperrt, Menge neu geprüft).

**Bestätigen** (`ConfirmLoan`): nur ein Entwurf, mit mindestens einer Position, einer vollständigen ausleihenden Person (Eigenbedarf: verantwortliches Mitglied) und jeder Position frei. Die Buchung bekommt eine zufällige sechsstellige Pack-PIN. Wer zuerst bestätigt, bekommt den Gegenstand; andere Entwürfe zeigen danach die Kollision.

**Ändern** nach der Bestätigung prüft die Verfügbarkeit neu und lehnt ab, wenn etwas nicht frei ist. **Verlängern** (`ExtendLoan`) einer ausgegebenen Buchung geht, wenn bis zum neuen Termin keine Folgebuchung kollidiert. **Stornieren** (`CancelLoan`, Recht `loans.cancel`) verlangt einen Grund. Alle Änderungen stehen im Änderungsprotokoll.

**Eigenbedarf** läuft wie ein Verleih, nur ohne Vertrag und Unterschrift: Scan und Materialliste.

## Verfügbarkeit

`Modules\Loans\Support\Availability`. Ein Gegenstand ist in einem Zeitraum belegt, wenn eine bestätigte oder ausgegebene Buchung ihn in einem überlappenden Zeitraum enthält:

- direkt, oder über eine Box, in der er liegt: eine gebuchte Box belegt ihren ganzen Inhalt;
- ist ein Gegenstand aus einer Box einzeln gebucht, lässt sich die Box nur mit Hinweis buchen („Unvollständig: …“);
- Mengenartikel zählen: frei = Bestand − vermisste Stücke − überlappend gebuchte Anzahl (Buchungen, die draußen sind, eingeschlossen). Stücke, die in einer gebuchten Box liegen (auch in einer Box darin), zählen schon ab der Bestätigung als belegt; ab „Vorbereiten“ der Ausgabe zählen stattdessen die Zeilen des Inhalts, nie beides (seit 01.12.2026, vorher ließ sich dazwischen überbuchen). Zurückgekommene, noch nicht eingeräumte Stücke zählen als frei; gibt die Ausgabe sie gleich wieder aus, räumt sie sie vorher an der Quelle ein.
- eine überfällige Buchung überlappt jeden späteren Zeitraum, bis die Gegenstände zurück sind;
- zwischen zwei Buchungen bleibt der Puffer `loans.buffer_hours` frei (Vorgabe 0);
- schon zurückgebuchte Zeilen einer Teilrückgabe belegen nichts mehr, auch nicht über ihre Box: ein zurückgegebenes Teil aus einer Box, die noch draußen ist, ist frei.

`check()` liefert je Position: `problem` (nicht verleihbar), `conflicts` (andere Buchungen), `drafts` (Vormerkungen mit Nummer, Zeitraum, Ersteller), `hints` (unvollständige Box, ungeprüft zurück), `free` (Mengen), `next_free` (nächster Beginn mit derselben Dauer; leer, solange eine überfällige Buchung den Gegenstand hält) und `blocked`.

## Kalender

Verleih › Kalender lädt die Buchungen des gezeigten Zeitraums als JSON (`/loans/calendar/loans`, `/loans/calendar/timeline`, höchstens 120 Tage).

- **Monat** (`MonthCalendar.vue`): jede Buchung als Balken von Abholung bis Rückgabe, Farbe nach Status, Entwürfe schraffiert, überfällige rot bis heute. Klick auf einen Balken öffnet die Buchung, Klick auf einen Tag beginnt eine neue mit diesem Datum. Am Handy wird daraus eine Liste nach Tagen mit Abholungen und Rückgaben.
- **Zeitstrahl** (`Timeline.vue`): eine Zeile je Gegenstand mit Buchungen im Zeitraum (mit Suche auch Gegenstände ohne Buchung), Filter nach Kategorie; waagerecht scroll- und wischbar. Der Inhalt einer gebuchten Box bekommt den Balken mit.
- **Reiter „Verleih“** auf der Seite eines Gegenstands (`ItemTab.vue`, `/loans/items/{item}`): sein Zeitstrahl (ohne Namensspalte, scrollt in sich und beginnt bei gestern) und alle seine Buchungen, auch die der Box, in der er gerade liegt (Boxen in Boxen mit). Nach der Ausgabe ist der Inhalt eine eigene Zeile der Buchung und bleibt so am Gegenstand stehen, auch wenn er später die Box verlässt. Bei Mengenartikeln steht darüber „Gerade nicht hier“: je Buchung die Anzahl, ob ausgegeben (bis wann, überfällig), zurück und noch nicht eingeräumt oder vermisst, mit den Notizen der Zeile (Mangel bei der Ausgabe und Rückgabe).

Die Liste Verleih › Buchungen hat Filter nach Status (auch „offen“ und „überfällig“), Zeitraum, Veranstaltung und Kontakt (`?contact=`) und nutzt die Tabellen mit Live-Update aus dem Kern.

## Ausgabe

„Ausgeben“ auf einer bestätigten Buchung (`/loans/{id}/issue`, `IssueLoan`). Der Stand liegt auf dem Server; man kann unterbrechen und auf einem anderen Gerät weitermachen.

Die Seite führt in Schritten mit einem Strahl oben (`UiSteps`, `resources/js/components/ui/Steps.vue`): **Material → Rest → Person → Dokumente → Unterschriften** (Eigenbedarf ohne Person; „Rest“ nur, wenn etwas nicht abgehakt ist). „Weiter“ und die späteren Schritte gehen, sobald mindestens eine Position abgehakt ist; wird auf einem anderen Gerät alles wieder offen, springt die Seite zurück zum Material. Fertige Schritte lassen sich im Strahl wieder öffnen, eine schon geleistete Unterschrift bleibt dabei stehen. Die Unterschriftenfelder sind groß (am Tablet nebeneinander).

1. **Vorbereiten:** Der Inhalt jeder Box wird zu Zeilen unter der Box (`parent_id`), Boxen in Boxen eingerückt; beim Öffnen und beim Abschluss wird er mit dem aktuellen Inhalt abgeglichen.
2. **Scannen** (Kamera, Handscanner, Tippen): Jeder Scan hakt eine Zeile ab (`checked_by_scan`); von Hand geht es auch. Eine abgehakte Box hakt ihren Inhalt mit ab (Boxen in Boxen auch); ist der letzte Inhalt einer Box abgehakt, ist es auch die Box. Wird eine Box wieder offen, ist es ihr ganzer Inhalt. Wird nur ein Teil des Inhalts wieder offen, bleibt die Box abgehakt und das Teil **bleibt hier** (Hinweis „bleibt hier“ an der Zeile und unter der Liste). Bei Mengenartikeln bestätigt man die Anzahl („Anzahl ausgeben … von n gebucht“); weniger als gebucht teilt die Position, der Rest bleibt eine eigene Position (wieder abgehakt oder zurückgenommen wird sie wieder eins). Stücke eines Mengenartikels im Inhalt einer Box (auch in Boxen in Boxen) haben ebenfalls „Anzahl ausgeben … von n in der Box“ (seit 01.12.2026, `loan_items.issue_quantity`); die übrigen Stücke bleiben hier (Hinweis an der Zeile und unter der Liste). Ein fremder Gegenstand gibt eine Warnung und, wenn er frei ist, „Zur Buchung hinzufügen“; mit `loans.manage` gibt es darunter auch „Hinzufügen“ per Suche (nicht am Kiosk, seit 01.12.2026). Kontrollen per Pack-PIN stehen an der Box.
   **Mangel bei der Ausgabe:** an jeder Zeile „Mangel“ mit Art (beschädigt, verschmutzt, unvollständig), Notiz und Fotos (`loan_items.issue_state`, `issue_note`, `RecordDefect`). „Beschädigt“ ändert den Zustand mit Verweis auf die Buchung, die anderen schreiben einen Eintrag in den Verlauf. „Nicht ausgeben“ hält eine Position zurück, sie wird Rest. Der Mangel steht auf der Materialliste, bei der Rückgabe an der Zeile („Schon bei der Ausgabe: …“), im Buchungsfenster und auf dem Rückgabebeleg; niemand haftet dafür bei der Rückgabe.
   **Rest (Teilausgabe):** Was nicht abgehakt ist, geht nicht mit. Im Schritt „Rest“ steht jede solche Position mit „Später ausgeben“ (bleibt gebucht und reserviert) oder „Streichen“ (fliegt aus der Buchung). Eine Teilausgabe ist kein Mangel. Die letzte Position einer bestätigten Buchung lässt sich nicht streichen, dafür gibt es „Stornieren“.
   **Ungeprüft zurückgekommene Box:** Ihr Inhalt wird einzeln abgehakt, ein Scan der Box selbst wird abgelehnt; mit dem letzten Inhalt ist die Box abgehakt. Ist der Inhalt einzeln abgehakt, gilt für ein wieder offenes Teil dasselbe wie oben: es bleibt hier.
3. **Ausleihende Person:** Sie holt ab, unterschreibt den Leihvertrag und haftet (Vertragspartei); der Schritt heißt „Ausleihende Person: Wer holt ab?“ (seit 02.12.2026, #57), bei einem Kontakt unter „Ausgeliehen für“ steht dort „Ausgeliehen wird für …“. Holt jemand anderes ab, wird sie vorher geändert; der neue Kontakt muss vollständig sein, weil seine Daten im Vertrag stehen.
4. **Dokumente:** Leihvertrag und Materialliste als Vorschau-PDF ohne Unterschriften, der Vertrag auch zum Lesen auf der Seite.
5. **Unterschriften:** erst die ausleihende Person (Feld und Zeile im PDF „Ausleihende Person“, `SignatureRole::label()`; gespeichert ist die Rolle, auch alte Dokumente zeigen die neue Zeile), dann der Herausgeber (angemeldet, `loans.issue`); unter jedem Feld steht, wer dort unterschreibt. Oder „auf Papier unterschrieben“ mit optionalem Foto oder Scan des Blatts. Fehlt eine Unterschrift, steht die Meldung unter ihrem Feld, je Rolle ein Satz (`SignatureRole::missingMessage()`, z. B. „Hier fehlt die Unterschrift der ausleihenden Person.“, beim angemeldeten Mitglied „Hier fehlt deine Unterschrift.“); ein unlesbares Bild meldet `SignatureInput::UNREADABLE`. Dasselbe gilt bei Rückgabe und „Ungeprüft annehmen“ (`SignatureInput::messages()`, `ensureSigned()`).
6. **Abschluss:** Nur das Abgehakte geht: Inhalt und Zustände werden eingefroren, die Dokumente mit Prüfsumme gespeichert (`loan_items.issued_at`, `issue_document_id`), die Gegenstände verlassen ihren Ort (`MoveItem::takeAway`, Bewegung `issue` mit Buchungsnummer). Der Stammplatz bleibt, der Inhalt einer Box bleibt in der Box. Stücke eines Mengenartikels verlassen ihre Stelle (seit 28.11.2026, `StockBook::takeOut`): die in der Ausgabe gewählte („von …“, `loan_items.source_key`), sonst die einzige mit Stücken; Stücke im Inhalt einer Box verlassen die Box. Der Gegenstand behält seinen Bestand, die Zeile hält fest, wie viele draußen sind (`quantity`), die Bewegung `issue` trägt die Anzahl. Was draußen, vermisst oder zurück und noch nicht eingeräumt ist, gilt als „nicht hier“ (`ItemAwayProvider::awayQuantities()`). Beim Einräumen entscheidet der Scan die Stelle, vorgeschlagen wird die Quelle, sonst der Stammplatz; gefundene vermisste Stücke landen im Eingang. Der Gegenstand ist dabei nicht gesperrt, der Hinweis lautet „12 Stück ausgegeben an …“.
   **Bleibt hier:** Ein nicht abgehakter Inhalt einer abgehakten Box (auch was erst nach dem Abhaken in die Box gelegt wurde) und die Stücke einer Mengenzeile über der gewählten Anzahl kommen beim Abschluss aus der Box und stehen danach am Platz der äußersten Box, die mitgeht (Regal oder die Box darum; hat sie keinen Platz: „Ohne Platz“, Mengen in den Eingang), Bewegung `move` mit Vermerk (`IssueLoan::leaveBehind()`). Was in einer Box liegt, die selbst hierbleibt, bleibt mit ihr. Seine Zeile verlässt die Buchung, er steht nicht auf der Materialliste und wird bei der Rückgabe nicht erwartet. Nichts davon gilt als Mangel.
   **Abholung vor dem Termin:** Die Ausgabe setzt die Abholung auf jetzt. Geprüft wird nur, was jetzt mitgeht (abgehakte Positionen mit ihrer Menge), nicht der Rest. Schon im Schritt Material steht an jeder Position, die bis zum Abholtermin noch anderweitig gebucht ist, rot mit welcher Buchung und bis wann; sie kann als Rest später mitgehen.

Ausgegebene Gegenstände sind gesperrt: kein Umlagern, Teilen oder Ausmustern (siehe [Am Gegenstand](#am-gegenstand)).

**Nachausgabe:** Hat eine ausgegebene Buchung noch einen Rest, zeigt die Buchung „Rest ausgeben“ (am Kiosk: „Heute abholen“ mit „Rest nachausgeben“, oder Scan eines Rest-Gegenstands). Es sind dieselben Schritte ohne „Person“; es entsteht eine eigene **Materialliste „Nachtrag“**, die beide wieder unterschreiben. Der Leihvertrag wird nur bei der ersten Ausgabe unterschrieben und gilt weiter. Zurückgenommen wird nur, was ausgegeben ist; die Buchung schließt erst, wenn alles Ausgegebene zurück ist und kein Rest mehr offen ist (gestrichener Rest zählt nicht). Nach dem Rückgabetermin reserviert der Rest nichts mehr und lässt sich nur noch streichen („Rest streichen“, Hinweis auf Buchung und Ausgabeseite); wer ihn doch noch ausgeben will, verlängert erst die Buchung.

**Doppelt gesendet:** Ausgabe, Rückgabe, Prüfung, Mängel abschließen, Einräumen und „Wieder da“ sperren ihre Buchung bzw. Zeile in der Transaktion (`Loan::lockForTask()`, `lockForUpdate`) und prüfen dort Status und Zeilen neu. Ein zweiter Tipp oder eine wiederholte Anfrage findet alles gebucht und bricht mit einer Meldung ab. Vorgänge, die erst prüfen und dann reservieren (Bestätigen, Position hinzufügen oder ändern, neuer Zeitraum, Verlängern, vorzeitige Ausgabe, geänderte Menge bei der Ausgabe), laufen nacheinander über eine Cache-Sperre (`Availability::exclusively()`).

**Nach der Ausgabe** lassen sich im Formular nur noch Anlass, Notiz und Veranstaltung ändern (Positionen siehe [Buchungen und Positionen](#buchungen-und-positionen)); Art, ausleihende Person, „Ausgeliehen für“ und Zeitraum stehen so fest, wie sie im Vertrag stehen (`SaveLoan`). Den Rückgabetermin ändert „Verlängern“.

## Dokumente und Unterschrift

| Dokument | Inhalt | Entsteht |
|---|---|---|
| Buchungsbestätigung | Zeitraum, Personen, Positionen, Pack-PIN | auf Knopfdruck aus dem aktuellen Stand (`loans.manage`) |
| Leihvertrag | Logo, Verleiher, ausleihende Person und gegebenenfalls „Ausgeliehen für“ mit Kontaktdaten, Zeitraum, Vertragstext, Unterschriften, Prüfsumme | bei der Ausgabe (nicht bei Eigenbedarf) |
| Materialliste | Positionen mit Nummer, Menge und Zustand, Boxen mit Inhalt eingerückt, Kästchen, Vermerke zu Box-Kontrollen und ungeprüften Boxen, Unterschriften | bei der Ausgabe |
| Rückgabebeleg | zurückgegebene Positionen mit Stand, Vermerken und „von Hand abgehakt“, Stempel „Ungeprüft angenommen, Mängel vorbehalten“ falls zutreffend, Unterschriften | bei jeder Rückgabe |

Gespeichert wird je Dokument der eingefrorene Inhalt (`loan_documents.snapshot`) und seine Prüfsumme (SHA-256 über das JSON mit sortierten Schlüsseln, `Support\Snapshot`). Das PDF entsteht beim Herunterladen mit dompdf aus diesem Inhalt (`Support\LoanDocuments`, Ansichten `modules/Loans/resources/views/pdf`), zeigt also immer genau das Unterschriebene; die Prüfsumme steht in der Fußzeile. Die Buchung zeigt „unverändert seit der Unterschrift“, solange der gespeicherte Inhalt zur Prüfsumme passt. Nichts davon liegt öffentlich; nur das Foto eines auf Papier unterschriebenen Blatts liegt auf S3.

**Unterschrift auf dem Bildschirm** (`SignaturePad.vue`): Feld für Finger, Stift oder Maus, „Neu“ löscht. Gespeichert werden Bild (PNG als Data-URI in `loan_signatures.image`), Name, Rolle, Zeitpunkt, Konto (beim Herausgeber), Gerät (User-Agent) und die Prüfsumme des Inhalts. Der Server prüft, dass ein echtes PNG kommt. Das ist eine einfache elektronische Signatur; ob sie genügt, klärt der FSR mit dem AStA.

**Vertragstext** (`Support\ContractTemplate`): mitgeliefert in `modules/Loans/resources/contract.txt` (Leihvertrag nach §§ 598 ff. BGB, elf Paragraphen, nicht juristisch geprüft). Unter Verwaltung › Einstellungen › Verleih änderbar; gespeichert wird nur ein abweichender Text, „Zurück zum mitgelieferten Text“ löscht ihn wieder. Kleine Auszeichnung: Leerzeile trennt Absätze, `## `/`### ` Überschriften, `1. ` und `- ` Listen, `**fett**`. Variablen: `{number}`, `{lender}`, `{issuer}`, `{borrower}`, `{on_behalf}` („, ausleihend für …“ oder leer), `{responsible}`, `{responsible_address}`, `{responsible_phone}`, `{responsible_email}`, `{pickup}`, `{return}`, `{purpose}`, `{contact}`, `{privacy_url}`, `{place}`, `{date}`. Der Text wird vor der Auszeichnung maskiert und kann kein HTML enthalten. Jede Buchung behält den Text ihrer Ausgabe (`loans.contract_text` und im Snapshot).

Seit Phase 5 tragen Buchungsbestätigung, Leihvertrag, Materialliste und Rückgabebeleg oben rechts den QR-Code der Verleihseite. Er wird beim Erzeugen des PDFs eingesetzt (`LoanPage::qrDataUri()`), der Snapshot und seine Prüfsumme bleiben unverändert; nach „Neu ausstellen“ zeigen neu heruntergeladene PDFs den neuen Link.

## Pack-PIN

Mit der Pack-PIN bestätigt jemand ohne Konto, dass er eine Box für eine Buchung kontrolliert hat (`Actions\CheckBox`, `Http\PackPinController`, Abschnitt `PublicPackPin.vue` auf der öffentlichen Box-Seite).

- Jede Buchung bekommt beim Bestätigen eine zufällige sechsstellige PIN (verschlüsselt gespeichert). Sie steht auf der Buchung und der Buchungsbestätigung; `loans.manage` würfelt neu oder legt sie fest.
- Das Feld erscheint auf `/s/{code}` nur, wenn die Box in einer bestätigten oder ausgegebenen Buchung steckt. Die PIN gilt nur für die Boxen dieser Buchung.
- Nach der richtigen PIN (in der Sitzung des Browsers gemerkt) zeigt die Seite Nummer und Zeitraum der Buchung, die bisher genutzten Namen und die Kontrollen der Box, sonst nichts.
- „Kontrolle bestätigen“ speichert Name, abgehakte Nummern und Zeilenzahl an der Position (`loan_box_checks`). Mehrere Kontrollen bleiben sichtbar, am Ausgabe-Bildschirm, auf der Buchung und auf der Materialliste.
- Nach fünf falschen PINs wartet das PIN-Feld dieser Box 15 Minuten, gezählt je Box und Adresse (`CheckBox`, Rate Limiter). Die PIN selbst wird nie gesperrt, damit niemand ohne Konto die Packenden aussperren kann. Dazu kommt das Rate Limit der Kurzlinks.

Der Vermerk ersetzt weder den Scan bei der Ausgabe noch die Unterschriften. Seit Phase 5 kann die ausleihende Person die PIN auf der Verleihseite ansehen und ändern (sechs Ziffern, 5 Änderungen je Stunde und Adresse).

## Verleihseite

Seite des Entleihers ohne Konto unter `/v/{loan}/{token}` (`Http\LoanPageController`, Seite `Loans::Page/Show`, Layout `PublicLayout`). Den Link gibt es ab der Bestätigung, nur für Verleih an Kontakte (nicht für Entwürfe und Eigenbedarf). Er steht in jeder Nachricht und als QR-Code auf den Dokumenten.

- **Schlüssel** (`Support\LoanPage`): HMAC-SHA-256 aus `APP_KEY`, Buchung und `loans.access_version`, 32 Byte base64url (43 Zeichen). Gespeichert wird nur die Version, so kann Stocks den Link jederzeit wieder in Mails und PDFs schreiben. **Wer `APP_KEY` ändert, macht alle Links ungültig.**
- **Dauer:** Der Link gilt während der ganzen Leihe, auch lang oder überfällig. Er läuft `loans.page_days_after_close` Tage (Vorgabe 30) nach dem Abschluss ab: abgeschlossen = geprüft, mit Mängeln = Mängel abgeschlossen (`defects_closed_at`), storniert = `cancelled_at`.
- **Prüfung** in der Middleware `loan.page` (`Http\LoanPageAccess`): Verleih, bestätigt, nicht gesperrt, nicht abgelaufen, Schlüssel passt (`hash_equals`). Jeder Fehler antwortet gleich mit 404. Alle Antworten tragen `X-Robots-Tag: noindex, nofollow` und `Referrer-Policy: no-referrer`.
- **Sperren / Neu ausstellen** auf der Buchung (Karte „Verleihseite“, `loans.manage`): Sperren macht den Link sofort tot, Entsperren wieder lebendig. Neu ausstellen erhöht die Version; der alte Link und alle Push-Abos der Seite sind weg.
- **Reiter:**
  - *Übersicht:* Kopf mit Anlass, Nummer, Status für den Entleiher (Bestätigt, Nicht abgeholt, Ausgegeben, Überfällig, Angenommen und ungeprüft, Abgeschlossen, mit Mängeln, Storniert), ein Satz zum Stand und Fortschritt Bestätigt → Abgeholt → Zurück → Geprüft. Karten Termine (mit Abholort und „Verlängerung anfragen“), Pack-PIN (eine Zeile, Auge zum Zeigen, Stift zum Ändern), Dokumente (wie auf der Buchung, ohne Papier-Scan), Mängel (erst wenn Rückgabe bzw. Prüfung gebucht ist, mit Art und Notiz wie auf dem Rückgabebeleg), Kontakte (Ausleihende Person, Ausgeliehen für, FSR mit `organization.phone`, `legal.contact_email` und den beteiligten Mitgliedern mit Namen), Benachrichtigungen.
  - *Material:* vor der Ausgabe die Positionen mit dem aktuellen Inhalt der Boxen zum Lesen, ab der Ausgabe die Zeilen, die gegangen sind, zum Abhaken (`loan_items.borrower_checked_at`). Eine Box hakt ihren Inhalt mit ab, eine zurückgenommene Zeile auch ihre Box; „zurücksetzen“. Der Stand gilt für alle mit dem Link und ist nur eine Hilfe: er ersetzt weder Rückgabe noch Pack-PIN.
  - *Chat:* siehe unten.
- **Live:** Die Seite fragt alle 5 Sekunden `…/poll` (Stand, neue Nachrichten, Haken). Zwei Handys sehen so denselben Stand.
- **Web-App:** eigenes Manifest je Buchung (`…/manifest.webmanifest`, Name „Ausleihe B-…“, `start_url` und `scope` = Link, `standalone`). Auf dem Home-Bildschirm ist die Seite eine eigene App, getrennt von Stocks; am iPhone ist das die Voraussetzung für Push.
- **Verlängerung anfragen** (nur ausgegeben, eine offene Anfrage je Buchung, `loan_extension_requests`): Wunschtermin und Notiz. Die Beteiligten im FSR bekommen „Verlängerung angefragt“, die Buchung zeigt eine Hinweisbox mit „Annehmen“ (ruft `ExtendLoan`, bei Kollision bleibt die Anfrage offen und die Meldung erscheint) und „Ablehnen“ (mit Antwort). Beides steht als Systemnachricht im Chat und geht an den Entleiher. Die Anfrage wird dabei gesperrt; ein zweiter Klick meldet „schon entschieden“. Kommt das Material vorher zurück (oder wird storniert), ist die Anfrage **erledigt** (`done`): Systemnachricht im Chat, keine Mail, sie zählt nicht mehr als offen.

Nicht sichtbar: Standorte, andere Buchungen, Unterschriftsbilder außerhalb der PDFs. Wer den Link hat (auch per Foto des QR-Codes), sieht Telefon und Anschrift und kommt an die PDFs mit Unterschrift; dagegen helfen „Sperren“ und „Neu ausstellen“.

## Chat

Je Buchung ein Chat zwischen Verleihseite und FSR (`loan_messages`, Komponente `ChatThread.vue` für beide Seiten im Stil eines Messengers: eigene Nachrichten rechts, Uhrzeit in der Blase, Tagestrenner, Verlauf scrollt in sich, Eingabe unten).

- Die Verleihseite schreibt als „Name (ausleihende Person)“ (Name der ausleihenden Person; ältere Nachrichten behalten „Entleiher (Name)“), Mitglieder mit ihrem Namen (in Stocks steht nur die eigene Nachricht rechts, die von Kolleg:innen links mit Namen), Stocks als Systemnachricht (Verlängerung, Mangel). Text bleibt Text, höchstens 2000 Zeichen, Links werden nicht anklickbar. Nach einer Stornierung ist der Chat nur noch lesbar.
- FSR-Seite: Karte „Chat“ auf der Buchung (`loans.manage`), Abfrage alle 5 Sekunden; wer die Buchung offen hat, hat gelesen. Zähler am Menüeintrag „Buchungen“ (gecacht, geleert beim Senden und Lesen), in der Buchungsliste, Filter „Ungelesene Nachricht“, Kachel auf dem Dashboard (dort auch offene Verlängerungsanfragen).
- Benachrichtigung an die Gegenseite: höchstens eine je 15 Minuten und Buchung, solange nichts gelesen wurde (`LoanNotifier::chat()`). Siehe nächster Abschnitt für die Empfänger. Ein Tipp auf die Push-Mitteilung öffnet den Chat (`?tab=chat` bzw. `#chat`).

## Nachrichten an Entleiher und FSR

Jede Nachricht ist eine Klasse in `modules/Loans/Notifications` auf Basis von `LoanEventNotification` (Kern-Helfer, siehe [NOTIFICATIONS.md](NOTIFICATIONS.md)). Mail und Push entstehen aus demselben Inhalt; Anhänge nur per Mail, Push ohne Anschrift und Pack-PIN.

| Nachricht (`type`) | Auslöser | Empfänger | Anhang |
|---|---|---|---|
| Buchung bestätigt (`confirmed`) | `ConfirmLoan`, im Dialog abwählbar | Entleiher-Seite, immer per Mail | Buchungsbestätigung |
| Erinnerung Abholung (`pickup_reminder`) | `loans.remind_pickup_hours` vor der Abholung, bestätigt | Entleiher-Seite | – |
| Ausgabe erfolgt (`issued`) | `IssueLoan::complete()` (auch Nachausgabe) | Entleiher-Seite, immer per Mail | Leihvertrag, Materialliste dieser Ausgabe |
| Erinnerung Rückgabe (`return_reminder`) | `loans.remind_return_hours` vor der Rückgabe, etwas ist draußen | Entleiher-Seite | – |
| Überfällig (`overdue`, Stufe 1–3) | `Loan::overdue()`, nach `loans.overdue_days` (1, 3, 7) | Entleiher-Seite, immer per Mail; ab Stufe 2 auch die Beteiligten (`overdue_staff`) | – |
| Neue Chat-Nachricht (`chat`, `chat_staff`) | Chat | Gegenseite | – |
| Verlängerung angefragt (`extension_requested`) | Verleihseite | Beteiligte | – |
| Verlängerung entschieden (`extension_decided`) | Annehmen oder Ablehnen | Entleiher-Seite | – |
| Rückgabe gebucht (`returned`) | `ReturnLoan` (auch ungeprüft, mit Hinweis) | Entleiher-Seite, immer per Mail | Rückgabebeleg |
| Mangel gemeldet (`defect`) | Rückgabe oder Prüfung mit Mangel | Entleiher-Seite | – |
| Storniert (`cancelled`) | `CancelLoan` nach einer Bestätigung | Entleiher-Seite | – |

- **Entleiher-Seite** = Mail an die ausleihende Person und an den Kontakt unter „Ausgeliehen für“, falls das ein anderer Kontakt mit E-Mail ist (`Loan::routeNotificationForMail()`), und Push an die Geräte, die es auf der Verleihseite eingeschaltet haben. Was davon kommt, stellt die ausleihende Person auf der Verleihseite ein (`loans.notification_preferences`, gilt für alle mit dem Link); die Pflicht-Mails lassen sich nicht abschalten. Fehlt die Mail-Adresse, entfällt die Mail; die Buchung zeigt einen Hinweis.
- **Beteiligte** = wer die Buchung angelegt, ausgegeben oder im Chat geantwortet hat, mit aktivem Konto und `loans.manage`, je nach eigener Einstellung im Profil: E-Mail erst, wenn sie im Profil eingeschaltet ist, Push auf ihre eingeschalteten Geräte. Hat niemand etwas eingeschaltet, geht nichts raus. Nur ohne aktive Beteiligte geht die Mail an `legal.contact_email` (`LoanNotifier`).
- **Protokoll** (`loan_notifications`, Karte „Nachrichten“ auf der Buchung): je Empfänger und Kanal eine Zeile, geschrieben nach dem Versand (Listener auf `NotificationSent`). Erinnerungen schreiben vorher eine Zeile „ausgelöst“ (Kanal `trigger`), auch wenn niemand sie bekommt; daran erkennt `loans:remind`, was schon raus ist. Jede Erinnerung merkt sich den Termin, um den es ging (`due_at`: Abholung bzw. Rückgabe): Nach einer Verlängerung oder einem neuen Abholtermin kommen Erinnerung und Überfällig-Stufen neu. Eine von Hand geschickte Erinnerung ersetzt die automatische für denselben Termin.
- **Erinnerungen:** `php artisan loans:remind` alle 15 Minuten (Dienst `scheduler`, nur wenn das Modul an ist), mehrfaches Laufen ist ungefährlich. Nicht abgeholte Buchungen und ein verfallener Rest bekommen keine Überfällig-Nachricht. Wurde eine Buchung erst innerhalb der Erinnerungsfrist bestätigt, kommt keine Abholerinnerung (die Bestätigung nennt den Termin gerade). Mails an zwei Kontakte (ausleihende Person und „Ausgeliehen für“) grüßen beide. Täglich löscht der Scheduler die Push-Abos gesperrter und abgelaufener Verleihseiten.
- **Von Hand:** „Erinnerung senden“ auf der Buchung (Bestätigung, Abholung, Ausgabe, Rückgabe, Überfällig mit der aktuellen Stufe); das Protokoll zeigt, wer sie geschickt hat. Die E-Mail geht dabei auch raus, wenn der Entleiher die Nachricht auf der Verleihseite abgeschaltet hat (`LoanEventNotification::forcesMail()`), Push folgt weiter seinen Einstellungen. Ohne E-Mail-Adresse warnt das Fenster, dass nur Push rausgeht.
- **Texte:** fester Aufbau je Nachricht, dazu je Nachricht ein Zusatztext in den Einstellungen mit `{number}`, `{pickup}`, `{return}`, `{responsible}`. Mails werden von Laravel maskiert.

## Rückgabe

„Zurücknehmen“ auf der Buchung oder „Rückgabe dieser Buchung“ auf der Scan-Karte eines ausgegebenen Gegenstands (`/loans/{id}/return`, `ReturnLoan`). Der Stand liegt auf dem Server wie bei der Ausgabe.

Schritte: **Material → Übersicht → Unterschriften**. Die Übersicht zeigt, was in Ordnung zurück ist, was einen Mangel hat und was ausgegeben bleibt (Teilrückgabe), bevor jemand unterschreibt. Weiter geht es, sobald eine Position erledigt ist. „Ungeprüft annehmen“ im ersten Schritt überspringt das Zählen. Die Prüfung hat zwei Schritte: **Prüfen → Abschluss**, der Abschluss öffnet sich erst, wenn jede Position erledigt ist.

- **Scannen:** Jede offene Zeile wird abgehakt (Scan der Nummer, auch bei Mengen; von Hand mit Vermerk im Beleg). Eine abgehakte Box hakt ihren Inhalt mit ab, Mengen mit der eingetragenen Anzahl (ohne Eintrag voll); eine falsche Anzahl lässt alles offen; der letzte abgehakte Inhalt hakt die Box ab. Ausnahme: Kam die Box beim letzten Mal ungeprüft zurück, muss man den Inhalt einzeln abhaken. Bei der späteren **Prüfung** hakt die Box nichts mit ab, dort wird jede Zeile einzeln angesehen.
- **Mengen:** Man trägt die gezählte Anzahl ein, vor oder nach dem Abhaken; eine geänderte Anzahl an einer abgehakten Zeile wird sofort übernommen. Fehlt etwas, steht die Zeile auf „fehlt“. Verbrauchsmaterial hat zwei Felder (seit 28.11.2026, Entscheidung von Maurice): „zurück“ und „verbraucht“ (`consumed_quantity`); „verbraucht“ ist mit „ausgegeben minus zurück“ vorbelegt und änderbar, was dann noch fehlt, zeigt die Zeile rot („1 Rollen fehlen“) und gilt als fehlend. Beim Buchen geht das Verbrauchte vom Bestand ab (Bewegung `consume`). Angezeigt wird der Verbrauch an der Zeile der Rückgabe, an der Position auf der Buchungsseite, im Rückgabebeleg („3 verbraucht“) und auf der Verleihseite („6 Rollen, davon 3 verbraucht“). Nur Verbrauchsmaterial kann verbraucht sein. Fehlende Stücke bleiben als Zahl an der Zeile (`missing_quantity`), der Gegenstand behält seinen Bestand. Was fehlt, ist danach **vermisst**, siehe unten. Ein Mangel (beschädigt, verschmutzt) an einer Mengenzeile übernimmt die eingetragene Anzahl und vermerkt die fehlenden Stücke in der Notiz.
- **Mängel:** an jeder Zeile fehlt, beschädigt, verschmutzt oder unvollständig, mit Notiz und Fotos. „Beschädigt“ ändert den Zustand mit dem Dialog aus Phase 1 und verweist auf die Buchung (`item_condition_changes.loan_id`); „verschmutzt“ und „unvollständig“ schreiben einen Eintrag mit Fotos in den Verlauf, ohne den Zustand zu ändern. Ein schon bei der Ausgabe vermerkter Mangel steht an der Zeile. Ein fehlendes Einzelstück, auch aus einer Box, hat danach keinen Ort.
- **Unterschriften:** Rückgebender (Name änderbar) und Annehmender, oder auf Papier. Eigenbedarf ohne Unterschriften.
- **Buchen:** Nur die abgehakten oder markierten Zeilen werden gebucht, mit eigenem Rückgabebeleg und Bewegung `return`. Was noch fehlt, lässt die Buchung ausgegeben (**Teilrückgabe**). Sind alle Zeilen gebucht: ohne Abweichung „abgeschlossen“, sonst „abgeschlossen mit Mängeln“; die Mängel erscheinen im Dashboard, bis `loans.cancel` sie mit Notiz abschließt.
- **Ungeprüft annehmen:** bucht alles Offene ohne einzelnes Abhaken; beide unterschreiben, der Beleg trägt „ungeprüft, Mängel vorbehalten“, die Frist stoppt. Die Buchung steht auf „angenommen, ungeprüft“ und unter „Prüfung offen“. Eine Frist für die Prüfung gibt es nicht.

## Prüfung und Einräumen

**Prüfung** (`/loans/{id}/inspect`): dieselbe Ansicht für die ungeprüft angenommenen Zeilen. Jede Zeile einzeln abhaken oder als Mangel vermerken; „alles vollständig“ gibt es hier nicht. „Prüfung abschließen“ geht erst, wenn jede Zeile erledigt ist, und schließt die Buchung ab.

**Ungeprüfte Boxen** lassen sich neu verleihen. Der Hinweis steht an der Box, in der Verfügbarkeit der neuen Buchung und auf ihrer Materialliste. Er verschwindet erst mit der Prüfung; „alles vollständig“ ist für diese Boxen auch bei der nächsten Rückgabe gesperrt. Fehlt später etwas, zeigen beide Buchungen die Zeile.

**Vermisst** (`loan_items.missing_item_id` für Einzelstücke, `missing_quantity` für Mengen, `ResolveMissing`): Ein fehlendes Einzelstück (auch aus einer Box) oder fehlende Stücke eines Mengenartikels sind nach der Rückgabe vermisst. Ein Einzelstück liegt dann nirgends, trägt den Hinweis „Vermisst seit der Rückgabe von B-…“ (Seite, Scan-Karte, mit „Wieder da melden“) und lässt sich nicht buchen (`Availability::problemOf`). Vermisste Stücke eines Mengenartikels zählen weder als frei noch als hier („2 Stück vermisst seit …“), der Rest bleibt buchbar. Die Buchung zeigt sie im Abschnitt „Vermisst“:
- **Wieder da** (`loans.issue`): Stücke eines Mengenartikels zählen sofort wieder als Bestand (der Gegenstand hat seinen Ort behalten). Ein Einzelstück kommt auf die Liste „Noch nicht eingeräumt“ und wird wie nach einer Rückgabe eingeräumt. Ist danach nichts mehr vermisst und nichts beschädigt oder verschmutzt, schließen sich die Mängel von selbst („Alles Fehlende ist wieder da.“).
- **Mängel abschließen** (`loans.cancel`): Was dann noch vermisst ist, wird als verloren ausgemustert (Grund „verloren“, die Notiz im Vermerk), bei Mengen nur die fehlende Anzahl; der Dialog nennt es vorher.
- Bekommt ein vermisster Gegenstand auf anderem Weg einen Ort (Umlagern) oder wird zurückgebucht, ist er nicht mehr vermisst (`LoanItem::scopeStillMissing`).

**Einräumen** (Verleih › Rückgaben, `StowItem`): Liste „Noch nicht eingeräumt“ mit Stammplatz. Gegenstand scannen, dann das Regal: Der Gegenstand wird dorthin umgelagert (der Stammplatz wird bestätigt, ein anderer Ort wird genannt). Bei einem Mengenartikel nennt die Liste einen Vorschlag („Vorschlag R03.4“: die Stelle, von der die Stücke kamen, sonst der Stammplatz); die zurückgekommenen Stücke kommen an die gescannte Stelle, welche es auch ist (`StockBook::putBack`, seit 28.11.2026). Stücke im Inhalt einer Box kommen schon bei der Prüfung zurück in die Box. Zurückgekommene Stücke zählen schon vor dem Einräumen als frei und dürfen gleich wieder raus. Ein Gegenstand, der auf anderem Weg einen Ort bekommt, gilt als eingeräumt; eine Mengenzeile, von der nichts zurückkam (alles verbraucht oder fehlend), gilt beim Buchen als eingeräumt. Die Seite zeigt außerdem „Prüfung offen“ und „Mängel offen“.

## Bestandteile

Seit 28.11.2026 (Entscheidungen von Maurice). Gegenstände mit Bestandteilen ([INVENTORY.md](INVENTORY.md#bestandteile)) zeigen sie bei Ausgabe, Rückgabe und Prüfung als Unterpunkte der Zeile (`ComponentChecks.vue`); gespeichert wird je Zeile, Bestandteil und Phase in `loan_component_checks` (`Actions\CheckComponents`, Daten für Seiten und Dokumente `Support\LoanComponents`).

- **Einzelstücke und Boxen, Ausgabe:** Jeder Bestandteil wird abgehakt, mit „fehlt“ (vorbelegt mit dem, was am Gegenstand schon fehlt; „Alle abhaken“ hakt den Rest so ab). Ein Bestandteil ohne Haken **gilt beim Abschluss als ganz fehlend**. Das Ergebnis wird zu `item_components.missing`; fehlt nichts, ist der Gegenstand vollständig geprüft (`components_checked_at`), sonst nicht. Die Materialliste nennt es („Unvollständig ausgegeben, es fehlt: 1 × Hammer“), die Seite zeigt es unter der Liste; ein Mangel ist es nicht.
- **Einzelstücke und Boxen, Rückgabe und Prüfung:** dieselben Unterpunkte, „fehlt“ vorbelegt mit dem Stand der Ausgabe. Beim Buchen gilt wieder: ohne Haken fehlt der Bestandteil. Fehlt mehr als bei der Ausgabe, wird die Zeile automatisch **„unvollständig“** („Es fehlen 1 × Hammer.“, Eintrag im Verlauf über `RecordDefect`), die Buchung schließt mit Mängeln, der Entleiher bekommt die Mangelmeldung. Was bei der Ausgabe schon fehlte, zählt nicht gegen ihn; ohne Prüfung bei der Ausgabe (vor den Bestandteilen ausgegeben oder Bestandteil später angelegt) gilt der Stand am Gegenstand. „Ungeprüft annehmen“ lässt die Bestandteile bis zur Prüfung offen. Eine fehlende Zeile bringt keine Bestandteile zurück.
- **Sets** (Mengenartikel mit Einheit „Hat Bestandteile“): bei der Ausgabe nur zur Info („je Set“, „fehlt insgesamt“), bei der Rückgabe je Bestandteil „Es fehlen“ für die zurückgekommenen Sets (höchstens Anzahl × Sets). Das kommt zu `missing` dazu (der Gegenstand ist dabei gesperrt, zwei Rückgaben desselben Sets addieren beide) und macht die Zeile „unvollständig“. Aufgefüllt wird auf der Gegenstandsseite („Fehlende eintragen“, 0).
- **Dokumente:** Materialliste mit den Bestandteilen unter dem Namen (Kästchen; Sets „je Set“), Fehlendes mit „(fehlt n)“; Rückgabebeleg mit „Bestandteile, es fehlen: …“ und „fehlte schon bei der Ausgabe“. Bestandteile einer Box stehen vor ihrem Inhalt.
- **Packen und Verleihseite:** Die öffentliche Box-Seite hat die Bestandteile von Einzelstücken und der Box selbst als Unterpunkte zum Abhaken; sie zählen bei der Pack-PIN-Kontrolle mit (Schlüssel `Nummer#Index`). Die Verleihseite zeigt Bestandteile als Unterpunkte der Checkliste, abgehakt nur im Browser (`localStorage`), ohne Fehlzahlen am Gegenstand; nur was bei der Ausgabe fehlte, steht dort („Fehlte schon bei der Ausgabe“).

## Am Gegenstand

Ausgegebene Gegenstände stehen nicht unter „Ohne Platz“ (`LoanAwayItems`, siehe [INVENTORY.md](INVENTORY.md)); zurück, aber nicht eingeräumt, und vermisst stehen dort wieder.

Über die Erweiterungspunkte des Kerns ([MODULES.md](MODULES.md#gegenstände), `Support\LoanItemInfo`):

| Hinweis | Wo | Sperre | Aktion auf der Scan-Karte |
|---|---|---|---|
| „Ausgegeben an … bis …“ bzw. „seit … Tagen überfällig“ | Seite, Liste (Abzeichen), Scan-Karte | ja | Rückgabe dieser Buchung (`loans.issue`) |
| „Ungeprüft zurück aus …“ | Seite, Liste, Scan-Karte | nein | – |
| „Zurück aus …, noch nicht eingeräumt“ | Seite, Liste, Scan-Karte | nein | Einräumen (`loans.issue`) |
| „Gebucht in …“, „Vorgemerkt im Entwurf …“; für den Inhalt einer Box „Gebucht mit der Box … in …“ | Seite, Scan-Karte | nein | – |
| – | Scan-Karte eines verleihbaren Gegenstands | – | Zur Buchung hinzufügen (`loans.manage`) |

Die öffentliche Ansicht zeigt nichts davon (kein Entleiher, keine Buchung).

## Archiv

Seit Review Phase 5. Fertige Buchungen (abgeschlossen, mit Mängeln, storniert; `LoanStatus::finished()`) lassen sich von Hand archivieren (`ArchiveLoan`): Knopf „Archivieren“ auf der Buchung oder Mehrfachauswahl in der Liste. Das Archiv nimmt sie nur aus der Buchungsliste, der Schalter „Archiv“ zeigt dann nur archivierte. Kontaktseite, Reiter „Verleih“ am Gegenstand, Veranstaltung, Kalender und Dashboard bleiben unverändert und zeigen das Abzeichen „archiviert“; Verleihseite, Dokumente und Erinnerungen laufen wie vorher. „Aus dem Archiv holen“ steht im Hinweis oben auf der Buchung. Kein automatisches Archivieren. Recht `loans.archive`; beides steht im Protokoll (`archived_at`, `archived_by`).

## Einstellungen

Verwaltung › Einstellungen › Verleih (`loans.settings`):

| Schlüssel | Bedeutung |
|---|---|
| `loans.lender` | Verleiher im Vertrag, Vorgabe „Studierendenschaft der FH Aachen, vertreten durch den Fachschaftsrat …“; die richtige Bezeichnung klärt der FSR mit dem AStA |
| `loans.place` | Ort der Unterschrift; leer: der Ort aus der Anschrift der Organisation |
| `loans.buffer_hours` | Stunden, die zwischen zwei Buchungen frei bleiben (0 bis 168) |
| `loans.number_prefix` | Präfix der Buchungsnummer, Vorgabe `B` |
| `loans.contract_template` | eigener Vertragstext; leer: der mitgelieferte |
| `loans.page_days_after_close` | Tage, die der Link der Verleihseite nach Abschluss oder Storno noch gilt, Vorgabe 30 |
| `loans.remind_pickup_hours`, `loans.remind_return_hours` | Erinnerung so viele Stunden vor Abholung bzw. Rückgabe, Vorgabe 24, 0 = aus |
| `loans.overdue_days` | Stufen der Überfällig-Nachrichten in Tagen, Vorgabe „1, 3, 7“ (höchstens fünf) |
| `loans.pickup_place` | Abholort auf Seite und in Nachrichten; leer: Anschrift der Organisation |
| `loans.mail_texts` | Zusatztext je Nachricht (nur gefüllte werden gespeichert) |

Dazu die Liste der Fachschaften und eine Vorschau des Vertrags mit Beispielwerten (auch als PDF). Zeiten gelten in der Zeitzone `APP_TIMEZONE` (Vorgabe `Europe/Berlin`).

## Rechte

| Recht | Erlaubt | Freies Mitglied | FSR-Mitglied | Vorstand | Admin |
|---|---|---|---|---|---|
| `loans.view` | Buchungen, Kalender, Reiter am Gegenstand, Reiter „Material“ an der Veranstaltung | ja | ja | ja | ja |
| `loans.manage` | Buchungen anlegen, ändern, bestätigen, verlängern, Pack-PIN; Kontakte; vorgeschlagene ausleihende Person einer Veranstaltung; Kontaktdaten sehen; Chat, Verleihseite sperren und neu ausstellen, Verlängerungsanfragen, „Erinnerung senden“, Benachrichtigungen des Verleihs im Profil | – | ja | ja | ja |
| `loans.issue` | Ausgabe, Rückgabe, Prüfung, Einräumen, Liste „Rückgaben“ | – | ja | ja | ja |
| `loans.cancel` | Stornieren, Mängel abschließen | – | – | ja | ja |
| `loans.settings` | Leihvertrag, Verleiher, Puffer, Präfix, Fachschaften | – | – | ja | ja |
| `loans.archive` | Fertige Buchungen archivieren und zurückholen (Review Phase 5) | – | – | ja | ja |
| `loans.contacts.delete` | Kontakte mit Buchungen löschen, der Name bleibt an den Buchungen (Review Phase 5) | – | – | ja | ja |

Die Vorgaben stehen unter `start_roles` in `module.json` und gelten bei der Einrichtung; in bestehenden Instanzen vergibt man sie in der Rollenverwaltung (Admin bekommt neue Rechte über `stocks:sync`). Die Pack-PIN braucht kein Recht, nur die PIN; die Verleihseite nur den Link. Phase 5 brachte keine neuen Rechte, Review Phase 5 die beiden letzten.

## Datenbank

| Tabelle | Wichtige Spalten |
|---|---|
| `councils` | `number`, `name`, `is_active` |
| `contacts` | `name`, `email`, `phone`, `street`, `zip`, `city`, `council_id` (leer = privat), `notes` |
| `events` | gehört seit 18.12.2026 dem Modul Veranstaltungen ([EVENTS.md](EVENTS.md)); der Verleih nutzt daran `responsible_contact_id` (vorgeschlagene ausleihende Person) und `responsible_name` (Name eines gelöschten Kontakts) |
| `loans` | `number`, `status`, `kind`, `borrower_contact_id`, `responsible_contact_id`, `responsible_user_id`, `issuer_id`, `event_id`, `pickup_at`, `return_at`, `confirmed_at`, `issued_at`, `returned_at`, `inspected_at`, `defects_closed_at`, `defects_note`, `purpose`, `notes`, `pack_pin` (verschlüsselt), `pin_attempts`, `contract_text`, `cancelled_at`, `cancelled_reason`, `created_by` |
| `loan_items` | `loan_id`, `parent_id` (Zeile einer Box), `item_id`, `quantity` (bei Mengen: wie viele gehen bzw. draußen sind), `condition_at_issue`, `checked_at`/`_by`/`_by_scan` (Ausgabe), `return_checked_at`/`_by`/`_by_scan` (Rückgabe oder Prüfung, noch nicht gebucht), `returned_quantity`, `return_state` (ok, missing, damaged, dirty, incomplete), `return_note`, `issued_at` und `issue_document_id` (mit welcher Materialliste die Zeile ging; leer: Rest), `issue_state` und `issue_note` (Mangel bei der Ausgabe), `returned_at`, `return_document_id`, `inspected_at`, `inspected_by`, `stowed_at`, `missing_item_id` (vermisstes Einzelstück), `missing_quantity` (vermisste Stücke einer Mengenzeile), `missing_resolution` (found, lost), `missing_resolved_at` |
| `loan_documents` | `loan_id`, `type` (confirmation, contract, list, return_receipt, paper_scan), `snapshot` (JSON), `hash`, `path` (nur Papier-Scan), `created_by` |
| `loan_signatures` | `loan_id`, `loan_document_id`, `role` (responsible, issuer, returner, receiver), `name`, `image`, `signed_at`, `user_id`, `device`, `document_hash`, `on_paper` |
| `loan_box_checks` | `loan_item_id`, `name`, `ticks` (JSON), `total`, `checked_at` |
| `loan_component_checks` (28.11.2026) | `loan_item_id`, `item_component_id` (leer: Bestandteil gelöscht), `phase` (issue, return), `name`, `quantity`, `missing` (Einzelstück: was fehlte; Set: was in den zurückgekommenen Sets fehlt), `checked_by`, `checked_at` (leer: nicht abgehakt, beim Abschluss als fehlend gebucht) |
| `loans` (Phase 5) | `access_version` (Version des Schlüssels), `access_blocked_at`, `notification_preferences` (JSON, Einstellungen der Verleihseite, nur Abweichungen) |
| `loan_items` (Phase 5) | `borrower_checked_at` (Checkliste der Verleihseite) |
| `loans` (Review Phase 5) | `archived_at`, `archived_by`; `borrower_name`, `responsible_name` (Name eines gelöschten Kontakts); Kontakt-Verweise jetzt `nullOnDelete` |
| `loan_messages` | `loan_id`, `sender` (contact, user, system), `user_id`, `author_name`, `body`, `read_by_staff_at`, `read_by_contact_at` |
| `loan_extension_requests` | `loan_id`, `requested_return_at`, `note`, `status` (open, accepted, declined, done), `answer`, `decided_by`, `decided_at`; auditiert |
| `loan_notifications` | `loan_id`, `type`, `stage`, `due_at` (Termin einer Erinnerung), `channel` (mail, push, trigger), `recipient`, `sent_by` (leer = automatisch), `sent_at` |

Push-Abos der Verleihseite liegen in der Kern-Tabelle `push_subscriptions` (`subscribable` = die Buchung).

Im Kern: Bewegungsarten `issue` und `return` und der Fremdschlüssel für `item_condition_changes.loan_id`. Ob ein Gegenstand ausgegeben, ungeprüft oder noch nicht eingeräumt ist, steht nicht in einer Spalte des Kerns; der Kern fragt das Modul. Buchungen mit Ausgabe werden nie gelöscht, nur Entwürfe.

## Routen

Alle unter `/loans` hinter `auth` und `module:loans`; ausgeschaltet antworten sie mit 404.

| Bereich | Adressen |
|---|---|
| Buchungen | `/loans`, `/loans/create`, `/loans/{id}`, `/loans/{id}/edit`, `confirm` (mit `notify`), `extend`, `cancel`, `pin`, `close-defects`, `positions`, `/loans/search-items`, `/loans/add-item/{item}` |
| Archiv (`loans.archive`) | `POST`/`DELETE /loans/{id}/archive`, `POST /loans/archive` (`ids`) |
| Chat, Verleihseite, Nachrichten (`loans.manage`) | `GET`/`POST /loans/{id}/messages`, `page/block`, `page/reissue`, `extension-requests/{id}/accept`, `extension-requests/{id}/decline`, `remind` |
| Ausgabe | `/loans/{id}/issue`, `issue/check`, `issue/rows/{row}/uncheck`, `issue/rows/{row}/defect`, `issue/rows/{row}/reset-defect`, `issue/rows/{row}/drop`, `issue/rows/{row}/components`, `issue/responsible`, `issue/complete`, `/loans/{id}/preview/{contract,list}.pdf` |
| Rückgabe, Prüfung | `/loans/{id}/return`, `/loans/{id}/inspect`, je `check`, `rows/{row}/defect`, `rows/{row}/reset`, `rows/{row}/components`; `return/complete`, `return/unchecked`, `inspect/complete` |
| Rückgaben, Einräumen | `/loans/returns`, `/loans/returns/stow` |
| Kurzinfo (JSON, Fenster am Kiosk) | `/loans/{id}/details` |
| Dokumente | `/loans/{id}/confirmation.pdf`, `/loans/{id}/documents/{document}` |
| Kalender | `/loans/calendar`, `/loans/calendar/loans`, `/loans/calendar/timeline`, `/loans/items/{item}`, `/loans/stats` |
| Kontakte | `/loans/contacts…` |
| Veranstaltung (Reiter „Material“) | `GET /loans/events/{id}/material` (JSON, `loans.view`), `PUT /loans/events/{id}/borrower` (`loans.manage`); `/loans/events` und `/loans/events/{id}` leiten auf `/events…` um |
| Einstellungen | `/loans/settings`, `/loans/settings/preview.pdf`, `/loans/councils…` |
| Öffentlich (ohne Anmeldung) | `POST /s/{code}/pack-pin`, `POST /s/{code}/box-check` (Rate Limit `short-links`) |
| Verleihseite (ohne Anmeldung, `loan.page`) | `/v/{id}/{token}` (`?tab=chat` oder `?tab=material`), `…/poll`, `…/manifest.webmanifest`, `…/documents/{document}`, `POST …/messages`, `…/ticks`, `…/extension`, `…/pin`, `…/push` (auch `DELETE`), `PUT …/notifications`; Rate Limits `loan-page` (60/min je Adresse und Buchung, dazu 600/min je Adresse), `loan-page-messages` (10/min, auch Verlängerung), `loan-page-pin` (5/h), `loan-page-push` (10/h), je Adresse und Buchung, damit Entleiher hinter einer gemeinsamen Adresse (Hochschul-WLAN) sich nicht gegenseitig ausbremsen; im Hintergrund fragt die Seite nicht nach |
| Kiosk (Modul Kiosk) | `/kiosk/loans`, `/kiosk/loans/find` und Ausgabe, Rückgabe, Prüfung, Einräumen, Kurzinfo, „Wieder da“ und Mängel abschließen unter `/kiosk/loans/…` aus `routes/kiosk.php`, siehe [KIOSK.md](KIOSK.md#verleih-am-kiosk) |

## Sicherheit

- Kontaktdaten nur mit `loans.manage`; die öffentliche Box-Seite zeigt vor der richtigen PIN nichts von einer Buchung, danach nur Nummer und Zeitraum.
- Pack-PIN verschlüsselt, Vergleich mit `hash_equals`, nach fünf Fehlversuchen je Box und Adresse 15 Minuten Wartezeit, Rate Limit der Kurzlinks. Die Spalte `loans.pin_attempts` wird nicht mehr genutzt.
- Unterschriften nur als geprüftes PNG bis rund 400 KB; Vertragstext maskiert, bevor er ausgezeichnet wird.
- Unterschriebene Dokumente (Vertrag, Materialliste, Rückgabebeleg, Foto des Blatts) und Unterschriftsbilder nur mit `loans.issue` oder `loans.manage` (`LoanController::canSeeDocuments()`); wer nur `loans.view` hat, sieht Positionen und Status. Die Buchungsbestätigung mit PIN nur mit `loans.manage`.
- Die Prüfsumme der Dokumente liegt neben ihrem Inhalt: Sie zeigt versehentliche Änderungen, schützt aber nicht vor jemandem mit Schreibzugriff auf die Datenbank.
- Archivieren und Löschen von Kontakten mit Buchungen prüfen ihr Recht auf dem Server, nicht nur am Knopf. Das Protokoll eines gelöschten Kontakts behält keine Kontaktdaten (`Contact::transformAudit()`, `DeleteContact`).
- Ausgegebene Gegenstände sind gegen Umlagern und Ausmustern gesperrt; die Sperre prüfen die Actions des Kerns, nicht nur die Oberfläche.
- Verleihseite: Schlüssel 256 Bit, nicht gespeichert, Vergleich mit `hash_equals`, 404 bei jedem Fehler, `noindex` und `no-referrer`, eigene Rate Limits. Routen binden Dokument, Zeile und Nachricht immer an die Buchung des Links. Push-Endpunkte nur von bekannten Push-Diensten (https), höchstens 10 Geräte je Buchung. Push-Inhalte ohne Anschrift und Pack-PIN.

## Code

| Was | Wo |
|---|---|
| Provider, Rechte | `modules/Loans/LoansServiceProvider.php`, `module.json` |
| Vorgänge | `modules/Loans/Actions` (`SaveLoan`, `ChangePositions`, `ConfirmLoan`, `CancelLoan`, `ExtendLoan`, `IssueLoan`, `ReturnLoan`, `StowItem`, `CheckBox`) |
| Verleihseite, Chat, Nachrichten | `Http/LoanPageController.php`, `Http/LoanPageAccess.php`, `Http/ChatController.php`, `Http/BorrowerPageController.php`, `Support/LoanPage.php`, `Support/LoanPageData.php`, `Support/LoanNotifier.php`, `Support/Reminders.php`, `Notifications/`, `Console/RemindCommand.php`; Seiten `pages/Page/Show.vue`, Komponenten `ChatThread.vue`, `LoanChat.vue`, `PageCard.vue`, `MessageLog.vue` |
| Verfügbarkeit, Dokumente, Vertrag | `modules/Loans/Support` |
| Seiten und Komponenten | `modules/Loans/resources/js` (Startseite am Kiosk: `pages/Kiosk.vue`, `Http/KioskLoanController.php`) |
| PDFs | `modules/Loans/resources/views/pdf` |
| Herkunft einer Buchung für andere Module | `Support/LoanOrigins` (`add(fn (Loan) => [label, text, href] \| null, Modul)`), angezeigt auf der Seite der Buchung; z. B. „Aus Anfrage …“ der öffentlichen Seite |
| Demo-Daten | `modules/Loans/Support/LoansDemo.php`, siehe [DEMO.md](DEMO.md) |
| Tests | `modules/Loans/tests` (Basisklasse `LoansTestCase`) |
