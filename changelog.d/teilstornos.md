# Teilstornos

## CHANGELOG: Hinzugefügt
- **Mehrere Stornorechnungen und Gutschriften zu einer Rechnung** (2027-01-01; neu `engine/Nuevo5/Components/Document/` (`CorrectionCalculator`, `CorrectionException`, `DocumentContent`, `DocumentCorrections`, `DocumentPosition`, `DocumentPositions`, `InvoiceBalance`, `InvoiceBalances`, `PreparedCorrection`), `engine/Nuevo5/AdminApi/Order/OrderCorrections.php`, `engine/Nuevo5/AdminApi/Controller/OrderCorrectionController.php`, `_sql/migrations/3390-document-positions.php`, `admin-app/src/features/orders/OrderCorrectionDialog.vue`, `corrections.ts`; geändert `engine/Shopware/Components/Document.php`, `engine/Shopware/Models/Document/Order.php`, `engine/Nuevo5/AdminApi/Order/`, `OrderDocuments.vue`): Auf der Bestellseite öffnet „Storno oder Gutschrift“ einen Dialog mit berechneter, erledigter und offener Menge. Gutscheine und Rabatte werden nach Warenwert vorgeschlagen, Versandkosten ganz oder teilweise. Zusammen nie mehr als die Rechnung, in der Summe auf den Cent genau.
  *Several cancellations and credit notes per invoice, over chosen positions and quantities, never more than invoiced.*
- **Belege speichern ihre Positionen** (2027-01-01; `s_nuevo5_document_contents`, `s_nuevo5_document_positions`, `nuevo5:documents:verify`): unveränderlich und mit Prüfsumme. Passt die einer Stornorechnung oder Gutschrift nicht, entsteht kein weiterer Beleg zur Rechnung. Stornorechnungen, Gutschriften, E-Rechnung und DATEV-Export nutzen sie, auch wenn die Bestellung später geändert wurde.
  *Accounting documents store their positions; corrections, e-invoice and DATEV export use them.*

## CHANGELOG: Geändert
- **Eine volle Stornorechnung oder Gutschrift je Rechnung** (2027-01-01; `engine/Shopware/Components/Document.php`, `engine/Shopware/Controllers/Backend/Order.php`, `engine/Nuevo5/AdminApi/Order/OrderBatchProcessor.php`): Dokumentformular, Stapel und klassisches Backend erstellen sie wie bisher, aber nicht mehr zusätzlich zu einer vorhandenen der anderen Art. Sie hat die Positionen der Rechnung, nicht die der geänderten Bestellung, und immer deren Betrag: Hat eine ältere Rechnung keine gespeicherten Positionen und die Bestellung inzwischen einen anderen Betrag, wird sie abgelehnt.
  *Full corrections are refused if the invoice already has a cancellation or a credit note, or if their amount would not be that of the invoice.*
- **Stapel: keine E-Mail ohne Beleg** (2027-01-01; `engine/Nuevo5/AdminApi/Order/OrderBatchOperations.php`, `engine/Shopware/Controllers/Backend/Order.php`): Wurde kein Beleg erstellt und ist keiner eindeutig zum Anhängen da, geht keine E-Mail zum Beleg an den Kunden.
  *Batch: no document e-mail if there is no document to attach.*
- **Keine Stornorechnung ohne Rechnung** (2027-01-01; `engine/Nuevo5/Components/Document/DocumentCorrections.php`): Beide Backends, Stapel und API lehnen sie mit einer verständlichen Meldung ab. Gutschriften ohne Rechnung und Plugins mit `_allowMultipleDocuments` gehen weiter.
  *A cancellation invoice needs an invoice.*

## CHANGELOG: Behoben
- **Rechnung: netto plus Steuer ergibt brutto** (2027-01-01; `engine/Shopware/Models/Document/Order.php`, `engine/Shopware/Components/Document.php`, `DocumentContent.php`): Die PDF zeigt die Summen und Steuern der gespeicherten Positionen. Bei älteren Bestellungen mit aufgeteilten Versandkosten wichen sie um einen Cent ab.
  *Invoices show the amounts that are stored with them; net and tax add up to the total.*
- **E-Rechnung einer Gutschrift** (2027-01-01; `engine/Nuevo5/Components/EInvoice/EInvoiceService.php`): Sie nennt die gewählte Rechnung, nicht immer die neueste.
  *The e-invoice of a credit note names the chosen invoice.*
- **Belege nach dem Löschen des Kundenkontos** (2027-01-01; `engine/Shopware/Models/Document/Order.php`): Zu Bestellungen gelöschter Kunden lassen sich wieder Belege erstellen, auch Stornorechnungen.
  *Documents can be created for orders of deleted customers.*
- **Anschrift auf Stornorechnung und Gutschrift** (2027-01-01; neu `engine/Nuevo5/Components/Document/DocumentAddress.php`, `_sql/migrations/3399-document-addresses.php`; geändert `DocumentParties.php`, `DocumentPartyReader.php`, `engine/Shopware/Models/Document/Order.php`, `EInvoiceService.php`, `DatevDocumentLoader.php`): Jeder neue Buchungsbeleg speichert Rechnungs- und Lieferanschrift. Stornorechnung und Gutschrift, ihre E-Rechnung und der DATEV-Export nehmen die der Rechnung, auch wenn die Bestellung inzwischen eine andere hat. Ältere Belege wie bisher.
  *Documents store their addresses; cancellations and credit notes have those of their invoice.*
- **Keine Rechnung mit negativem Betrag** (2027-01-01; `engine/Shopware/Components/Document.php`, `CorrectionException.php`, `engine/Nuevo5/AdminApi/Order/OrderCorrections.php`, `snippets/backend/order/document_correction.ini`, `admin-app/src/features/orders/`): Sie ließ sich nicht stornieren und hielt den DATEV-Export auf. Jetzt lehnen beide Backends und die API sie mit einer verständlichen Meldung ab.
  *Invoices with an amount of less than 0 are refused.*
- **Vorschlag bei großen Gutscheinen** (2027-01-01; `engine/Nuevo5/Components/Document/CorrectionCalculator.php`): Ist ein Gutschein größer als die Ware seines Steuersatzes, richtet sich sein Anteil nach der ganzen Ware.
  *Discounts larger than the goods of their tax rate are proposed by the value of all goods.*

## FEATURELISTE: PDF und Belege
| Mehrere Stornorechnungen und Gutschriften zu einer Rechnung, etwa bei Rücksendungen in mehreren Paketen: Positionen und Mengen wählen, Vorschau, offener Rest | umgesetzt | Betreiber | 2027-01-01 | [Belege](docs/backend/documents.md) |

## HANDBUCH: Betreiberinnen und Betreiber
### Storno und Gutschrift in Teilen
- Was: Kommt Ware nach und nach zurück, erstellst du zu einer Rechnung mehrere Stornorechnungen oder Gutschriften. Jede bekommt eine eigene Nummer und nennt die Rechnung.
- Wo: Bestellseite > „Dokumente“ > „Storno oder Gutschrift“. Recht: „order“ bearbeiten.
- So geht es: Art des Belegs wählen, bei „Jetzt“ die zurückgekommene Menge eintragen, „Vorschau (PDF)“ prüfen, „Erstellen“. „Alles noch Offene“ übernimmt den ganzen Rest.
- Gutscheine, Rabatte und Zuschläge teilt der Shop nach dem Warenwert auf; du kannst den Betrag ändern. Versandkosten bleiben, solange du nichts einträgst.
- Grenze: Alle Belege zusammen sind nie mehr als die Rechnung. In der Liste steht bei der Rechnung, was noch offen ist.
- Widerruf: Hat der Kunde im Widerruf Artikel ausgewählt, sind sie schon eingetragen, ohne das, was du seitdem storniert oder gutgeschrieben hast. Prüfe, was wirklich zurückkam.
- Bestellung nach der Rechnung geändert: Es zählen die Positionen der Rechnung.
- Ältere Rechnungen (vor diesem Update): Stornorechnung und Gutschrift gehen nur, wenn die Bestellung noch genau den Rechnungsbetrag hat. Sonst stelle ihre Positionen wieder so her, wie sie auf der Rechnung stehen. Gibt es schon eine ältere Stornorechnung oder Gutschrift, gilt die Rechnung als erledigt.
- Nicht automatisch: Lagerbestand, Zahlungsstatus und Erstattung ändern sich nicht. Auch die Auswertungen zählen weiter die ganze Bestellung.
- Klassisches Backend und Stapelverarbeitung: wie bisher ein voller Beleg. Gibt es schon eine Stornorechnung oder Gutschrift, verweist die Meldung auf das neue Backend. Im Stapel geht dann keine E-Mail zum Beleg raus, wenn kein Beleg eindeutig zum Anhängen da ist.
- Eine Stornorechnung braucht eine Rechnung. Gibt es keine, erstelle sie zuerst.
- Ob Stornorechnung oder Gutschrift passt, klärst du mit deiner Steuerberatung.

### Belege: Schutz, Nummern und Protokoll
- Positionen: Jeder neue Beleg speichert seine Positionen mit Prüfsumme. Sie lassen sich nicht ändern; `bin/console nuevo5:documents:verify` prüft sie mit.
- Anschriften: Jeder neue Beleg speichert Rechnungs- und Lieferanschrift. Ändert sich die Bestellung, behalten Stornorechnung und Gutschrift die der Rechnung.
- Datenschutz: Die gespeicherten Anschriften bleiben mit dem Beleg, auch nach dem Löschen des Kundenkontos. Nenne sie im Verzeichnis der Verarbeitungstätigkeiten und im Löschkonzept.
- „Der Beleg hätte einen Betrag unter 0“: Erstelle die Rechnung ohne „Netto (ohne Steuer)“ oder prüfe Gutscheine und Rabatte der Bestellung.

## HANDBUCH: Plugin-Anbieter
### Bestellungen im neuen Backend
- Mehrere Stornorechnungen und Gutschriften zu einer Rechnung sind seit 01.01.2027 möglich, über „Storno oder Gutschrift“ in der Karte „Dokumente“ oder `POST /v1/orders/{id}/corrections`. Die Aussage oben, das gehe nicht, gilt nur noch für das Dokumentformular.
- Plugins erzeugen Belege weiter mit `Shopware_Components_Document`. Stornorechnung und Gutschrift bekommen dabei die Positionen der Rechnung, außer das Plugin ändert Mengen oder Beträge über `Shopware_Models_Order_Document_Filter_Parameters` oder setzt `_allowMultipleDocuments`. Gibt es schon eine, folgt `DocumentLockedException` mit dem Grund `corrected`. Passt der Betrag nicht zur Rechnung, weil deren Positionen nicht bekannt sind, folgt `CorrectionException`, ebenso bei einer Stornorechnung ohne Rechnung.
- Auf Rechnungen gleicht der Kern `amount`, `amount_netto`, `price` und `netto` der Versandkosten sowie Summen und Steuern an die gespeicherten Werte an, nur bei Rundungsdifferenzen. Von Plugins geänderte Werte und eigene Felder der Positionen bleiben.
