# CI, Servervorgaben und Cronjobs

## CHANGELOG: Hinzugefügt
- **Wöchentlicher Test mit MariaDB 10.6** (2026-12-23; neu `.github/workflows/database-minimum.yml`): Testsuite mit PHP 8.3 gegen die niedrigste unterstützte MariaDB-Version, auch von Hand startbar.
  *Weekly test run against MariaDB 10.6, the lowest supported version.*
- **Regeln für Apache in der CI geprüft** (2026-12-23; neu `.github/scripts/check-apache-config.sh`, `webserver-testtree.sh`; `check-nginx-config.sh`): Apache läuft mit den mitgelieferten `.htaccess`-Dateien, im Hauptverzeichnis und in einem Unterverzeichnis; Apache und nginx prüfen denselben Dateibaum.
  *CI: the shipped Apache rules are tested like the nginx template.*
- **Systeminfo prüft auch `vendor/`** (2026-12-23; `engine/Nuevo5/Components/Webserver/WebserverProtectionCheck.php`, `snippets/backend/systeminfo/view.ini`, `admin-app/src/features/system-info/i18n.ts`).
  *The web server self-test covers vendor/.*

## CHANGELOG: Geändert
- **Cronjobs: Der am längsten wartende kommt zuerst** (2026-12-23; `engine/Library/Enlight/Components/Cron/Adapter/DBAL.php`, `engine/Shopware/Plugins/Default/Core/Cron/Cron.php`): Bisher startete ein Aufruf den zuletzt fällig gewordenen Cronjob zuerst. Endete dieser jedes Mal mit einem Fehler, kamen ältere nie an die Reihe. **Für Plugins:** Wer sich auf die Reihenfolge fälliger Cronjobs verlassen hat, prüft das. Beim Aufruf über die Adresse `/backend/cron` läuft jeder Cronjob jetzt einmal je Aufruf, wie bei `sw:cron:run`.
  *Cron jobs: the job that has been waiting longest starts first; a job that always fails no longer blocks the others. Each job runs once per call of /backend/cron.*
- **Webserver: Vorlagen für Apache und nginx liefern dieselben Dateien aus** (2026-12-23; `.htaccess.dist`, `media/.htaccess`, `nginx.conf.dist`): Gesperrt sind Quelltext, Werkzeuge, versteckte Dateien, Kopien (`.bak`, `~` usw.), die neuen Dateien eines Updates (`files/update/`) sowie Archive im Hauptverzeichnis; in `media/`, `files/` und `web/` läuft kein PHP. **Beim Update beachten:** Dateien zum Herunterladen gehören nach `files/downloads/`, eigene PHP-Dateien nicht in `media/`, `files/` oder `web/`. Wer eine eigene nginx-Konfiguration nutzt, übernimmt die Änderungen aus der Vorlage.
  *Web server templates: Apache and nginx deliver the same files; sources, tools, hidden files, copies, files/update/ and archives in the root are blocked, and PHP does not run in media/, files/ and web/. Put downloads into files/downloads/.*
- **Neuere Datenbanken empfohlen** (2026-12-23; `docs/SYSTEMANFORDERUNGEN.md`, `README.md`, `docs/handbuch/umstieg-von-shopware-5.md`, `tools/umstiegs-check/nuevo5-umstiegs-check.php`): MySQL 8.4 oder MariaDB 10.11. Die Mindestversionen bleiben. Der Umstiegs-Check nennt die Empfehlung und meldet MySQL 8.4 nicht mehr als ungeprüft.
  *Recommended database: MySQL 8.4 or MariaDB 10.11; the minimum versions stay.*
- **Barrierefreiheit ist Pflicht für jede Änderung** (2026-12-23; `.github/workflows/ci.yml`, `tests/accessibility/`): Der Browsertest von Storefront und neuem Backend gehört zu „CI-Ergebnis“ und schlägt auch bei der Schwere „serious“ fehl.
  *CI: the browser accessibility test is required and fails on "serious" findings, too.*

## CHANGELOG: Behoben
- **nginx-Vorlage: klassisches Backend blieb leer** (2026-12-23; `nginx.conf.dist`, `.htaccess.dist`): Ext JS und TinyMCE unter `engine/Library/` waren gesperrt. Kategorien mit Namen wie `/tools/` oder `/docs/` sind ebenfalls wieder erreichbar, auch unter Apache.
  *nginx template: the classic backend could not load Ext JS and TinyMCE; categories named like a directory of the repository work again.*
- **Systemprüfung und Installer** (2026-12-23; `engine/Shopware/Components/Check/Data/System.xml`, `recovery/install/src/Requirements.php`): Die Erweiterungen `ctype`, `dom`, `filter`, `tokenizer` und `zlib` werden geprüft. Der Installer meldet unbegrenzten Speicher (`memory_limit = -1`), `post_max_size = 0` und ausgeschaltete Einstellungen ohne Wert nicht mehr als Mangel.
  *Requirements: five more extensions are checked; the installer accepts unlimited values.*
- **SEO-Index: Fehlerseite bei gleichzeitigen Aufrufen** (2026-12-23; `engine/Shopware/Plugins/Default/Core/RebuildIndex/Components/SeoIndex.php`): Erneuerten zwei Besucher den Index im selben Moment, erhielt einer davon eine Fehlerseite.
  *SEO index: two requests at the same time no longer end with an error page.*
- **Barrierefreiheit der Banner in Einkaufswelten** (2026-12-23; `themes/Frontend/Bare/widgets/emotion/components/component_banner.tpl`, `engine/Shopware/Bundle/EmotionBundle/ComponentHandler/BannerComponentHandler.php`, neu `snippets/widgets/emotion/components/component_banner.ini`): Verlinkte Bereiche ohne Titel nennen Screenreadern den Artikel, sonst einen allgemeinen Text (Textbaustein `BannerLinkName`). **Für Plugins:** Bereiche mit Artikel enthalten zusätzlich `productName`.
  *Banners in shopping worlds: linked areas without a title have a name for screen readers (product name or a general text).*
- **Barrierefreiheit im neuen Backend (Vorschau)** (2026-12-23; `admin-app/src/features/reports/ReportPanel.vue`, `admin-app/src/features/search-settings/components/FacetPreview.vue`): Die Kennzahlen der Auswertungen sind für Screenreader richtig gegliedert, lange Listen in der Filter-Vorschau lassen sich mit der Tastatur blättern.
  *New backend: key figures of the reports are structured correctly for screen readers; long lists in the filter preview scroll with the keyboard.*

## FEATURELISTE: Entwicklung und CI
| Wöchentlicher Test gegen MariaDB 10.6, Apache-Regeln und nginx-Vorlage in der CI geprüft, Browsertest von Storefront und neuem Backend als Pflicht (auch „serious“) | umgesetzt | Entwicklung | 2026-12-23 | [CI-Workflow](docs/handbuch/STICHPUNKTE.md#ci-workflow) |

## HANDBUCH: Betreiberinnen und Betreiber
### Umstiegs-Check
- Seit 23.12.2026: Datenbank OK bei MySQL 8.0 und 8.4 sowie MariaDB 10.6 und 10.11 (die Versionen der automatischen Tests); bei älteren als der empfohlenen Version (MySQL 8.4, MariaDB 10.11) mit Hinweis auf die Empfehlung. Zusätzlich geprüfte Erweiterung: `tokenizer`. Die Angaben oben sind damit überholt.

### Cronjobs
- Reihenfolge (seit 23.12.2026): Ein Aufruf startet zuerst den Cronjob, der am längsten wartet. Endet einer mit einem Fehler, endet der Aufruf; die übrigen folgen beim nächsten. Ein Cronjob, der immer scheitert oder lange läuft, hält die anderen deshalb höchstens auf, aber nicht mehr dauerhaft ab. Je Aufruf läuft jeder Cronjob einmal.
- Ein Cronjob, der arbeitet oder abgebrochen ist, wird von weiteren Aufrufen übersprungen. Bei einem Aufruf je Minute stört deshalb auch ein langer Lauf nicht.

### Installer: Systemvoraussetzungen
- Installer, Systeminfo und Systemprüfung lesen dieselbe Liste (`engine/Shopware/Components/Check/Data/System.xml`). Nicht erfüllte Punkte sind Warnungen; nur Dateirechte und die Datenbankversion halten die Installation an.

## HANDBUCH: Entwicklung und Betrieb
### CI-Workflow
- Seit 23.12.2026: Der Job „Barrierefreiheit Storefront und Backend (axe-core)“ gehört zu „CI-Ergebnis“ und schlägt bei „critical“ und „serious“ fehl. Der Job „Webserver-Vorlagen (Apache, nginx)“ prüft auch die `.htaccess`-Dateien (`check-apache-config.sh`; gemeinsamer Dateibaum: `webserver-testtree.sh`; lokal ausführbar, braucht `apache2` und `php-cgi` oder PHP-FPM).
- Workflow „Mindestversion der Datenbank“ (`database-minimum.yml`): dienstags und von Hand, PHP 8.3 mit MariaDB 10.6; dazu bei Pull Requests, die den Workflow oder `System.xml` ändern. Keine Pflichtprüfung. Ändert sich eine getestete Datenbankversion, auch `TESTED_MYSQL`/`TESTED_MARIADB` im Umstiegs-Check anpassen (ein Unit-Test vergleicht sie).
- Neue Erweiterungen von PHP, die Composer verlangt, in `System.xml`, in `requiredExtensions()` des Umstiegs-Checks und in `docs/SYSTEMANFORDERUNGEN.md` eintragen; `RequirementsTest` und `UmstiegsCheckTest` prüfen das.

### Barrierefreiheitstest der Storefront
- Seit 23.12.2026 Stufe 2: Teil von „CI-Ergebnis“, Schwelle „critical“ und „serious“ (Standard von `A11Y_FAIL_ON`). Die Angaben zur Schwelle oben sind damit überholt.

### Webserver-Vorlage und Selbsttest
- Stand 23.12.2026: Die `.htaccess` sperrt Quelltext, Werkzeuge, Bibliotheken, versteckte Dateien, Kopien, `files/update/` und Archive im Hauptverzeichnis; die Regeln betreffen nur vorhandene Dateien, eine Kategorie `/tools/` bleibt erreichbar. Kein PHP in `media/`, `files/` und `web/`. In nginx antwortet für `build/`, `docs/`, `snippets/`, `tests/` und `tools/` immer der Shop. Aus `engine/Library/` sind nur `ExtJs` und `TinyMce` abrufbar.
- Der Selbsttest ruft zusätzlich `vendor/composer/installed.json` ab.
