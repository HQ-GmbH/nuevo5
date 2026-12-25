# Kürzerer Weg für Seiten aus dem Cache

## CHANGELOG: Geändert
- **Seiten aus dem HTTP-Cache brauchen weniger Rechenzeit** (2026-12-26; neu `engine/Nuevo5/Components/Autoload/DeferredFiles.php`, geändert `shopware.php`, `autoload.php`, `engine/Shopware/Kernel.php`, `engine/Shopware/Components/HttpCache/AppCache.php`, `engine/Shopware/Configs/Default.php`): Bibliotheken und Module, die nur der Shop selbst braucht, werden erst geladen, wenn eine Seite nicht im Cache liegt. Fordern `config.php` oder eine Erweiterung vorher eine weitere Klasse an, werden sie sofort geladen. Konsole, Installation und eine eigene `shopware.php` arbeiten wie bisher. Einzurichten ist nichts.
  *Pages from the HTTP cache need less computing time: libraries and modules only the shop itself needs are loaded once a page is not in the cache, or as soon as `config.php` or an extension requests another class. The console, the installer and a customised `shopware.php` work as before. No set-up needed.*
