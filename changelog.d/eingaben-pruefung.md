# Eingaben prüfen

## CHANGELOG: Geändert
- **Textbausteine: Sortierung und Filter der Liste strenger geprüft** (2026-12-30; `engine/Shopware/Controllers/Backend/Snippet.php`, `engine/Library/Zend/Db/Select.php`, Tests `tests/Functional/Controllers/Backend/SnippetTest.php`, `tests/Functional/Library/ZendDBTest.php`): Die Liste sortiert nur nach vorhandenen Spalten; fehlende oder unvollständige Angaben führen nicht mehr zu einem Fehler. `Zend_Db_Select` erkennt Funktionsaufrufe in Zeichenketten genauer. Für Plugins: Andere Ausdrücke als `new Zend_Db_Expr(…)` übergeben.
  *Snippets: sorting and filters of the list are checked more strictly. `Zend_Db_Select` recognizes function calls given as strings more precisely; plugins pass other expressions as `Zend_Db_Expr`.*
