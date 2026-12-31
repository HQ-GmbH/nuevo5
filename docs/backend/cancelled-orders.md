# Abgebrochene Bestellungen

Modul `cancelled-orders` des neuen Backends (23.12.2026). Es übernimmt das klassische Modul „Abbruch-Analyse“ (`canceled_order`). Endpunkte: [`../admin-api/cancelled-orders.md`](../admin-api/cancelled-orders.md).

## Aufbau

- `/orders/cancelled`: Tabs Bestellungen, Verlauf, Zahlungsarten, Warenkörbe, Artikel, Ausstiegsseiten. Alle Tabs außer dem ersten sind Berichte des Moduls [`reports`](reports.md) mit dessen Zeitraum, Diagramm, Tabelle und Export; der Bericht steht als `?report=…` in der Adresse.
- `/orders/cancelled/{id}`: Kunde, Positionen, Umwandeln, Löschen, E-Mails an den Kunden.
- `Nuevo5\AdminApi\Order\CancelledOrders` wandelt um und löscht, `CancelledOrderContact` sendet Rückfrage und Gutschein. Beide sperren die Bestellung und prüfen dabei, ob sie noch abgebrochen ist.
- Rechte der Ressource `canceledorder`: `read` (ansehen), `update` (E-Mails), `delete` (löschen), dazu `export` für den Export der Liste (Migration 3226). Die Auswertungen enthalten nur Summen ohne personenbezogene Daten, für ihren Export genügt `read`. Umwandeln braucht zusätzlich `order` / `update`, weil eine Bestellung entsteht.

## Vergleich mit dem Ext-JS-Modul

| Funktion | Klassisch | Neu |
|---|---|---|
| Zeitraum der Bestellungen | Vorgabe Jahresanfang bis heute | Filter in der Liste, ohne Vorgabe |
| Zeitraum der Auswertungen | Vorgabe Jahresanfang bis heute; „bis“ enthält 0 Uhr des Folgetags | letzte 30 Tage wie in den Auswertungen; „bis“ zählt genau bis Tagesende |
| Suche in Bestellungen | Name, Zahlungsart, Anfang des Betrags | Name, Firma, E-Mail, Zahlungsart, Transaktion; Betrag als Filter |
| Weitere Filter | keine | Zahlungsart, Betrag, Shop, gesendete E-Mails |
| Export | keiner | Liste und jede Auswertung als CSV oder Excel |
| Positionen | Fenster | eigene Seite mit Link zu Artikel und Kunde |
| Umwandeln: Nummer | gelesen und getrennt geschrieben | in einem Schritt vergeben, keine Nummer doppelt |
| Umwandeln: Lagerbestand | prüft nur die erste Position | prüft alle Positionen, gleiche Varianten zusammen |
| Umwandeln: Adressen | immer neu angelegt | nur, wenn die Bestellung keine hat |
| Umwandeln: Sitzung | Bestellung blieb mit der Sitzung des Besuchers verbunden und wurde gelöscht, sobald er die Kasse wieder öffnete | Verbindung wird gelöst (jetzt auch klassisch) |
| Umwandeln: Gutschein mit individuellem Code | Code blieb frei | Code gilt als eingelöst |
| Löschen | Bestellung mit allem | Bestellungen mit aufbewahrungspflichtigen Belegen bleiben |
| Rückfrage | überschreibt den Kommentar der Bestellung | ergänzt ihn |
| E-Mails | ohne Vorschau, mehrfach möglich | Vorschau, bestätigte Einwilligung, je Bestellung und Art einmal |
| Gutschein | alle Einzelgutscheine mit freiem Code | nur solche, die der Kunde heute einlösen darf |
| Verlauf, Zahlungsarten | nur Anzahl je Zahlungsart | dazu Betrag, Durchschnitt, Anteil und Verlauf je Tag oder Monat, nach Shops |
| Warenkörbe | Werte ohne Rücksicht auf die Menge; auch Warenkörbe, die gerade gefüllt werden | Preis mal Menge, brutto oder netto; Warenkörbe mit Änderungen in den letzten 24 Stunden zählen nicht |
| Artikel | nach Bezeichnung zusammengefasst | nach Artikelnummer, mit heutigem Namen |
| Ausstiegsseiten | technischer Name | Name der Seite, der technische daneben |

Unverändert: Kommentare „Frage gesendet“ und „Gutschein gesendet“ kennzeichnen, was der Kunde bekommen hat. Beide Module erkennen die Einträge des anderen. Steht im Kommentar noch etwas anderes, bietet das klassische Modul keine E-Mail mehr an und meldet einen gesendeten Gutschein; es vergleicht den ganzen Kommentar. Das klassische Modul bleibt über den Link in der Kopfzeile erreichbar.

Shops sind wie in den Auswertungen Sprachshops. Warenkörbe speichern keinen Shop; dort gibt es deshalb keine Auswahl.

## E-Mails an den Kunden

- Vorlagen `sCANCELEDQUESTION` und `sCANCELEDVOUCHER` in der Sprache des Shops, änderbar unter E-Mail-Vorlagen. Empfänger ist nur die Adresse des Kundenkontos.
- Die Gutschein-E-Mail nennt Wert und Enddatum des gewählten Gutscheins (`sVouchervalue`, `sVouchervalidto`); ohne Enddatum entfällt der Halbsatz. Das gilt für neue Installationen (Migration 3347, für englische Shops `recovery/install/data/sql/en.sql`). Bestehende Shops behalten ihre Vorlage mit „2 Monate“; dort ersetzt `{$sVouchervalidto|date_format:"%d.%m.%Y"}` die feste Frist.
- Stehen Beträge, Fristen oder Daten fest im Text der Vorlage, nennt sie der Dialog vor dem Senden (`FixedVoucherDetails`, Feld `fixedDetails` der Vorschau). Geprüft wird der gespeicherte Text in der Sprache des Shops, nicht Kopf und Fuß aus den Grundeinstellungen. Die mitgelieferte Rückfrage verspricht weiter fest „5,00 €“, darauf weist der Dialog ebenfalls hin.
- Solche E-Mails gelten in der Regel als Werbung und brauchen eine Einwilligung. Der Shop kennt sie nicht sicher, deshalb bestätigt sie der Benutzer vor jedem Senden. Das ist keine Rechtsberatung.
- Kein doppelter Versand: Die Kennzeichnung im Kommentar wird vor dem Senden gespeichert, während die Bestellung gesperrt ist. Lehnt der Mailserver ab, kommt der alte Kommentar zurück. Bricht der Server genau dazwischen ab, gilt die E-Mail als gesendet.
- Der Code gehört ab dem Senden dem Kunden. Ein nicht eingelöster Code desselben Gutscheins wird wiederverwendet, auch für eine andere abgebrochene Bestellung.
- Protokolle enthalten keine E-Mail-Adressen und keine Codes.

## Große Datenmengen

- Auswertungen je Tag zeigen höchstens 731 Tage, die übrigen 3.660. Jede Abfrage hat eine Zeitgrenze von 20 Sekunden.
- Der Zeitraum wird direkt mit der Spalte verglichen. `EXPLAIN` zeigt für 30 Tage bei allen Auswertungen einen Bereichszugriff über den vorhandenen Index `ordertime` bzw. `datum`. Über den ganzen Bestand liest die Datenbank die Tabelle vollständig, weil das dann schneller ist.
- Die Liste liest neueste Bestellungen über den Index `ordertime`.
- Der Tab Warenkörbe braucht keine Statistiktabellen. Besucher je Bestellung zeigt der Bericht „conversion“ der [Auswertungen](reports.md).

Gemessen am 23.12.2026 mit MariaDB 10.11, 300.000 Bestellungen (die Hälfte abgebrochen) und einer Million Warenkorbzeilen in rund 330.000 Warenkörben, verteilt auf 16 bzw. 23 Monate:

| Abfrage | 30 Tage | ganzer Bestand |
|---|---|---|
| Verlauf, Zahlungsarten | unter 0,1 s | bis 0,6 s |
| Warenkörbe | 0,5 s | 6,0 s |
| Artikel | 0,4 s | 7,8 s |
| Ausstiegsseiten | 0,4 s | 3,4 s |

Liste ohne Filter 0,4 s, mit Suche 0,7 s, nach Name sortiert 1,7 s, die letzten 30 Tage 0,1 s. Nicht gemessen: MySQL 8.

## Plugins

Filter-Ereignisse mit dem `QueryBuilder` als Wert, wie bei den [Auswertungen](reports.md#plugins-vorhandene-berichte-ändern):

| Ereignis | Bericht | Tabellen |
|---|---|---|
| `Nuevo5_CancelledOrders_Orders` | Verlauf | `orders` |
| `Nuevo5_CancelledOrders_Payments` | Zahlungsarten | `orders`, `payment` |
| `Nuevo5_CancelledOrders_Baskets`, `Nuevo5_CancelledOrders_BasketsTotal` | Warenkörbe; Zeilen und Anzahl im ganzen Zeitraum | `basket` |
| `Nuevo5_CancelledOrders_BasketArticles` | Artikel | `basket`, `articles` |
| `Nuevo5_CancelledOrders_ExitPages` | Ausstiegsseiten | `sessions` |

## Grenzen

- Der Shop löscht alte Warenkörbe regelmäßig. Wie weit die Auswertung zurückreicht, hängt davon ab.
- Von Besuchern ohne Kundenkonto gibt es nur den Warenkorb, keine Adresse.
- Namen von Zahlungsarten in der Auswertung stehen in der Sprache des Hauptshops, wie in „Umsatz nach Zahlungsart“.
- Preise von Kunden ohne Mehrwertsteuer lassen sich in Warenkörben nicht erkennen; brutto zeigt sie mit Steuer.
