# HQ Enterprise Suche: Statistik je Shop

## CHANGELOG: Hinzugefügt
- **Enterprise Suche: Statistik nach Shop und Zeitraum** (2026-12-22; `custom/project/HQGmbHEnterpriseSearch/AdminApi/Controller/StatisticsController.php`, `Models/Repository.php`, `Controllers/Backend/HQGmbHEnterpriseSearchStatistics.php`, `Resources/views/backend/analytics/`, `Resources/admin-api/openapi.yaml`, `admin-app/src/features/enterprise-search/StatisticsTab.vue`, `i18n.ts`): Filter für Shop, „Ohne Treffer“ und letzte Suche, Export als CSV oder XLSX; im klassischen Backend neue Spalte „Shop“.
  *Enterprise search: statistics with filters for shop and period and an export.*

## CHANGELOG: Behoben
- **Enterprise Suche zählt Suchbegriffe je Shop** (2026-12-22; Plugin-Version 1.8.0; neu `custom/project/HQGmbHEnterpriseSearch/Components/SchemaUpdate.php`, `StatisticsImport.php`; geändert `Models/Statistics.php`, `Models/Repository.php`, `HQGmbHEnterpriseSearch.php`, `Bundle/SearchBundleES/FacetHandler/SuggestionFacetHandler.php`; Test `tests/Functional/Plugins/HQGmbHEnterpriseSearch/StatisticsTest.php`): Bisher teilten sich alle Shops eine Zeile je Suchbegriff; Suchen anderer Shops zählten beim ersten Shop mit, und „Ohne Treffer“ zeigte das Ergebnis des zuletzt durchsuchten Shops. In Installationen mit Version 1.7.0 fehlte der eindeutige Index, jede Suche ergab eine eigene Zeile. Das Update des Plugins im Plugin-Manager teilt vorhandene Zahlen mit dem Suchprotokoll auf und berichtigt die Spaltentypen älterer Installationen, ohne Daten zu löschen. Es liest die Modelle des Plugins direkt, nicht aus dem Modell-Cache (APCu, Redis), der noch den Stand vor dem Update enthalten kann. Vorschläge aus der Statistik kommen nur noch aus demselben Shop.
  *Enterprise search counts search terms per shop; the plugin update separates existing numbers and corrects the column types of older installations.*

## HANDBUCH: Betreiberinnen und Betreiber
### HQ Enterprise Suche
- Statistik (seit Version 1.8.0, 22.12.2026): je Shop und Suchbegriff eine Zeile, Filter für Shop, „Ohne Treffer“ und Zeitraum der letzten Suche, Export mit Protokoll. Bestehende Installationen brauchen das Update des Plugins im Plugin-Manager; Einzelheiten in [`enterprise-suche.md`](enterprise-suche.md), Abschnitt 3.
