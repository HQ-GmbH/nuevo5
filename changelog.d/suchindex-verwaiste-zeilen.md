# Suche

## CHANGELOG: Behoben
- **Suchindex mit verwaisten Freitextfeldern** (2026-12-22; `engine/Shopware/Bundle/SearchBundleDBAL/SearchTerm/SearchIndexer.php`): Eine Zeile ohne Artikel am Ende einer Tabelle ließ bis zu 5.000 Suchwörter anderer Artikel wegfallen. Den Suchindex nach dem Update einmal neu aufbauen.
  *A row without a product at the end of a table made up to 5,000 keywords of other products disappear; rebuild the search index once after the update.*
