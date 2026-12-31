# DATEV-Export: eigenständige E-Rechnungen

## CHANGELOG: Hinzugefügt
- **E-Rechnungen im DATEV-Export** (2026-12-31; `engine/Nuevo5/Components/Datev/DatevRuns.php`, `DocumentPackage.php`, `engine/Nuevo5/AdminApi/Controller/DatevController.php`, `engine/Nuevo5/Commands/DatevExportCommand.php`, `admin-app/src/features/datev/`): E-Rechnungen, die nicht im PDF stecken (z. B. XRechnungen), liegen unverändert in einer eigenen ZIP-Datei neben dem Belegpaket (Dateischlüssel `xmls`). Belegpaket und ZUGFeRD-PDFs bleiben, wie sie sind. Noch nicht mit DATEV hochgeladen.
  *DATEV export: e-invoices that are not embedded into the PDF (e.g. XRechnung) are delivered unchanged in a separate ZIP file next to the document package. Not yet uploaded to DATEV.*

## CHANGELOG: Behoben
- **DATEV-Export meldet fehlende Originale** (2026-12-31; `engine/Nuevo5/Components/Datev/DatevRuns.php`): Die Vorschau prüft jetzt, ob PDF und eigenständige XML da sind; bisher tat das nur der Export. Lässt sich eine Datei des Exports nicht vollständig schreiben (auch die `document.xml` im Belegpaket), schlägt der Lauf fehl und nichts wird festgeschrieben. Die Dateien eines fehlgeschlagenen Laufs werden sofort gelöscht, damit sie keinen Speicherplatz belegen. Ein abgebrochener Schritt wird vollständig wiederholt; bisher konnten danach Dateien ohne Meldung fehlen.
  *DATEV export: the preview now reports missing PDFs and separate XML files. If a file cannot be written completely (including document.xml), the run fails, nothing is locked and its files are deleted at once. An interrupted step is repeated as a whole; files could be missing silently before.*

## FEATURELISTE: PDF und Belege
| DATEV-Export: eigenständige E-Rechnungen (XML) in eigener ZIP-Datei, Meldung fehlender PDFs und XML schon in der Vorschau | umgesetzt | Betreiber | 2026-12-31 | [DATEV-Export](docs/handbuch/datev-export.md) |

## HANDBUCH: Betreiberinnen und Betreiber
### DATEV-Export
- E-Rechnungen (seit 2026-12-31): Mit den Beleg-PDFs kommen eigenständige XML-Dateien, z. B. XRechnungen, in `E-Rechnungen_<Zeitraum>.zip`. ZUGFeRD-PDFs enthalten die XML bereits; fehlt so ein PDF, kommt die gespeicherte XML mit. Fehlende PDFs und XML melden Vorschau und Export am Beleg. Noch nicht mit DATEV hochgeladen; die Übergabe klärst du mit der Steuerberatung.
