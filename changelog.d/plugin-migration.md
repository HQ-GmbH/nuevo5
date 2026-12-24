# Plugin-Migrationstool

## CHANGELOG: Behoben
- **Plugin-Migrationstool: Freitextfelder mit dem Typ `int` bleiben Text** (2026-12-25; `engine/Nuevo5/PluginMigration/Fix/Fixer/AttributeTypeFixer.php`, `engine/Nuevo5/PluginMigration/Resources/rules.php`): Das Tool schreibt `string` statt `integer`, damit vorhandene Werte beim Update des Plugins erhalten bleiben.
  *Plugin migration tool: attributes with the unknown type `int` become `string`, so existing values are kept.*
