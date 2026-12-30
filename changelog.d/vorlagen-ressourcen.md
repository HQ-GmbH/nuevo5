# Vorlagen-Ressourcen

## CHANGELOG: Sicherheit und Datenschutz
- **Quellen von Smarty-Vorlagen begrenzt** (2026-12-30; neu `engine/Nuevo5/Components/Template/RejectedResource.php`, geändert `engine/Library/Enlight/Template/Manager.php`): Vorlagen kommen nur noch aus Dateien, Texten und registrierten Ressourcen, nicht mehr aus PHP-Streams. Das gilt überall, auch für E-Mail-Vorlagen, Shoptexte und Dokumente. Ein Plugin mit eigener Vorlagenquelle meldet sie wie bisher mit `registerResource()` oder als Smarty-Plugin `resource.<name>.php` an.
  *Smarty templates are loaded from files, texts and registered resources only, no longer from PHP streams.*
