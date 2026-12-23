# Cache leeren im laufenden Betrieb

## CHANGELOG: Behoben
- **Keine Fehlerseiten beim Leeren des Caches** (2026-12-23; `engine/Nuevo5/Components/Cache/CacheDirectory.php`, `engine/Shopware/Components/CacheManager.php`, `engine/Shopware/Commands/CacheClearCommand.php`, `engine/Shopware/Kernel.php`, `engine/Shopware/Components/Plugin/CachedConfigReader.php`, `engine/Nuevo5/Components/Model/AttributeModelLoader.php`, `engine/Nuevo5/Components/Template/CompiledTemplate.php`, `engine/Library/Doctrine/ORM/Proxy/ProxyFactory.php`, `var/cache/clear_cache.sh`): Wurde der Cache geleert, während Kunden im Shop waren, konnten einzelne Aufrufe mit einem Fehler enden. Jetzt tritt sofort ein leeres Verzeichnis an die Stelle des alten, und laufende Aufrufe legen fehlende Dateien neu an. Das gilt für Konsole, Backend und Plugin-Installation. Reste eines abgebrochenen Leerens verschwinden beim nächsten Leeren, frühestens nach zehn Minuten; Links und eingehängte Verzeichnisse bleiben erhalten.
  *Clearing the cache while the shop is in use no longer causes error pages, whether on the command line, in the backend or when installing plugins.*
- **SEO-Index nach dem Leeren des Caches** (2026-12-23; `engine/Shopware/Plugins/Default/Core/RebuildIndex/Components/SeoIndex.php`): Nur noch ein Aufruf erneuert den Index, statt mehrerer gleichzeitig.
  *Only one request at a time refreshes the SEO index.*
