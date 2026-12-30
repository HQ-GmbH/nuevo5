# Eingaben prüfen

## CHANGELOG: Geändert
- **Textbausteine: Sortierung und Filter der Liste strenger geprüft** (2026-12-30; `engine/Shopware/Controllers/Backend/Snippet.php`, `engine/Library/Zend/Db/Select.php`, Tests `tests/Functional/Controllers/Backend/SnippetTest.php`, `tests/Functional/Library/ZendDBTest.php`): Die Liste sortiert nur nach vorhandenen Spalten; fehlende oder unvollständige Angaben führen nicht mehr zu einem Fehler. `Zend_Db_Select` erkennt Funktionsaufrufe in Zeichenketten genauer. Für Plugins: Andere Ausdrücke als `new Zend_Db_Expr(…)` übergeben.
  *Snippets: sorting and filters of the list are checked more strictly. `Zend_Db_Select` recognizes function calls given as strings more precisely; plugins pass other expressions as `Zend_Db_Expr`.*
- **Klassisches Backend: Hilfetexte einheitlich ausgegeben** (2026-12-30; `themes/Backend/ExtJs/backend/base/attribute/field/Shopware.form.field.MediaGrid.js`, `themes/Backend/ExtJs/backend/base/component/Shopware.form.field.ColorField.js`): Medienauswahl und Farbfeld behandeln Hilfetexte wie alle anderen Felder. Einfache Formatierung und Links bleiben möglich.
  *Classic backend: help texts of the media selection and the color field are handled like those of all other fields.*
- **Installation: Datenbanknamen als Text angezeigt** (2026-12-30; `recovery/install/assets/javascript/jquery.installer.js`): Die Auswahlliste der Datenbanken zeigt auch Namen mit Sonderzeichen richtig an.
  *Installer: the list of databases shows names with special characters correctly.*
