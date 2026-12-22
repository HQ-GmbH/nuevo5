# Caches, Performance und Sitemap

## CHANGELOG: Hinzugefügt
- **Caches und Performance im neuen Backend (Vorschau)** (2026-12-22; neu `engine/Nuevo5/AdminApi/Cache/CacheCleaner.php`, `CacheOverview.php`, `ThemeFiles.php`, `engine/Nuevo5/AdminApi/Performance/`, `engine/Nuevo5/AdminApi/Controller/CacheController.php`, `PerformanceController.php`, `admin-app/src/features/caches/`; geändert `engine/Shopware/Components/DependencyInjection/admin-api/caches.xml`, `admin-app/src/layouts/ShellLayout.vue`): Seiten für Produktivmodus, Prüfungen des Servers, Leeren und Größe der Caches und alle Performance-Einstellungen je Shop, einschließlich der Regeln des HTTP-Caches. „Cache leeren“ steht jetzt auch in der Kopfzeile, mit Strg+Alt+X.
  *New backend: caches and performance (preview), with production mode, server checks, all performance settings per shop and "Clear cache" in the header (Ctrl+Alt+X).*
- **Gemeinsamer Endpunkt zum Leeren der Caches** (2026-12-22; `POST /admin-api/v1/caches/clear`, Dienst `Nuevo5\AdminApi\Cache\CacheCleaner`): für Module und Plugins, die nach einer Änderung Caches leeren müssen. Beschreibung in `docs/admin-api/caches.md` und `docs/backend/caches.md`.
  *Common endpoint and service for clearing caches, for modules and plugins.*
- **Sitemap im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/Sitemap/`, `engine/Nuevo5/AdminApi/Controller/SitemapController.php`): eigene Adressen und Ausschlüsse mit Suche nach Artikeln, Kategorien und Seiten, Stand der Sitemap je Shop.
  *New backend: sitemap with own addresses, exclusions and the state per shop.*

## CHANGELOG: Behoben
- **Priorität eigener Adressen in der Sitemap** (2026-12-22; `_sql/migrations/3205-sitemap-priority-decimal.php`, `engine/Shopware/Models/Sitemap/CustomUrl.php`, `themes/Backend/ExtJs/backend/performance/model/sitemap/custom_urls.js`, `themes/Backend/ExtJs/backend/performance/view/tabs/settings/elements/sitemap_custom_urls.js`): Die Priorität war eine ganze Zahl; Werte wie 0,5 wurden zu 0 oder 1. Jetzt gelten 0,0 bis 1,0. Vorhandene größere Werte werden zu 1,0.
  *The priority of own sitemap addresses now keeps one decimal (0.0 to 1.0).*
- **Eigene Adressen und Ausschlüsse der Sitemap** (2026-12-22; `engine/Shopware/Bundle/SitemapBundle/ConfigHandler/Database.php`): Schlug das Speichern einer Zeile fehl, war danach die ganze Liste leer. Die Liste wird jetzt in einer Transaktion ersetzt.
  *A failed save no longer empties the lists of own sitemap addresses and exclusions.*
- **Einstellungen wirken auch mit APCu sofort** (2026-12-22; neu `engine/Nuevo5/AdminApi/Cache/TaggedCache.php`; geändert `engine/Nuevo5/AdminApi/Settings/SettingsStore.php`, `engine/Nuevo5/AdminApi/PluginConfig/PluginConfigService.php`): Auf Servern mit APCu blieb der Cache der Einstellungen nach dem Speichern im neuen Backend stehen; der Shop nutzte bis zu eine Stunde die alten Werte. Das galt auch für Plugin-Einstellungen.
  *Settings saved in the new backend now take effect at once on servers with APCu.*
- **Sitemap mit Adressen, die „&“ enthalten** (2026-12-22; `engine/Shopware/Bundle/SitemapBundle/Struct/Url.php`): Eine Adresse wie `https://example.org/?a=1&b=2` machte die ganze Datei ungültig. Sonderzeichen werden jetzt maskiert.
  *Addresses with "&" no longer make the sitemap file invalid.*

## FEATURELISTE: Backend
| Caches, Performance und Sitemap im neuen Backend (Vorschau): Produktivmodus, Caches leeren auch aus der Kopfzeile, Einstellungen je Shop, eigene Adressen und Ausschlüsse | in Arbeit | Betreiber | 2026-12-22 | [Caches und Performance](docs/handbuch/STICHPUNKTE.md#caches-und-performance) |

## HANDBUCH: Betreiberinnen und Betreiber
### Caches und Performance
- Was: Cache leeren, Produktivmodus, Performance-Einstellungen und Sitemap im neuen Backend.
- Cache leeren: Besen-Symbol in der Kopfzeile oder Strg+Alt+X, dann bestätigen. Niemand wird abgemeldet, Warenkörbe bleiben. Der Shop ist danach kurz langsamer.
- Wann nötig: wenn eine Änderung im Shop nicht zu sehen ist, z. B. nach Arbeiten am Theme oder an Plugins. Nach dem Speichern von Artikeln und Kategorien ist es nicht nötig.
- Einzelne Caches: „Einstellungen“ > „Caches und Performance“. Dort steht zu jedem Cache, was er enthält und was nach dem Leeren passiert.
- Produktivmodus: im laufenden Betrieb immer einschalten. Der Entwicklungsmodus ist nur für den Aufbau des Shops gedacht.
- Performance-Einstellungen: „Per Cronjob“ ist für Topseller, Empfehlungen, Suche, SEO-URLs und Sitemap die richtige Wahl, sobald der Cronjob des Shops eingerichtet ist.
- Sitemap: eigene Adressen ergänzen, einzelne Artikel oder ganze Bereiche ausschließen. Änderungen stehen in der Sitemap, sobald sie neu erzeugt wurde.
- Noch im klassischen Backend: Indizes von Hand neu aufbauen, Kategoriebaum reparieren, Cache aufwärmen.
