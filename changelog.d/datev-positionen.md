# DATEV-Export: jede Position einzeln

## CHANGELOG: Geändert
- **DATEV-Export: eine Buchung je Position** (2027-01-01; `engine/Nuevo5/Components/Datev/DocumentBookingBuilder.php`, `DocumentResult.php`, `DatevRuns.php`, neu `PositionFile.php`, `Extf/ExtfFormat.php`, `engine/Nuevo5/Commands/DatevExportCommand.php`, `engine/Nuevo5/AdminApi/Controller/DatevController.php`, `admin-app/src/features/datev/`): Artikel, Versandkosten, Rabatte, Zuschläge und Gutscheine eines Belegs sind eigene Buchungen, auch bei gleichem Konto und Steuersatz. Der Buchungstext nennt Belegnummer, Artikelnummer und Bezeichnung statt des Kundennamens. Beträge und Steuer sind die mit dem Beleg gespeicherten. Ältere Belege ohne gespeicherte Positionen bekommen dieselben Beträge wie ihre Stornorechnung, solange die Bestellung noch ihren Betrag hat. Offene DATEV-Läufe vor dem Update abschließen oder abbrechen.
  *DATEV export: one booking per position of a document instead of sums per account; the booking text names article number and description.*

## CHANGELOG: Hinzugefügt
- **DATEV-Export: Datei mit allen Positionen** (2027-01-01; neu `engine/Nuevo5/Components/Datev/PositionFile.php`, `DatevRuns.php`): `Positionen_<Zeitraum>.csv` liegt jedem Export bei. Positionen mit Betrag 0,00 nimmt DATEV nicht an; sie stehen dort als nicht gebucht, und der Lauf weist sie aus. Ab 90 000 Buchungen beginnt eine neue Datei, nie mitten im Beleg.
  Bei Stornos und Gutschriften nennt sie Rechnung und Position der Rechnung.
  *DATEV export: readable file with every position, positions of 0.00 are reported, large booking batches are split between documents.*

## CHANGELOG: Behoben
- **Länder und USt-IdNr. des Belegs** (2027-01-01; neu `engine/Nuevo5/Components/Document/DocumentParties.php`, `DocumentPartyReader.php`, Migration 3398; geändert `DatevDocumentLoader.php`, `DocumentBookingBuilder.php`, `OssThreshold.php`, `EInvoiceService.php`): Rechnungsland, Lieferland, Land der berechneten Steuer und USt-IdNr. werden mit dem Beleg gespeichert. DATEV-Export, OSS-Lieferschwelle und E-Rechnung lesen sie dort; eine spätere Adressänderung ändert keine Buchung mehr. Stornorechnungen und Gutschriften übernehmen die Werte ihrer Rechnung.
  *Countries and VAT ID are stored with the document, so later changes of the address do not change bookings.*
- **DATEV-Export: Teilbelege in Fremdwährung** (2027-01-01; `DocumentBookingBuilder.php`, `DatevDocumentLoader.php`): Der letzte Teilbeleg einer Position übernimmt den Rest ihres Euro-Betrags. Bisher blieben einzelne Cent stehen.
  *DATEV export: the last part of a position in a foreign currency takes what is left in euro.*
- **DATEV-Export: sehr kleine Beträge in Fremdwährung** (2027-01-01; `engine/Nuevo5/Components/Datev/DocumentBookingBuilder.php`): Positionen mit weniger als einem halben Cent Gegenwert halten den Export nicht mehr auf. Die Basisbeträge eines Belegs bleiben in der Summe gleich.
  *DATEV export: positions worth less than half a cent no longer stop the export.*
- **E-Rechnung: dieselbe Steuer wie auf dem Beleg** (2027-01-01; `engine/Nuevo5/Components/EInvoice/`): Sie nimmt die gespeicherten Positionen des Belegs samt Steuer, statt die Steuer je Satz neu zu rechnen. Bisher stand eine Cent-Abweichung als Rundungsbetrag in der XML.
  *E-invoice: the tax is the one stored with the document instead of being calculated again.*
- **E-Rechnung bei Nettopreisen** (2027-01-01; `engine/Nuevo5/Components/EInvoice/InvoiceChecker.php`): Die Kasse rundet die Steuer je Stück, die Prüfung rechnete sie aus der Summe und lehnte ab, etwa 6 × 12,39 € netto mit Versand: 92,97 € statt 93,00 €. Jetzt zählt, wie der Shop gerundet hat. Andere Abweichungen fallen weiter auf.
  *E-invoice: tax that the shop rounded per piece is no longer reported as a difference.*

## FEATURELISTE: Backend
| DATEV-Export: eine Buchung je Position des Belegs, lesbare Datei mit allen Positionen, Ausweis der Positionen mit Betrag 0,00, große Stapel in mehreren Dateien | umgesetzt | Betreiber | 2027-01-01 | [DATEV-Export](docs/handbuch/datev-export.md) |

## HANDBUCH: Betreiberinnen und Betreiber
### DATEV-Export
- Positionen (seit 2027-01-01): Jede Position eines Belegs ist eine eigene Buchung, mit Artikelnummer und Bezeichnung im Buchungstext. `Positionen_<Zeitraum>.csv` enthält alle Positionen, auch nicht gebuchte mit Betrag 0,00. Ab 90 000 Buchungen wird der Stapel zwischen zwei Belegen geteilt. Kläre mit der Steuerberatung, ob der Buchungstext ohne Kundennamen passt.

### E-Rechnung nach EN 16931
- Nettopreise: Ist „Netto-Bestellungen konsequent auf 2 Stellen runden“ eingeschaltet, rundet die Kasse die Steuer je Stück. Die E-Rechnung hat denselben Betrag. Weicht die Steuer dadurch um 1 Euro oder mehr von der Steuer der Summe ab, etwa bei mehreren Hundert Stück, entsteht keine E-Rechnung; schalte die Einstellung dann für neue Bestellungen aus.
