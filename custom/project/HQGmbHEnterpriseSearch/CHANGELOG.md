# Changelog

## [Unreleased]
### Changed
- Hinweis zu den Standard-Relevanzen nennt nuevo5 statt Shopware.
- Klassisches Modul: Es gelten dieselben Rechte wie im neuen Backend (`hq_enterprise_search`). Rollen ohne vollen Zugriff brauchen `read` zum Öffnen und die Rechte zum Anlegen, Ändern und Löschen; die Statistik geht auch mit `analytics:read`, Product Streams ändern nur mit den Rechten für `productstream`. Rechte vergibst Du in der Benutzerverwaltung.

## [1.8.0] - 2026-12-22
### Changed
- Suchbegriffe werden je Shop gezählt. Das Update teilt vorhandene Zahlen mit dem Suchprotokoll des Shops auf und berichtigt die Spaltentypen älterer Installationen.
- „Meinten Sie“-Vorschläge aus der Statistik kommen aus demselben Shop.
- `getSearchesWithoutResults()` neu geschrieben, zusätzlich mit Zeitraum.
### Added
- OpenSearch 3 als Suchserver; die Seite „Index“ zeigt Name und Version des Servers.
- Statistik im neuen Backend: Filter für Shop und letzte Suche, Export; im klassischen Backend Spalte „Shop“.
- Kachel „Suche ohne Treffer“ für die Startseite des neuen Backends (`AdminApi/Dashboard/EmptySearchesTile.php`).
### Changed (Admin-API)
- Das Server-Plugin `analysis-phonetic` ist nicht mehr nötig. Ohne es entsteht der Index ohne die phonetischen Felder, die keine Suche abfragt. Der Status meldet dafür kein Problem mehr (`phonetic_missing` entfällt) und nennt den Server (`server`).
- Admin-API: Die Endpunkte deklarieren ihre Query-Parameter (`query` in `#[AdminRoute]`); unbekannte Parameter beantwortet nuevo5 mit 400.
### Fixed
- Statistik im klassischen Backend: Suchbegriffe mit Sonderzeichen werden richtig angezeigt und verlinkt.
- Änderungen an Blogartikeln, Kategorien, Herstellern, Einkaufswelten und Shopseiten über die Admin-API (neues Backend) oder die Konsole kommen in den Suchindex. Bisher gingen sie verloren.
- Blogtreffer beachten Anzeigedatum und Freigaben der Kategorie.

## [1.7.0] - 2026-12-18
### Changed
- An nuevo5 angepasst (DBAL 4, ORM-Attribute, PHP 8.3–8.5), Zweige für Shopware vor 5.7 entfernt, klare Meldung bei der Aktivierung ohne Elasticsearch.
- Storefront: barrierearme Ajax-Suche (ARIA-Combobox, Live-Region, Hinweis ohne Treffer, mobiles Layout), Texte in Deutsch und Englisch.
### Added
- Pflege im neuen Backend von nuevo5 über die Admin-API, ACL-Ressource `hq_enterprise_search`.

## [1.6.2] - 2026-12-17
### Added
- Initialer Import des Shopware-5-Suchplugins (Elasticsearch)
