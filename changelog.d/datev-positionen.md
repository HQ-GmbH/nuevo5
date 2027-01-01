# DATEV-Export: jede Position einzeln

## CHANGELOG: Geändert
- **DATEV-Export: eine Buchung je Position** (2027-01-01; `engine/Nuevo5/Components/Datev/DocumentBookingBuilder.php`, `DocumentResult.php`, `DatevRuns.php`, neu `PositionFile.php`, `Extf/ExtfFormat.php`, `engine/Nuevo5/Commands/DatevExportCommand.php`, `engine/Nuevo5/AdminApi/Controller/DatevController.php`, `admin-app/src/features/datev/`): Artikel, Versandkosten, Rabatte, Zuschläge und Gutscheine eines Belegs sind eigene Buchungen, auch bei gleichem Konto und Steuersatz. Der Buchungstext nennt Belegnummer, Artikelnummer und Bezeichnung statt des Kundennamens. Beträge und Steuer sind die mit dem Beleg gespeicherten. Nur ältere Belege ohne gespeicherte Positionen werden weiter gerechnet. Offene DATEV-Läufe vor dem Update abschließen oder abbrechen.
  *DATEV export: one booking per position of a document instead of sums per account; the booking text names article number and description.*

## CHANGELOG: Hinzugefügt
- **DATEV-Export: Datei mit allen Positionen** (2027-01-01; neu `engine/Nuevo5/Components/Datev/PositionFile.php`, `DatevRuns.php`): `Positionen_<Zeitraum>.csv` liegt jedem Export bei. Positionen mit Betrag 0,00 nimmt DATEV nicht an; sie stehen dort als nicht gebucht, und der Lauf weist sie aus. Ab 90 000 Buchungen beginnt eine neue Datei, nie mitten im Beleg.
  Bei Stornos und Gutschriften nennt sie Rechnung und Position der Rechnung.
  *DATEV export: readable file with every position, positions of 0.00 are reported, large booking batches are split between documents.*

## CHANGELOG: Behoben
- **DATEV-Export: sehr kleine Beträge in Fremdwährung** (2027-01-01; `engine/Nuevo5/Components/Datev/DocumentBookingBuilder.php`): Positionen mit weniger als einem halben Cent Gegenwert halten den Export nicht mehr auf. Die Basisbeträge eines Belegs bleiben in der Summe gleich.
  *DATEV export: positions worth less than half a cent no longer stop the export.*
- **E-Rechnung: dieselbe Steuer wie auf dem Beleg** (2027-01-01; `engine/Nuevo5/Components/EInvoice/`): Sie nimmt die gespeicherten Positionen des Belegs samt Steuer, statt die Steuer je Satz neu zu rechnen. Bisher stand eine Cent-Abweichung als Rundungsbetrag in der XML.
  *E-invoice: the tax is the one stored with the document instead of being calculated again.*

## FEATURELISTE: Backend
| DATEV-Export: eine Buchung je Position des Belegs, lesbare Datei mit allen Positionen, Ausweis der Positionen mit Betrag 0,00, große Stapel in mehreren Dateien | umgesetzt | Betreiber | 2027-01-01 | [DATEV-Export](docs/handbuch/datev-export.md) |

## HANDBUCH: Betreiberinnen und Betreiber
### DATEV-Export
- Positionen (seit 2027-01-01): Jede Position eines Belegs ist eine eigene Buchung, mit Artikelnummer und Bezeichnung im Buchungstext. `Positionen_<Zeitraum>.csv` enthält alle Positionen, auch nicht gebuchte mit Betrag 0,00. Ab 90 000 Buchungen wird der Stapel zwischen zwei Belegen geteilt. Kläre mit der Steuerberatung, ob der Buchungstext ohne Kundennamen passt.
