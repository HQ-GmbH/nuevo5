<!-- nuevo5 – Copyright (c) 2026 HQ GmbH and contributors – SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# Belege: Schutz, Nummern und Protokoll

Stand: 01.01.2027. Gemeinsame Regeln für die Belege der Bestellungen, `engine/Nuevo5/Components/Document/`. Ob ein Betrieb die GoBD einhält, hängt auch von seinen Abläufen und seinem Archiv ab; dieser Teil allein genügt dafür nicht.

## Regel

Buchungsbelege sind alle Dokumentarten außer dem Lieferschein (`s_core_documents.key` ungleich `delivery_note`), auch eigene und gelöschte Dokumentarten. Sie bleiben, wie sie erstellt wurden. `DocumentLock` ist die einzige Stelle mit dieser Regel.

| Weg | Verhalten |
|---|---|
| Dokumentkomponente (`Shopware_Components_Document`), auch für Plugins | Neuer Beleg wie bisher. Gibt es schon einen Beleg der Art, folgt `DocumentLockedException`, auch wenn nur die PDF-Datei fehlt. `_allowMultipleDocuments` legt weiterhin einen weiteren Beleg an. Vorschau unverändert. |
| Klassisches Backend | Erzeugen, Löschen von Beleg und Bestellung mit verständlicher Meldung (`snippets/backend/order/document_lock.ini`). Im Stapel bleiben vorhandene Belege erhalten. HTML-Ausgabe nur als Vorschau. |
| Neues Backend, Admin-API | Mehrere Teilbelege zu einer Rechnung über `/orders/{id}/corrections`; sonst `409` mit `code` wie zuvor, dieselbe Regel |
| Doctrine (Plugins, REST-API) | `DocumentGuard` lehnt das Löschen und das Ändern von Nummer, Datum, Betrag, Art, Bestellung, Kunde und Datei ab. Freitextfelder bleiben frei. |
| Aufräumen abgebrochener Bestellungen, erneute Kasse | Bestellungen mit Buchungsbelegen bleiben stehen |
| SQL eines Plugins, Datenbank- und Serverzugriff | nicht zu verhindern; eine geänderte Datei fällt durch die Prüfsumme auf |

Eine Zeile ohne Nummer und ohne Datei stammt von einem abgebrochenen Erstellen. Sie wird beim nächsten Mal fertiggestellt.

## Erstellen

`render()` mit PDF und ohne Vorschau läuft unter einer Sperre je Bestellung (`DocumentLock::exclusive()`) und in einer Transaktion: Zeile, Nummer, PDF, E-Rechnung, Prüfsummen, Protokoll. Scheitert ein Schritt, bleibt nichts davon übrig, auch keine Lücke im Nummernkreis. Die Transaktion sperrt als Erstes die Zeile des Nummernkreises (`DocumentLock::lockNumberRange()`), noch vor dem ersten Lesen; sonst bricht MariaDB mit `innodb_snapshot_isolation=ON` einen gleichzeitigen Beleg mit Fehler 1020 ab. Solange das PDF entsteht, wartet das Erstellen eines Belegs derselben Art für eine andere Bestellung. Ein Plugin, das sich in diese Schritte einhängt, darf keine eigene PDO-Transaktion beginnen; Transaktionen über DBAL lassen sich verschachteln.

Das Löschen einer Bestellung nimmt in beiden Backends dieselbe Sperre: Es wartet auf einen Beleg, der gerade entsteht, und lehnt dann ab. Wartet umgekehrt ein Beleg auf das Löschen, wird er nicht mehr erstellt. Doctrine-Aufrufe von Plugins und das Löschen abgebrochener Bestellungen nehmen die Sperre nicht.

Ein neu erstellter Lieferschein bekommt eine neue Datei (neuer `hash`) unter seiner alten Nummer. Die vorherige Datei wird erst gelöscht, wenn alles gespeichert ist; scheitert ein Schritt, gelten Zeile, Datei und Prüfsumme von vorher.

Ausnahme: Speichert ein Plugin einen Beleg ohne PDF-Ausgabe (`render('html')` oder `renderHtml()` ohne `_preview`), entstehen Zeile und Nummer wie in Shopware 5, aber ohne Sperre je Bestellung, gemeinsame Transaktion, Protokolleintrag „erstellt“, Prüfsumme und E-Rechnung. Der Zustand der Datei ist dann `unknown`, ohne Datei `missing`. Der Schutz vor Überschreiben und Löschen gilt auch hier. Plugins nehmen für gespeicherte Belege `render()` mit `_renderer` = `pdf` und für reines HTML `_preview`.

Wer `render()` in einer eigenen Transaktion aufruft, liest darin vorher nichts; sonst kann Fehler 1020 wieder auftreten.

## Gespeicherte Positionen

Jeder neue Buchungsbeleg speichert beim Erstellen, was auf ihm steht: `s_nuevo5_document_contents` (Bezug zur Rechnung, netto oder brutto, Währung, Kurs, Prüfsumme) und `s_nuevo5_document_positions` (Menge, Einzel- und Gesamtbeträge, Steuersatz, Nummer, Bezeichnung, Bezug zur Rechnungsposition; Vorzeichen wie auf der Rechnung). `DocumentPositions` ist die einzige Stelle, die dort schreibt; es gibt kein Ändern, kein Doctrine-Modell und keine Schnittstelle. `nuevo5:documents:verify` und der DATEV-Export prüfen die Prüfsumme. Plugins, die Positionen über `Shopware_Models_Order_Document_Filter_Parameters` ändern, landen mit ihren Werten im Speicher.

Auch die Rechnung zeigt diese Werte: `Shopware_Models_Document_Order::alignAmounts()` gleicht vor dem Speichern Versandkosten, Summen und Steuern an, wo sie nur durch Rundung abweichen. Alles, was ein Plugin geändert hat, und alle anderen Felder der Positionen bleiben.

Dazu kommen Rechnungsland, Lieferland, Land der berechneten Steuer und Umsatzsteuer-ID (`DocumentParties`, Migration 3398) sowie Rechnungs- und Lieferanschrift (`DocumentAddress`, Migration 3399, Spalten `billing_address` und `shipping_address` als JSON). DATEV-Export und E-Rechnung lesen sie dort, die OSS-Lieferschwelle die Länder. Ältere Belege haben sie nicht, dann gilt die Bestellung; ihre Prüfsumme bleibt gültig, weil sie nur vorhandene Werte enthält.

Datenschutz: Gespeichert werden Firma, Abteilung, Anrede, Titel, Name, Straße, PLZ, Ort, Adresszusätze, Land und Region, keine Telefonnummer und keine E-Mail-Adresse. Das sind die Angaben, die auch in der PDF stehen können, dazu die Lieferanschrift. Sie bleiben so lange wie der Beleg, auch wenn das Kundenkonto gelöscht wird: Buchungsbelege sind aufbewahrungspflichtig. Der Shop löscht sie nicht von selbst; wer Belege nach Ablauf der Frist entfernt, entfernt auch die Zeilen in `s_nuevo5_document_contents` und `s_nuevo5_document_positions`.

Steuersatz einer Position: Gespeicherte 0 % gelten als Satz, wenn die Bestellung ihre Steuersätze speichert (`ShippingTaxStore::storesTaxRates()`: Steuer der Versandkosten gespeichert oder anteilige Steuer). Nur in älteren Bestellungen ohne anteilige Steuer kann 0 auch „fehlt“ heißen; dort sucht der Beleg den Satz wie bisher.

Negativer Betrag: Rechnungen und Gutschriften ohne Rechnung, deren Betrag unter 0 läge, lehnt der Kern ab (`CorrectionException::NEGATIVE_AMOUNT`), ohne eine Nummer zu vergeben. Das kommt vor allem mit der Option „netto“ vor, wenn ein Gutschein ohne Steuer größer ist als der Nettowert der Ware. Brutto lässt sich dieselbe Bestellung berechnen, stornieren und exportieren.

Ältere Belege haben keine gespeicherten Positionen. Die Migration leitet nichts ab, weil die Bestellung geändert sein kann.

Art eines Codes: `s_nuevo5_document_positions.voucher_type` (Migration 3401) hält fest, ob eine Position mit `modus` 2 eine Rabattaktion ist, siehe [`vouchers.md`](vouchers.md#arten). Ältere Belege haben `NULL`; ihre Prüfsumme bleibt gültig, weil sie den Wert nur enthält, wenn er gesetzt ist.

## Stornorechnungen und Gutschriften zu einer Rechnung

- Zu einer Rechnung sind beliebig viele möglich, solange etwas offen ist. Ohne Auswahl (Dokumentformular, Stapel, klassisches Backend, Plugins) umfasst der Beleg die ganze Rechnung und wird abgelehnt (`DocumentLockedException::CORRECTED`), wenn es schon einen gibt. Teile wählt `DocumentCorrections::SELECTION` in der Konfiguration von `initDocument()`.
- Der Beleg übernimmt Positionen, Währung, Kurs und netto/brutto von seiner Rechnung (`Shopware_Models_Document_Order::useDocumentContent()`), nicht von der Bestellung. PDF, E-Rechnung und DATEV lesen dieselben Werte, auch Anschriften, Länder und Umsatzsteuer-ID. Hat die Rechnung keine gespeicherte Anschrift, gilt die der Bestellung.
- `CorrectionCalculator` rechnet in Cent und immer mit dem Rest: Ware nach Menge, Rabatte, Gutscheine und Zuschläge nach Warenwert (bei Aufteilung nach Steuersatz nur die Ware desselben Satzes, außer sie ist weniger wert als die Rabatte dieses Satzes: dann zählt alle Ware), Versandkosten nur auf Wunsch. Der letzte Beleg gleicht Rundungen aus; die Summe stimmt je Position und damit je Steuersatz mit der Rechnung überein.
- Grenzen: je Position Menge und Betrag, dazu der ganze Rest in der Summe, in der der Beleg zählt (`DocumentContent::totalKey()`: brutto, sonst netto). Die andere Summe darf negativ sein, etwa netto bei einem großen Gutschein ohne Steuer. Geprüft wird beim Auswählen und noch einmal unter der Sperre der Bestellung (`DocumentCorrections::check()`). Ein zweiter Auftrag mit demselben Stand wird abgelehnt.
- Bestand: Eine Stornorechnung oder Gutschrift ohne gespeicherte Positionen zählt für die ganze Rechnung. Sie gehört zur genannten Rechnung, sonst zu der mit derselben Nummer, sonst zur neuesten bis zu ihrem Datum (`InvoiceBalances`).
- Alte Rechnung ohne Positionen: Ergibt die Bestellung centgenau den Betrag der Rechnung, gelten deren Positionen; sie werden mit der ersten Stornorechnung oder Gutschrift gespeichert und als `derived` gekennzeichnet. Hat die Bestellung inzwischen einen anderen Betrag, wird auch der volle Beleg abgelehnt (`CorrectionException::POSITIONS_UNKNOWN`), sonst wäre er höher oder niedriger als die Rechnung. Ausweg: die Positionen der Bestellung wieder auf den Stand der Rechnung bringen.
- Positionen ergeben nicht genau den Betrag (`WHOLE_ONLY`, etwa durch ein Plugin): nur der volle Beleg, und nur mit dem Betrag der Rechnung. Stimmt die Prüfsumme der Rechnung nicht, gibt es keinen Beleg (`POSITIONS_CHANGED`), ebenso bei einer ihrer Stornorechnungen oder Gutschriften (`CORRECTIONS_CHANGED`): Was offen ist, wäre sonst geraten.
- Eine Stornorechnung ohne Rechnung lehnt der Kern ab (`INVOICE_MISSING`), außer mit `_allowMultipleDocuments`. Eine Gutschrift ohne Rechnung bleibt möglich.
- Widerruf: Der Dialog schlägt nur vor, was seit dem Eingang noch nicht storniert oder gutgeschrieben wurde; bei mehreren Widerrufen zählt ein Beleg zuerst für den ältesten.
- Auswertungen, Übersicht und Umsatz am Kundenkonto lesen die Bestellungen, nicht die Belege: Eine Stornorechnung oder Gutschrift senkt dort keinen Umsatz.
- Plugins: `_allowMultipleDocuments` bleibt ohne Grenze und behält die Positionen der Bestellung; passt das Ergebnis nicht zur Rechnung, steht ein Hinweis im Systemprotokoll. Ändert ein Plugin im Filter Mengen oder Beträge, gelten seine Positionen, bei unbekannten Positionen der Rechnung nur bis zu ihrem Betrag.
- Lagerbestand, Zahlungsstatus und Erstattung ändern sich nicht.

## Nummern

Jede Dokumentart nimmt ihre Nummer aus `s_core_documents.numbers`, ersatzweise `doc_<n>` (`DocumentLock::numberRange()`). Das gilt auch für die Stornorechnung (ersatzweise `doc_3`). Die stornierte Rechnung steht als `$Document.bid` auf dem Beleg und in `s_nuevo5_documents.reference_number`; ohne Angabe ist es die neueste Rechnung der Bestellung. Ältere Stornorechnungen behalten ihre Nummer; Nummernkreise und DATEV-Export erkennen sie daran, dass eine Rechnung der Bestellung dieselbe Nummer hat.

## Protokoll

- `DocumentLog` schreibt in `s_nuevo5_document_log`: `created`, `recreated` (Lieferschein), `sent`, `downloaded` (auch Öffnen, Sammel-PDF und E-Rechnung), `exported` (nur endgültiger DATEV-Export), `deleted`. Benutzername als Text, keine Empfänger, keine IP-Adressen, keine Fremdschlüssel.
- Wer handelt, sagt `OriginStack` (Benutzer, Zugriffstoken, Plugin, Shop, Konsole).
- Versand: `Enlight_Components_Mail::send()` meldet nach der Übergabe `Nuevo5_Components_Mail_Sent`. Die Belege nennt `DocumentLog::attach()`; Anhänge von Plugins erkennt das Protokoll an der Prüfsumme.
- Erstellen, Löschen und endgültiger Export gehören mit ihrem Eintrag in eine Transaktion: Scheitert das Löschen, bleiben Beleg und Prüfsumme, und das Protokoll meldet nichts. Wer eine Zeile löscht, ruft davor `DocumentLog::deletion()` und danach die Funktion auf, die es liefert. Bei Versand und Herunterladen steht ein Fehler des Protokolls im Systemprotokoll `core`, die Aktion gelingt trotzdem.
- Aufbewahrung: `nuevo5DocumentLogYears` (Formular `Log`), ab Werk 10 Jahre ab Ende des Kalenderjahres, mindestens 8, 0 = nie löschen. Gelöscht wird vom Cronjob „Aufräumen“ (Plugin `CronRefresh`).
- Es gibt keine Oberfläche und keine Schnittstelle zum Ändern. Lesen: `GET /v1/orders/{id}/documents/history`, auf der Bestellseite „Protokoll anzeigen“. Es genügt das Recht `order` / `read`, nicht `log` / `read`: Der Statusverlauf der Bestellung zeigt Benutzernamen mit demselben Recht, wer Belege bearbeitet, muss eine geänderte Datei bemerken, und `log` / `read` öffnete zusätzlich das Protokoll des ganzen Backends.

## Prüfsummen

`s_nuevo5_documents` hält SHA-256 der PDF- und der XML-Datei, gebildet nach dem Einbetten der E-Rechnung, und in `printed_date` das wählbare Datum auf dem Beleg. `s_order_documents.date` ist immer der Zeitpunkt der Erstellung; weichen beide ab, weist der DATEV-Export darauf hin. `bin/console nuevo5:documents:verify` vergleicht alle Belege und endet mit 1, wenn eine Datei geändert ist oder fehlt. Die Prüfsummen liegen in derselben Datenbank wie der Shop: Sie zeigen Versehen und einfache Eingriffe, keine Manipulation durch jemanden mit Zugriff auf Datenbank und Dateien.
