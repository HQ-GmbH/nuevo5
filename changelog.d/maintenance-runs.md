# Wartungsläufe

## CHANGELOG: Hinzugefügt
- **Wartungsläufe im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/Maintenance/`, `engine/Nuevo5/AdminApi/Theme/ThemeWarmUp.php`, `engine/Nuevo5/AdminApi/Theme/ThemeWarmUpBusyException.php`, `engine/Nuevo5/AdminApi/Controller/MaintenanceRunController.php`, `_sql/migrations/3207-maintenance-runs.php`, `admin-app/src/features/maintenance-runs/`; geändert `engine/Shopware/Components/DependencyInjection/admin-api/maintenance-runs.xml`, `admin-app/src/components/RunProgress.vue`, `admin-app/src/i18n/backgroundRuns.ts`): SEO-URLs, Sitemap, Topseller und Empfehlungen neu berechnen, Seiten und Themes vorab erzeugen und Kategorien reparieren, im Hintergrund mit Fortschritt, Anhalten und Fortsetzen. Die Kategoriereparatur zeigt vorher, was sie löscht. Erreicht der Server den Shop nicht, nennt der Lauf den Grund.
  *Maintenance runs in the new backend: calculate SEO URLs, sitemap, top sellers and recommendations, warm up pages and themes and repair categories, in the background with progress, pause and continue. The repair of the categories shows beforehand what it deletes. If the server does not reach the shop, the run gives the reason.*

## CHANGELOG: Geändert
- **Cronjobs und Wartungsläufe arbeiten nicht gleichzeitig** (2026-12-22; geändert `engine/Shopware/Plugins/Default/Core/MarketingAggregate/Bootstrap.php`, `engine/Shopware/Plugins/Default/Core/MarketingAggregate/Components/AlsoBought.php`, `engine/Shopware/Plugins/Default/Core/MarketingAggregate/Components/SimilarShown.php`, `engine/Shopware/Plugins/Default/Core/RebuildIndex/Bootstrap.php`, `engine/Shopware/Bundle/SitemapBundle/Subscriber/CronjobSubscriber.php`, `engine/Nuevo5/AdminApi/SearchSettings/SearchIndexRuns.php`): Die Cronjobs für SEO-URLs, Suchindex, Topseller, Empfehlungen und Sitemap lassen eine Runde aus, solange ein Lauf derselben Art arbeitet.
  *The cron jobs for SEO URLs, search index, top sellers, recommendations and sitemap skip a round while a run of the same kind is working.*
- **Caches, Performance und Sitemap im neuen Backend sind keine Vorschau mehr** (2026-12-22; geändert `admin-app/src/features/caches/`, `admin-app/src/features/settings/SettingsFormView.vue`, `admin-app/src/features/settings/i18n.ts`): Der Menüpunkt „Cache/Performance“ öffnet das neue Backend; das klassische Modul bleibt von dort erreichbar. Hinweise führen zu den Wartungsläufen.
  *Caches, performance and sitemap are no preview any more: the menu entry opens the new backend, the classic module can still be reached from there. Hints lead to the maintenance runs.*

## FEATURELISTE: Backend
<!-- ersetzt: | Caches, Performance und Sitemap im neuen Backend (Vorschau): -->
| Caches, Performance und Sitemap im neuen Backend: Produktivmodus, Caches leeren auch aus der Kopfzeile, Einstellungen je Shop, eigene Adressen und Ausschlüsse | umgesetzt | Betreiber | 2026-12-22 | [Caches und Performance](docs/handbuch/STICHPUNKTE.md#caches-und-performance) |
| Wartungsläufe im neuen Backend: SEO-URLs, Sitemap, Suchindex, Topseller, Empfehlungen, Seiten und Themes vorab erzeugen, Kategorien reparieren mit Vorschau | umgesetzt | Betreiber | 2026-12-22 | [Wartungsläufe](docs/handbuch/STICHPUNKTE.md#wartungsläufe) |

## HANDBUCH: Betreiberinnen und Betreiber
### Caches und Performance
<!-- ersetzt -->
- Was: Cache leeren, Produktivmodus, Performance-Einstellungen und Sitemap im neuen Backend.
- Cache leeren: Besen-Symbol in der Kopfzeile oder Strg+Alt+X, dann bestätigen. Niemand wird abgemeldet, Warenkörbe bleiben. Der Shop ist danach kurz langsamer.
- Wann nötig: wenn eine Änderung im Shop nicht zu sehen ist, z. B. nach Arbeiten am Theme oder an Plugins. Nach dem Speichern von Artikeln und Kategorien ist es nicht nötig.
- Einzelne Caches: „Einstellungen“ > „Caches und Performance“. Dort steht zu jedem Cache, was er enthält und was nach dem Leeren passiert.
- Produktivmodus: im laufenden Betrieb immer einschalten. Der Entwicklungsmodus ist nur für den Aufbau des Shops gedacht.
- Performance-Einstellungen: „Per Cronjob“ ist für Topseller, Empfehlungen, Suche, SEO-URLs und Sitemap die richtige Wahl, sobald der Cronjob des Shops eingerichtet ist.
- Sitemap: eigene Adressen ergänzen, einzelne Artikel oder ganze Bereiche ausschließen. Änderungen stehen in der Sitemap, sobald sie neu erzeugt wurde.
- Von Hand neu berechnen oder aufwärmen: Seite „Wartungsläufe“.

### Wartungsläufe
- Was: Berechnete Daten des Shops erneuern, Seiten und Design vorab erzeugen, Kategorien reparieren. Wo: „Einstellungen“ > „Wartungsläufe“.
- Im Alltag nicht nötig: Der Shop erneuert die Daten selbst. Starte einen Lauf nach größeren Änderungen, nach einem Import oder wenn etwas veraltet aussieht.
- Läufe arbeiten im Hintergrund. Du kannst die Seite schließen, anhalten, fortsetzen oder abbrechen. Der Shop bleibt erreichbar.
- SEO-URLs: nach Änderungen am Muster der Adressen. Alte Adressen leiten weiter.
- Suche und Empfehlungen: Suchindex, Topseller, „Kunden kauften auch“ und „Kunden haben sich ebenfalls angesehen“, z. B. nach dem Import von Bestellungen.
- Seiten vorab erzeugen: nach dem Leeren des Caches oder vor einer Werbeaktion. „Normal“ belastet den Server wenig.
- Design vorab erzeugen: nach Änderungen an Theme oder Plugins. Hat ein Theme einen Fehler, behält der Shop das bisherige Design.
- Kategorien reparieren: erst „Jetzt prüfen“. Du siehst, welche Zuordnungen ins Leere zeigen und gelöscht würden. Artikel und Kategorien löscht der Lauf nie.
- Bleibt ein Lauf stehen, steht der Grund dabei, z. B. eine Firewall, die Aufrufe des Servers an den eigenen Shop sperrt. Danach „Fortsetzen“.
- Rechte: Ressource `performance`: `read` zum Ansehen, `update` zum Starten; Seiten vorab erzeugen geht auch mit `clear`.
