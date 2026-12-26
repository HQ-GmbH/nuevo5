# Umstieg von Shopware 5

## CHANGELOG: Hinzugefügt
- **Umstiegs-Check: Kerndateien, Lizenzen und Plugin-Regeln** (2026-12-26; `tools/umstiegs-check/nuevo5-umstiegs-check.php`, neu `build/umstiegs-check/generate.php`, `engine/Nuevo5/PluginMigration/Rule/CheckRules.php`): Der Check nennt geänderte, fehlende und zusätzliche Kerndateien gegenüber Shopware 5.7.20, zeigt je Plugin die Lizenz und beurteilt es mit den Regeln des Werkzeugs „Plugin anpassen“, soweit das in einer Datei ohne Netz geht.
  *Migration check: names changed core files, shows the licence of each plugin and applies the shared plugin rules offline.*
