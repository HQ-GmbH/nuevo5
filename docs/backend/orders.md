# Bestellungen (C3b)

Modul `orders` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/orders.md`](../admin-api/orders.md).

Teilschritte von C3b (Bestellungen), festgelegt am 17.12.2026 nach der Funktionsliste des Ext-JS-Moduls (`themes/Backend/ExtJs/backend/order/`, Controller `Order`, `OrderProductSearch`, Statusmail aus `sOrder`, Dokumente aus `Shopware_Components_Document`):

| Schritt | Inhalt |
|---|---|
| C3b1 | Liste: Spalten, Filter (Zeitraum, Bestell- und Zahlungsstatus, Zahlungs- und Versandart, Kundengruppe, Artikelnummer, Shop, Partner, Rechnungs- und Lieferland, Hersteller), Suche, Sortierung und Seitengröße wie im Ext-JS-Modul; Positionen und Dokumente der markierten Bestellung; Löschen (Lagerbestand wird wie bisher zurückgebucht) |
| C3b2 | Detail: Übersicht mit Adressen, Zahlungsart und Angaben zur Bestellung; bearbeitbar „bezahlt am“, Tracking-Code, Versandkosten, Kommentare (intern, extern, Kunde) und Freitextfelder; Schutz gegen gleichzeitiges Bearbeiten; Statusverlauf; Kunde öffnen |
| C3b3 | Bestell- und Zahlungsstatus ändern, in der Liste und im Detail, mit Statusmail-Dialog: Vorlage, Text bzw. HTML vor dem Versand bearbeiten, Dokumente anhängen |
| C3b4 | Details: Shop, Rechnungs- und Lieferadresse mit Freitextfeldern, Zahlungsart, Versandart |
| C3b5 | Positionen: hinzufügen mit Artikelsuche, ändern, löschen (auch mehrere), Freitextfelder; Summen und Steuer wie bisher über die Neuberechnung des Kerns |
| C3b6 | Dokumente: erzeugen (Rechnung, Lieferschein, Gutschrift, Stornorechnung) mit den Optionen des Ext-JS-Moduls, Vorschau, öffnen, löschen, Mail mit Dokument; dazu Status und Download der E-Rechnung (Admin-API seit 18.12.2026: `GET /v1/orders/{id}/documents/{documentId}/e-invoice` und `…/xml`, Roadmap R3) |
| C3b7 | Stapelverarbeitung: Status setzen, Dokumente erzeugen, Mails senden, zusammengefasstes PDF, in Schritten mit Fortschritt; abgebrochene Bestellung (Status −1) in eine Bestellung umwandeln |

Grundsätze für C3b:
- Die Admin-API nimmt je Endpunkt nur die Felder an, die das Modul bearbeitet, und prüft sie auf dem Server. Positionen und Dokumente werden immer über ihre Bestellung angesprochen (`/v1/orders/{id}/positions/{positionId}`, `/v1/orders/{id}/documents/{documentId}`).
- Rechte wie im Ext-JS-Modul (`order` `read`, `update`, `delete`, `deleteDocument`). Jede Aktion, die Daten ändert oder Mails versendet, verlangt `update` bzw. das passende Recht.
- Statusmail, Dokumente und Neuberechnung nutzen die vorhandenen Dienste des Kerns, damit die Ereignisse für Plugins wie bisher ausgelöst werden (`Shopware_Controllers_Backend_OrderState_*`, `Shopware_Controllers_Order_SendMail_Prepare`, `Shopware_Components_Document_*`, Doctrine-Ereignisse der Positionen).
- Ext-JS-Erweiterungen von Plugins (z. B. eigene Reiter) bleiben im klassischen Modul nutzbar.

C3b1 (Bestellliste) im Vergleich mit dem Ext-JS-Modul:
- Liste ohne Bestellungen ohne Bestellnummer und ohne Status −1 („Abgebrochen“) wie dort; solche Bestellungen sind auch über Positionen, Dokumente und Löschen nicht erreichbar (404).
- Filter wie dort, zusätzlich mit Operatoren nach dem Listen-Schema; Filter über Positionen (Artikelnummer, Hersteller) und die Suche in Dokumentnummern prüfen verknüpfte Zeilen mit `EXISTS`, damit eine Bestellung mit mehreren passenden Positionen nur einmal erscheint. Dafür kann eine Listenspalte jetzt verknüpfte Zeilen angeben und ihre Operatoren einschränken (`ListColumn`, Parameter `exists` und `operators`).
- Suche in denselben Feldern wie dort (Bestellnummer, Transaktions-ID, Kommentare, Kunde, Rechnungs- und Lieferadresse, Dokumentnummern).
- Namen von Zahlungsarten, Versandarten, Dokumentarten sowie Bestell- und Zahlungsstatus in der Sprache des Benutzers aus denselben Übersetzungen und Textbausteinen; fehlende Textbausteine werden beim Lesen nicht angelegt.
- Positionen zeigen den aktuellen Lagerbestand der Variante.
- Löschen über Doctrine wie dort (Lagerbestand wird über die Ereignisse der Positionen zurückgebucht). Anders als dort nur ohne Buchungsbelege: Bestellungen mit Rechnung, Gutschrift, Stornorechnung oder einer eigenen Dokumentart werden nicht gelöscht (409, `accounting_documents`; GoBD, Entscheidung vom 18.12.2026). Das Ext-JS-Modul löschte sie und ließ die PDF-Dateien ohne Zuordnung liegen. Die PDF-Dateien der Lieferscheine einer gelöschten Bestellung werden mit gelöscht.
- Oberfläche: Liste mit Filterbereich; ein Klick auf eine Bestellung zeigt Kunde, Kommentare, Positionen und Dokumente darunter. Bearbeiten, Status ändern und Dokumente öffnen bleiben bis C3b2 bis C3b7 im klassischen Modul, das die Seite mit der Bestellung öffnet.
- Rechte wie dort: `order` `read` für Liste, Filter, Positionen und Dokumente, `order` `delete` für Löschen.

C3b2 (Bestelldetail) im Vergleich mit dem Ext-JS-Modul:
- Seite „Bestellung“ mit den Angaben des Reiters „Übersicht“, beiden Adressen, Positionen und Dokumenten (nur lesen, wie in der Liste) und dem Statusverlauf.
- Änderbar: „bezahlt am“, Tracking-Code, Versandkosten brutto, netto und Steuersatz, die drei Kommentare und die Freitextfelder von `s_order_attributes`. Das Ext-JS-Modul übernahm beim Speichern alle Felder des Formulars über `fromArray`; die Admin-API nimmt nur diese Felder an, prüft Art, Länge und Bereich und lehnt andere ab.
- Schutz gegen gleichzeitiges Bearbeiten wie dort über `changed` (409 mit `code: changed`, Überschreiben mit `force`). Das Ext-JS-Modul ließ eine Sekunde Abweichung zu, die Admin-API vergleicht den gelesenen Wert genau.
- Neuberechnung der Gesamtbeträge über den `CalculationService` des Kerns wie dort, nur wenn sich die Versandkosten ändern. Bei anteiliger Steuerberechnung ist der Steuersatz der Versandkosten wie dort gesperrt, jetzt auch auf dem Server.
- Steuer der Versandkosten: Sie wird einmal berechnet und mit der Bestellung gespeichert, in ganzen Cent je Steuersatz (Tabelle `s_nuevo5_order_shipping_taxes`). Belege, E-Rechnung, DATEV-Export, Admin-API und REST-API lesen nur noch diese Zeilen.
  - Gerechnet wird an einer Stelle, `Nuevo5\Components\Order\ShippingTaxCalculator`: in der Kasse und danach nur, wenn sich Versandkosten oder Positionen der Bestellung ändern (`ShippingTaxSubscriber`, für beide Backends, die APIs und Plugins über die Modelle). Brutto der Zeilen = Versandkosten; bleibt ein Cent übrig, geht er an den Steuersatz mit dem größten abgerundeten Rest.
  - `follows_products` merkt sich, ob die Steuer den Artikeln folgt. Dann wird auch eine Bestellung mit einem Steuersatz aufgeteilt, sobald eine Position mit einem anderen dazukommt. Mit fester Steuer der Versandart oder einem von Hand gewählten Satz bleibt es bei diesem Satz.
  - Ist die Nettosumme eines Steuersatzes negativ (Position mit Minuspreis), bekommt er keinen Anteil; negative Versandanteile gibt es nicht.
  - Das Bestellfenster des Ext-JS-Moduls übernimmt nach geänderten Positionen Versandkosten, Satz und anteilige Berechnung aus der Antwort. Schickt es trotzdem einen veralteten Stand, erkennt `backend/Order/save` das an `isProportionalCalculation` und behält Netto und Satz der Bestellung; selbst umstellen lässt sich die anteilige Berechnung dort nicht.
  - Zeilen gelten nur, solange sie zu den Versandkosten in `s_order` passen. Ändert ein Plugin die Tabelle direkt, wird aus den Positionen gerechnet. Bestellungen aus der Zeit davor bekommen nachträglich keine Zeilen; ihre Belege rechnen mit der Formel von damals (`FormerTaxDivision`), damit die Werte des Kaufs bleiben.
  - Die Aufteilung selbst steht in `ProportionalTaxCalculator::calculate()`, für Versand, feste Gutscheine, Rabatte und Zuschläge gleich: Der Nettobetrag folgt dem Nettowert der Artikel je Steuersatz, danach kommt die Steuer dazu. Ist der Betrag brutto (Versand immer, sonst bei Kundengruppen mit Bruttopreisen), gilt Gesamtnetto = Betrag / Summe(Nettoanteil × (1 + Satz)). Beispiel: 8,90 € Versand, je 50 € brutto mit 7 % und 19 %: 4,16 € + 0,29 € und 3,74 € + 0,71 €, zusammen 7,90 € netto. Shopware 5 verteilte den Bruttobetrag nach den Nettowerten (4,38 € und 3,54 €, zusammen 7,92 €).
  - Bestellungen angebundener Systeme behalten ihre Beträge: Passt ihr Nettobetrag zur Formel von Shopware 5 besser, werden auch die Zeilen so aufgeteilt (`divideGiven()`, `fromAmounts()`). Nach einer Änderung im Shop gilt die neue Formel.
  - Rabatt, Gutschein und Zuschlag stehen schon immer je Steuersatz als Position in der Bestellung; feste Beträge werden jetzt ebenfalls in ganzen Cent aufgeteilt.
- IP-Adresse: Das Ext-JS-Modul kürzte sie erst im Browser. Die Admin-API sendet nur die gekürzte Adresse (IPv4 ohne den letzten Teil, IPv6 die ersten 48 Bit).
- Bestell- und Zahlungsstatus bleiben bis C3b3 (mit Statusmail) unverändert; Adressen, Zahlungs- und Versandart bis C3b4.
- Rechte wie dort: `order` `read` zum Lesen, `order` `update` zum Ändern.

C3b3 (Status und Mails) im Vergleich mit dem Ext-JS-Modul:
- Bestell- und Zahlungsstatus ändern auf der Bestellseite und für die gewählte Bestellung in der Liste, jeweils in einem Dialog (das Ext-JS-Modul änderte den Status in der Liste per Zeilenbearbeitung). Status −1 („Abgebrochen“) ist wie dort nicht wählbar.
- Speichern über Doctrine wie dort, damit der Statusverlauf mit dem Benutzer und die Ereignisse der Bestellung wie bisher entstehen; Schutz gegen gleichzeitiges Bearbeiten über `changed` wie beim Speichern der Bestellung. Die Bestellliste liefert dafür jetzt auch `changed`.
- Statusmail wie dort: Nach dem Speichern liefert die Admin-API den Entwurf aus der Vorlage `sORDERSTATEMAIL` mit der Nummer des neuen Bestellstatus, sonst des neuen Zahlungsstatus, erzeugt über `sOrder::createStatusMail` (Ereignisse `Shopware_Controllers_Backend_OrderState_Notify` und `_Filter`). Gesendet wird nur auf Wunsch, über `sOrder::sendStatusMail` (Ereignis `Shopware_Controllers_Backend_OrderState_Send_BeforeSend`, Blindkopie an die Adresse der Einstellung „Bestellstatus - Änderungen CC-Adresse“) nach dem Filter `Shopware_Controllers_Order_SendMail_Prepare`.
- Mail-Dialog: Vorlage wählen (alle Vorlagen, die das Ext-JS-Modul anbot: Dokument-Mails mit Standardvorlage, Dokumentarten und eigenen Vorlagen von Betreibern oder Plugins vom Typ „Dokument“, dazu die Vorlagen der Bestell- und Zahlungsstatus; abweichend vom Ext-JS-Modul auch die im Mail-Modul selbst angelegten Vorlagen vom Typ „Benutzer“; Systemvorlagen wie Registrierung oder Newsletter nicht), Betreff, Text und HTML-Quelltext bearbeiten, Vorschau, Dokumente der Bestellung anhängen. Empfänger und Absender kommen aus der Vorlage und werden angezeigt, aber nicht geändert. Die Vorschau läuft in einem abgeschotteten Rahmen ohne Skripte und lädt keine externen Inhalte.
- Mails ohne Statuswechsel: Knopf „E-Mail senden“ auf der Bestellseite, wie das Mail-Fenster des Ext-JS-Moduls.
- Rechte wie dort: `order` `update` für Status und Mails, `order` `read` für die Liste der Vorlagen.

C3b4 (Details) im Vergleich mit dem Ext-JS-Modul:
- Auf der Bestellseite änderbar: Shop, Zahlungsart, Versandart (auch inaktive, wie dort), Rechnungs- und Lieferadresse mit den Freitextfeldern von `s_order_billingaddress_attributes` und `s_order_shippingaddress_attributes`. Gespeichert wird über `PUT /v1/orders/{id}` zusammen mit den übrigen Feldern der Seite, mit demselben Schutz gegen gleichzeitiges Bearbeiten.
- Wie dort werden Gesamtbetrag und Versandkosten beim Wechsel von Zahlungs- oder Versandart nicht neu berechnet, und die Adressen im Kundenkonto bleiben unverändert.
- Adressen werden wie die Kundenadressen (C3a3) nach den Grundeinstellungen des Shops geprüft: Pflichtfelder, Längen, Anrede, Land und Bundesland. Das Ext-JS-Modul übernahm die Felder ohne diese Prüfung. Die Lieferadresse hat wie dort keine USt-IdNr.
- Eine Adresse wird immer vollständig gesendet; nicht gesendete Textfelder werden geleert. Fehlt einer Bestellung eine Adresse (etwa aus einem Import), legt die Admin-API sie nicht an (`422`, `code: missing`).
- Die Auswahl für die Adressformulare liefert `GET /v1/orders/form-options` (Recht `order` `read`); Anreden, Länder und Adresseinstellungen kommen aus demselben Baustein wie beim Kundenformular.
- Noch im klassischen Modul: Bankdaten der Zahlungsart (im Ext-JS-Modul nur angezeigt), Positionen und Dokumente.

C3b5 (Positionen) im Vergleich mit dem Ext-JS-Modul:
- Auf der Bestellseite: Position hinzufügen (mit Artikelsuche nach Nummer, Name oder Hersteller), ändern (Dialog statt Zeilenbearbeitung) und löschen, auch mehrere auf einmal. Die Positionstabelle unter der Bestellliste bleibt eine Anzeige.
- Speichern über das Doctrine-Modell der Position wie dort: Der Lagerbestand wird über die Ereignisse der Positionen angepasst, die Beträge der Bestellung werden über den `CalculationService` des Kerns neu berechnet. Die Antwort liefert die Positionen, die neuen Beträge und `changed`; die Bestellseite übernimmt sie, ohne ungesicherte Eingaben zu verwerfen.
- Steuersatz aus der Steuerregel des Shops für die Lieferadresse, EAN, Einheit und Verpackungseinheit aus dem Artikel mit der Nummer, übersetzt in die Sprache der Bestellung, wie dort. Eine Nummer ohne Artikel ergibt eine freie Position.
- Preis: Die Artikelsuche liefert den Preis der Kundengruppe für die eingetragene Menge (auch Staffelpreise), das Formular übernimmt ihn. Gespeichert wird der Preis wie gesendet. Das Ext-JS-Modul ersetzte beim Hinzufügen und bei geänderter Menge einen eingegebenen Preis durch den Staffelpreis, wenn der Artikel Staffelpreise hat.
- Die Admin-API nimmt nur Nummer, Bezeichnung, Menge, Preis, Steuer, Positionsstatus und die Freitextfelder von `s_order_details_attributes` an und prüft sie; das Ext-JS-Modul übernahm alle gesendeten Felder über `fromArray`. Positionen werden immer über ihre Bestellung angesprochen; eine Position einer anderen Bestellung ergibt `404` bzw. beim Löschen `422`, und dann wird nichts gelöscht.
- Schutz gegen gleichzeitiges Bearbeiten über `changed` wie beim Speichern der Bestellung, auch beim Löschen.
- Rechte wie dort: `order` `read` für Positionen und Auswahl, `order` `update` für Artikelsuche, Hinzufügen, Ändern und Löschen.
- Dokumente: seit C3b6 auf der Bestellseite (siehe unten).

C3b6 (Dokumente) im Vergleich mit dem Ext-JS-Modul:
- Bestellseite, Karte „Dokumente“: Liste mit öffnen, herunterladen, per Mail senden (Mail-Dialog aus C3b3 mit dem Dokument als Anhang und der Vorlage `document_<key>` der Dokumentart, falls vorhanden) und löschen; Formular zum Erzeugen mit den Optionen des Reiters „Dokumente“: Dokumentart, Rechnungsnummer, Datum, Lieferdatum, Gutschein, netto, Kommentar; Vorschau in einem neuen Tab. Die Dokumenttabelle unter der Bestellliste öffnet Dokumente.
- Erzeugen und Vorschau über `Shopware_Components_Document::initDocument` mit derselben Konfiguration wie `createDocument` im Ext-JS-Controller (Versandkosten nicht auf dem Lieferschein, `forceTaxCheck` aus); die Ereignisse `Shopware_Models_Order_Document_Filter_Config`, `Shopware_Components_Document_Render_FilterHtml` und `…_FilterMpdfConfig` laufen wie bisher. Damit die Vorschau als Antwort zurückkommt, ist `render()` des Kerns in `renderHtml()` und `renderPdf()` aufgeteilt; die Komponente gab das PDF der Vorschau selbst aus und beendete den Prozess.
- Buchungsbelege (alle Dokumentarten außer dem Lieferschein, `key` ungleich `delivery_note`, wie beim Löschen von Bestellungen, C3b1) bleiben unverändert erhalten (GoBD, Entscheidung vom 18.12.2026):
  - Löschen nur für Lieferscheine (`409`, `code: accounting_document`). Seit 31.12.2026 ebenso im Ext-JS-Modul.
  - Kein erneutes Erzeugen über einen vorhandenen Beleg derselben Art (`409`, `code: accounting_document_exists`). Seit 31.12.2026 lehnt es auch der Kern ab. Lieferscheine werden nach Rückfrage neu erzeugt (`overwrite`, sonst `409`, `code: document_exists`). Mehrere Stornorechnungen und Gutschriften zu einer Rechnung: `OrderCorrectionDialog.vue` und `OrderCorrectionController`, Regeln in [`documents.md`](documents.md).
- Stornorechnung: seit 31.12.2026 immer mit eigener Nummer und Bezug auf die stornierte Rechnung; ohne Angabe die neueste Rechnung der Bestellung, ohne Rechnung `422` (`correction_invoice_missing`), im Ext-JS-Modul dieselbe Meldung.
- Schutz der Belege im Kern, Protokoll und Prüfsummen: [`documents.md`](documents.md).
- Dokumentkommentar als reiner Text (HTML maskiert, Zeilenumbrüche als `<br>`); das Ext-JS-Modul gab ihn als HTML in die Vorlage.
- Vorschau ohne Gutschein wie dort (der Kern ordnet beim Ausgeben einen Gutscheincode zu). PDF-Antworten haben statt der allgemeinen Content-Security-Policy nur `frame-ancestors 'none'`, weil die PDF-Anzeige der Browser mit `default-src 'none'` nicht zuverlässig arbeitet (im Dev-Shop zu prüfen).
- Dokumente werden immer über ihre Bestellung angesprochen (`/v1/orders/{id}/documents/{documentId}`); ein Dokument einer anderen Bestellung ergibt `404`. Das Ext-JS-Modul öffnete Dateien über den Hash und löschte über die ID ohne Bezug zur Bestellung.
- Rechte wie dort: `order` `read` (Auswahl, öffnen), `update` (erzeugen, Vorschau), `deleteDocument` (löschen). Rechte in camelCase sind dafür jetzt in `AdminRoute` erlaubt.

C3b7 (Stapelverarbeitung, abgebrochene Bestellungen) im Vergleich mit dem Ext-JS-Modul:
- Bestellliste: Auswahlkästchen und „Stapelverarbeitung (n)“ öffnen den Dialog wie das Stapelfenster dort: Bestell- und Zahlungsstatus, Dokumentart (Lieferscheine optional neu erzeugen), Mail vorbereiten oder sofort senden, Dokument anhängen, am Ende ein PDF aller Dokumente. Eine Anfrage je Bestellung (`POST /v1/orders/batch`), mit Fortschrittsbalken, Anhalten und Ergebnis je Bestellung; vorbereitete, nicht gesendete Mails öffnen sich einzeln im Mail-Dialog aus C3b3.
- Je Bestellung in dieser Reihenfolge: Status (über Doctrine mit Statusverlauf), Dokument mit den Standardwerten (Datum heute), Mail-Entwurf (Vorlage des neuen Status, sonst `document_<key>`, sonst `sORDERDOCUMENTS`). Ändert sich der gewählte Status nicht und entsteht kein Dokument, gibt es keine Mail; das Ergebnis sagt es (`OrderBatchOperations::leavesNothingToTell()`). Gesendet wird mit `POST /v1/orders/{id}/mail`, also mit denselben Prüfungen und Ereignissen wie für eine einzelne Bestellung. Ein Fehler einer Bestellung hält die anderen nicht auf.
- Buchungsbelege werden auch im Stapel nicht neu erzeugt (GoBD, wie C3b6); das Ergebnis nennt sie als „vorhanden“. Seit 31.12.2026 ebenso im Stapel des Ext-JS-Moduls. Lieferscheine nur mit „neu erzeugen“.
- Stornorechnung im Stapel mit eigener Nummer und Bezug auf die neueste Rechnung jeder Bestellung; ohne Rechnung Fehler für diese Bestellung. Gibt es zur Rechnung schon eine Stornorechnung oder Gutschrift, bleibt es dabei (`documentSkipped`). Angehängt wird der neue Beleg, sonst der vorhandene; bei mehreren keiner. Das Ext-JS-Modul fragte eine Nummer für alle Bestellungen ab.
- Zusammengefasstes PDF über `GET /v1/orders/documents/merged` (FPDI wie `mergeDocuments`), nur für Bestellungen der Liste.
- Abgebrochene Bestellungen (Status −1): eigenes Modul, siehe [`cancelled-orders.md`](cancelled-orders.md).
- Rechte: `order` `update` für den Stapel (wie `batchProcess`), `order` `read` für das zusammengefasste PDF.

Stapel im Hintergrund (22.12.2026), über die gemeinsame [Hintergrundverarbeitung](background-runs.md):
- Der Dialog bietet „Im Hintergrund ausführen“ an, ab 11 Bestellungen vorausgewählt; kleinere Mengen laufen weiter sofort im Dialog. Seite „Stapelläufe“ (`/orders/batch-runs`): Fortschritt, Ergebnis je Bestellung, Anhalten, Fortsetzen, Abbrechen, offene Mails, PDF aller Dokumente.
- Aufbau: `OrderBatchInput` prüft die Felder beider Wege, `OrderBatchActions` (`CoreOrderBatchActions`) führt die einzelnen Schritte über den Kern aus; dieselben für den sofortigen Stapel und den Lauf. `OrderBatchProcessor` bearbeitet eine Bestellung eines Laufs und merkt sich jeden Schritt (`OrderBatchRuns`, Tabellen `s_nuevo5_order_batch_runs` und `…_items`, Migration 3198), `OrderBatchBackgroundRunHandler` verbindet ihn mit dem Ausführer. Die Tabellen enthalten Nummern und Zustände, keine Kundendaten und keine Mailtexte.
- Keine Transaktion um eine Bestellung: Ereignisse von Plugins, Nummernkreise und Dateien ließen sich ohnehin nicht zurückrollen. Stattdessen wird vor jeder Wirkung gespeichert, dass sie beginnt:
  - Status: vorher die alten Werte. Beim Fortsetzen gilt der neue Wert als erledigt, der alte wird geändert, ein dritter (jemand hat eingegriffen) bleibt und wird als unklar gemeldet.
  - Dokument: vorher die höchste Dokument-ID der Bestellung. Der Kern schreibt erst die Zeile und nimmt dann die Nummer; ohne neue Zeile ist also keine Nummer vergeben und das Dokument wird erzeugt. Mit neuer Zeile wird nie ein zweites erzeugt, sondern „bitte prüfen“ gemeldet, denn Nummer oder Datei können fehlen.
  - Mail: „wird gesendet“ wird vor dem Senden gespeichert. Mailserver erkennen Wiederholungen nicht; danach gespeichert, ginge nach einem Abbruch eine Mail doppelt hinaus. So fehlt im ungünstigsten Fall eine, und das ist als unklar sichtbar. Dasselbe gilt, wenn das Senden mit einem Fehler endet: Der Mailserver kann die Mail trotzdem angenommen haben.
  - Unterbricht eine Bestellung den Ausführer dreimal, wird sie mit `interrupted` aufgegeben und hält die anderen nicht auf.
  - Abbrechen nach einer Unterbrechung: Die begonnene Bestellung bekommt ihr Ergebnis (`unclear` oder `interrupted`), statt wie eine unbearbeitete auszusehen; sonst würde ein neuer Lauf ihre Mail unbemerkt ein zweites Mal senden. Ist der Ausführer gerade am Lauf, erledigt er das selbst (`background` bleibt so lange 1).
- Zwei Anfragen können für eine Bestellung nicht mehr gleichzeitig ein Dokument derselben Art erzeugen (MySQL-Sperre je Bestellung, auch für `POST /v1/orders/{id}/documents`).
- Benutzer des Laufs (`Nuevo5\AdminApi\Runs\RunUsers`): Konto, Rolle und Rechte werden vor jeder Bestellung neu gelesen; der Statusverlauf nennt diesen Benutzer. Die kurze Sperre nach falschen Passwörtern hält einen Lauf nicht an.
- Das Mail-Protokoll wird nach jeder Bestellung geschrieben, nicht erst am Ende des Prozesses. Nach jedem Schritt ist wieder der Standardshop aktiv.
- Aufbewahrung: Einstellung der Massenbearbeitung (`nuevo5MassEditRetentionDays`), gelöscht mit deren täglichem Cronjob.

Widerrufe (Roadmap R1, § 356a BGB), neu gegenüber dem Ext-JS-Modul:
- Die Bestellseite zeigt die über die Widerrufsfunktion der Storefront eingegangenen Erklärungen der Bestellung in einer eigenen Karte (nur wenn es welche gibt): Eingang mit Sekunden, Name, E-Mail-Adresse, Umfang, Versand der Eingangsbestätigung. Admin-API `GET /v1/orders/{id}/withdrawals`, Recht `order` `read`.
- Jeder Widerruf lässt sich dort als bearbeitet markieren und wieder öffnen (Recht `order` `update`, `s_nuevo5_withdrawal.processed_at` und `processed_by`, Migration 3225). Die Bestellliste filtert „Widerruf: offen“ und „bearbeitet“; als bearbeitet zählen auch Widerrufe stornierter und gutgeschriebener Bestellungen. Der Status der Bestellung ändert sich dadurch nicht.
- „Widerrufe ohne Bestellung“ (`/orders/withdrawals`, `UnassignedWithdrawalController`): Erklärungen mit `order_id IS NULL`, also ohne Treffer beim Eingang oder nach dem Löschen der Bestellung. Suche, Ansichten „Offen“ und „Bearbeitet“, Export (Recht `order` `export`).
  - Zuordnen (`WithdrawalService::assign()`, Migration 3350): setzt nur `order_id`, `assigned_at` und `assigned_by`. Eingegebene Bestellnummer, Name, E-Mail-Adresse und Umfang bleiben unverändert, auch wenn sie nicht zur Bestellung passen. Die Bestellung erhält einen Vermerk im internen Kommentar, der Kunde keine E-Mail.
  - Vorschläge: Bestellungen mit der angegebenen Nummer oder des Kunden mit der angegebenen E-Mail-Adresse.
  - Aufheben lässt sich nur eine Zuordnung von Hand (Bestellseite, Karte „Widerrufe“).
  - Das Formular im Shop antwortet mit und ohne Treffer gleich (`WithdrawalTest::testAnswerIsTheSameWithAndWithoutAMatchingOrder`).
  - Aufbewahrung wie bei allen Widerrufen: Automatisch gelöscht wird keiner.
- Im Ext-JS-Modul steht ein Vermerk mit Datum und Uhrzeit im internen Kommentar der Bestellung; `changed` der Bestellung wird dabei gesetzt, damit offene Bearbeitungen den Vermerk nicht unbemerkt überschreiben.
