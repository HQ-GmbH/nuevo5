<!-- nuevo5 – Copyright (c) 2026 HQ GmbH and contributors – SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# Belege: Schutz, Nummern und Protokoll

Stand: 31.12.2026. Gemeinsame Regeln für die Belege der Bestellungen, `engine/Nuevo5/Components/Document/`. Ob ein Betrieb die GoBD einhält, hängt auch von seinen Abläufen und seinem Archiv ab; dieser Teil allein genügt dafür nicht.

## Regel

Buchungsbelege sind alle Dokumentarten außer dem Lieferschein (`s_core_documents.key` ungleich `delivery_note`), auch eigene und gelöschte Dokumentarten. Sie bleiben, wie sie erstellt wurden. `DocumentLock` ist die einzige Stelle mit dieser Regel.

| Weg | Verhalten |
|---|---|
| Dokumentkomponente (`Shopware_Components_Document`), auch für Plugins | Neuer Beleg wie bisher. Gibt es schon einen Beleg der Art, folgt `DocumentLockedException`, auch wenn nur die PDF-Datei fehlt. `_allowMultipleDocuments` legt weiterhin einen weiteren Beleg an. Vorschau unverändert. |
| Klassisches Backend | Erzeugen, Löschen von Beleg und Bestellung mit verständlicher Meldung (`snippets/backend/order/document_lock.ini`). Im Stapel bleiben vorhandene Belege erhalten. HTML-Ausgabe nur als Vorschau. |
| Neues Backend, Admin-API | `409` mit `code` wie zuvor, dieselbe Regel |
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
