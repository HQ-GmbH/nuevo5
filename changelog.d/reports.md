# Auswertungen und Übersicht

## CHANGELOG: Hinzugefügt
- **Auswertungen im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/Report/`, `engine/Nuevo5/AdminApi/Controller/ReportController.php`, `admin-app/src/features/reports/`, `_sql/migrations/3223-report-indexes.php`): Übersicht je Tag und alle Berichte des klassischen Moduls mit Zeitraum, Shopauswahl, Brutto oder Netto, Diagramm, Tabelle und Export als CSV oder Excel. Einige Zahlen sind gegenüber dem klassischen Modul korrigiert (`docs/backend/reports.md`).
  *New backend: daily overview and all reports of the classic module with period, shops, gross or net amounts, chart, table and export. Some figures are corrected.*
- **Eigene Berichte von Plugins** (2026-12-22; `engine/Nuevo5/AdminApi/Report/Report.php`): Dienst-Tag `nuevo5.admin_api.report`. Die Filter-Ereignisse `Shopware_Analytics_*` gelten auch für die neuen Berichte.
  *Plugins can add reports with the service tag `nuevo5.admin_api.report`; the filter events `Shopware_Analytics_*` apply to the new reports as well.*
- **Bericht „Suche ohne Treffer“** (2026-12-22; neu `custom/project/HQGmbHEnterpriseSearch/AdminApi/Report/EmptySearchesReport.php`): Suchbegriffe ohne Ergebnis je Shop.
  *HQ Enterprise Search: report of searches without results for each shop.*

## FEATURELISTE: Backend
| Auswertungen im neuen Backend: Übersicht je Tag und 21 weitere Berichte mit Diagramm und Export | in Arbeit | Betreiber | 2026-12-22 | [Auswertungen](docs/handbuch/STICHPUNKTE.md#auswertungen) |

## HANDBUCH: Betreiberinnen und Betreiber
### Auswertungen im neuen Backend
<a id="auswertungen"></a>
- Was: „Übersicht“ zeigt Umsatz, Bestellungen, Besucher und Neukunden je Tag. „Statistiken / Diagramme“ enthält alle weiteren Berichte: Umsatz nach Monat, Woche, Wochentag, Uhrzeit, Land, Zahlungsart, Versandart, Gerät, Kundengruppe, Kategorie, Hersteller, Partner und Herkunft, dazu verkaufte Artikel, Artikelaufrufe, Neu- und Stammkunden, Alter, Besucher, Bestellquoten und Suchbegriffe.
- Wo: Hauptbereich „Auswertungen“ (bisher Marketing > Auswertungen).
- So geht es: Zeitraum und Shops wählen, „Anzeigen“. Mehrere gewählte Shops stehen nebeneinander. Über „Kennzahl“ wechselt das Diagramm, „Als Tabelle anzeigen“ zeigt seine Werte. Spaltenüberschriften sortieren. „Exportieren“ liefert alle Zeilen als CSV- oder Excel-Datei.
- Beträge: brutto oder netto, immer in der Standardwährung, ohne stornierte Bestellungen. Unter der Tabelle steht, was die Spalten bedeuten.
- Abweichungen vom klassischen Modul sind gewollt: Gewählte Shops begrenzen alle Werte, Tage ohne Bestellung zählen mit 0, Neukunden zählen einmal, Artikelumsätze sind einheitlich brutto oder netto. Vollständige Liste: `docs/backend/reports.md`.
- Dauert ein Bericht länger als 20 Sekunden, bricht er ab. Dann einen kürzeren Zeitraum wählen. Berichte je Tag zeigen höchstens zwei Jahre.
- „Suche ohne Treffer“ kommt mit dem Plugin HQ Enterprise Suche: Begriffe, die im Zeitraum zuletzt gesucht wurden, je Shop. Die Anzahl umfasst alle Suchen seit Beginn der Aufzeichnung.
- Rechte: `overview` / `read` für die Übersicht, `analytics` / `read` für alle Berichte. Exporte von Suchbegriffen werden protokolliert.
