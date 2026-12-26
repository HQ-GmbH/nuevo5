# Tempo der Storefront

## CHANGELOG: Geändert
- **Schnellere Seiten in der Storefront** (2026-12-26; neu `engine/Nuevo5/Components/Autoload/PluginClassLoader.php`; geändert `engine/Shopware/Components/Template/Security.php`, `engine/Nuevo5/Components/Template/Inheritance.php`, `engine/Shopware/Bundle/PluginInstallerBundle/Service/PluginInitializer.php`, `engine/Nuevo5/Components/PriceHistory/LowestPriceSubscriber.php`, `engine/Shopware/Core/sArticles.php`, `engine/Shopware/Controllers/Frontend/Search.php`, `engine/Shopware/Controllers/Frontend/AjaxSearch.php`):
  - Erlaubte Template-Ordner werden höchstens alle zwei Sekunden neu aufgelöst statt für jede Template-Datei. Der Pfad jeder Datei wird weiter jedes Mal geprüft, geänderte Ordner gelten sofort.
  - Template-Blöcke, die kein anderes Template ersetzt, werden direkt ausgegeben.
  - Klassen des Shops werden nicht mehr zuerst bei den Plugins gesucht.
  - Kategorien, Suche und Suchvorschläge laden den niedrigsten Preis der letzten 30 Tage mit einer Abfrage für alle Artikel statt mit einer je reduziertem Artikel.

  Für Themes und Plugins ändert sich nichts.
  *Faster storefront pages: the check of template files remembers the allowed directories for up to two seconds, blocks that no template replaces are rendered directly, classes of the shop are no longer searched in the plugins first, and category pages, search and search suggestions load the lowest price of the last 30 days with one query instead of one per reduced product. Nothing changes for themes and plugins.*
