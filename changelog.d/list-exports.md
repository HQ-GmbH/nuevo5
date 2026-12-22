# Listenexport

## CHANGELOG: Hinzugefügt
- **Neues Backend: Listen als CSV und XLSX exportieren** (2026-12-22; neu `engine/Nuevo5/AdminApi/ListExport/`, `engine/Nuevo5/AdminApi/Attribute/ListExport.php`, `engine/Nuevo5/AdminApi/Controller/ListExportController.php`, `_sql/migrations/3200-list-exports.php`, `admin-app/src/components/ListExportButton.vue`; geändert `engine/Nuevo5/AdminApi/Listing/`, Listen-Controller der Admin-API): gemeinsamer Export für jede Liste mit Listen-Schema unter `/v1/list-exports`, mit Filtern, Sortierung und Rechten der Liste. Schutz vor Formeln in Zellen, große Mengen im Hintergrund, Dateien werden nach einem Tag gelöscht. Der Abruf personenbezogener Daten wird im Log protokolliert. Die Schaltfläche ist noch in keine Seite eingesetzt.
  *New backend: export of every list as CSV and XLSX through the Admin API, with filters, sorting and privileges of the list.*

## CHANGELOG: Behoben
- **Admin-API: Namen von Zahlungs- und Versandarten in Hintergrundläufen** (2026-12-22; `engine/Nuevo5/AdminApi/Order/OrderLabels.php`): Fehlerkorrektur. Der Zwischenspeicher unterscheidet jetzt die Sprache.
  *Admin API: cached names of payment and shipping methods are kept per language.*
- **Admin-API: Blättern mit `after` bei Preisen** (2026-12-22; `engine/Nuevo5/AdminApi/Listing/ListDefinition.php`): Fehlerkorrektur. Bei Sortierung nach einem Preis mit vielen Nachkommastellen konnten Zeilen mit gleichem Preis fehlen oder doppelt vorkommen.
  *Admin API: keyset pagination keeps all digits of prices, so rows with the same price are neither skipped nor repeated.*

## FEATURELISTE: Backend
| Listenexport im neuen Backend: jede Liste mit Listen-Schema als CSV oder XLSX über die Admin-API, gleiche Filter, Sortierung und Rechte wie die Liste, große Mengen im Hintergrund, Protokoll bei personenbezogenen Daten; Schaltfläche als Baustein | in Arbeit | Betreiber | 2026-12-22 | [Listen exportieren](docs/handbuch/STICHPUNKTE.md#listen-exportieren) |

## HANDBUCH: Betreiberinnen und Betreiber
### Listen exportieren
- Was: alle Treffer einer Liste als CSV- oder Excel-Datei, mit der aktuellen Suche, den Filtern, der Sortierung und den angezeigten Spalten.
- Rechte: das Recht, die Liste zu sehen; bei der Artikelübersicht zusätzlich das Recht „articlelist“ export.
- Bis 2.000 Zeilen ist die Datei meist sofort fertig. Größere Exporte laufen im Hintergrund weiter; dafür muss der Cronjob „Hintergrundverarbeitung“ laufen. Höchstens 200.000 Zeilen je Export und drei unfertige Exporte je Benutzer.
- Dateien sieht nur, wer sie angelegt hat. Sie werden nach einem Tag gelöscht.
- Datenschutz: Bei Kunden, Bestellungen und abgebrochenen Bestellungen steht jedes Anlegen und Herunterladen im Modul „Log“: Benutzer, Zeit, Zahl der Zeilen, Spalten und verwendete Filter ohne deren Werte.
- Ein Apostroph vor Werten wie `=…`, `+…`, `-…` oder `@…` ist Absicht: So führt die Tabellenkalkulation sie nicht als Formel aus.

## HANDBUCH: Entwicklung und Betrieb
### Listenexport für eigene Listen
- Attribut `#[ListExport('dateiname', personalData: …)]` an der Methode der Liste, Schaltfläche `ListExportButton.vue`: `docs/backend/list-exports.md`.
- Dateien liegen unter `var/nuevo5/list-exports`, Einträge in `s_nuevo5_list_exports` (Migration 3200).
