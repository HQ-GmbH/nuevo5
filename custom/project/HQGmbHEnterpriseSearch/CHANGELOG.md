# Changelog

## [Unreleased]
### Changed
- Admin-API: Die Endpunkte deklarieren ihre Query-Parameter (`query` in `#[AdminRoute]`); unbekannte Parameter beantwortet nuevo5 mit 400.
### Fixed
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
