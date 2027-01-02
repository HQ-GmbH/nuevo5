# Systemanforderungen

*English version: [SYSTEMANFORDERUNGEN.en.md](./SYSTEMANFORDERUNGEN.en.md)*

Stand: 23.12.2026 (Datenbank ab MySQL 8.0 oder MariaDB 10.6, empfohlen MySQL 8.4 oder MariaDB 10.11). nuevo5 ist eine Entwicklungs- und Testversion, eine stabile Version gibt es noch nicht; die Angaben gelten für den aktuellen Stand von `main` und können sich bis zur ersten stabilen Version ändern.

Maßgeblich sind die Systemprüfung in [`engine/Shopware/Components/Check/Data/System.xml`](../engine/Shopware/Components/Check/Data/System.xml) (Installer, Updater, Systeminfo im Backend) und die Plattform-Angaben in [`composer.json`](../composer.json). Diese Seite fasst sie zusammen. Bei jeder Änderung an einer der beiden Dateien wird sie im selben Pull Request angepasst (siehe `docs/RELEASE-CHECKLISTE.md`).

## PHP

| Anforderung | Wert |
|---|---|
| PHP-Version | 8.3, 8.4 oder 8.5 (empfohlen: 8.4); PHP 7.4 bis 8.2 werden nicht unterstützt |
| Erweiterungen | `ctype`, `curl` (ab 7.0.0), `date`, `dom`, `fileinfo`, `filter`, `ftp`, `gd` (ab 2.0.0, mit JPEG- und FreeType-Unterstützung), `hash`, `iconv`, `intl`, `json`, `libxml` (ab 2.6.26), `mbstring`, `openssl`, `pdo`, `pdo_mysql`, `session`, `simplexml`, `tokenizer`, `xml`, `xmlreader`, `xmlwriter` (seit 20.12.2026 für den Artikel-Import und -Export mit PhpSpreadsheet), `zip`, `zlib` |
| Empfohlen | `sodium` (prüft die Signatur von Updates; ohne diese Erweiterung lassen sich Updates nur von Hand einspielen, siehe [`backend/software-updates.md`](./backend/software-updates.md)) |
| `memory_limit` | mindestens 256M |
| `max_execution_time` | mindestens 30 Sekunden |
| `upload_max_filesize` / `post_max_size` | mindestens 6M / 8M |
| Weitere Einstellungen | `allow_url_fopen` und `file_uploads` an; `ini_set`, `parse_ini_file`, `curl_exec` und `curl_multi_exec` nicht gesperrt; `session.auto_start` aus |

## Datenbank

| Server | Mindestens | Empfohlen |
|---|---|---|
| MySQL | 8.0 (seit 21.12.2026, vorher 5.7.0) | **8.4** |
| MariaDB | 10.6 (seit 21.12.2026, vorher 10.4.3) | **10.11** |

**Warum neuer?** Die Mindestversionen bekommen von ihren Herstellern keine Sicherheitsupdates mehr. Die Angaben stehen mit ihrem Stand in [`SupportEnd.php`](../engine/Nuevo5/AdminApi/SystemInfo/SupportEnd.php) (22.12.2026); die Systemprüfung im neuen Backend wertet sie aus:

| Version | Sicherheitsupdates des Herstellers bis |
|---|---|
| MySQL 8.0 | 30.04.2026 |
| MySQL 8.4 | 30.04.2029 |
| MariaDB 10.6 | 06.07.2026 |
| MariaDB 10.11 | 16.02.2028 |

Hoster und Linux-Distributionen liefern Updates zum Teil länger; frage dort nach. Ein bestehender Shop läuft auf den Mindestversionen weiter.

Auf einem älteren Server bricht der Installer beim Schritt „Datenbank verbinden“ ab und der Updater, bevor er die Datenbank ändert, jeweils mit einer Meldung, die die gefundene und die nötige Version nennt. Das gilt im Browser und auf der Konsole. Die Systeminfo im Backend und der Umstiegs-Check melden die Version ebenfalls. Manche MariaDB-Server stellen ihrer Version `5.5.5-` voran (z. B. `5.5.5-10.6.12-MariaDB`); die Prüfungen werten dann die eigentliche Version aus (hier 10.6.12).

Nach einem Abbruch des Updaters bleibt der Shop im Wartungsmodus. Aktualisiere den Datenbank-Server und rufe den Updater erneut auf. Soll stattdessen der bisherige Stand weiterlaufen: Wurde das Update im Backend gestartet, genügt es, `files/update/update.json` zu löschen, denn die Shop-Dateien sind noch nicht ersetzt. Hast Du die Dateien selbst kopiert, geht es nur mit der Sicherung zurück ([Anleitung zum Umstieg](./handbuch/umstieg-von-shopware-5.md)).

**Uhrzeit** (seit 02.01.2027): Der Shop gibt seinen Datenbank-Verbindungen die Zeitzone von PHP (`phpsettings` > `date.timezone` in der `config.php`, sonst `Europe/Berlin`). Der Datenbank-Server darf also in Weltzeit laufen. Empfohlen sind geladene Zeitzonentabellen (`mysql_tzinfo_to_sql`, bei MariaDB `mariadb-tzinfo-to-sql`): Ohne sie und mit anderer Zeitzone des Servers verwendet der Shop den aktuellen Abstand zur Weltzeit. Eine Verbindung, die während der Zeitumstellung offen ist, rechnet dann bis zu ihrem Ende mit dem alten. Bei anweisungsbasierter Replikation (`binlog_format` `STATEMENT` oder `MIXED`) braucht auch das Replikat die Zeitzonentabellen. Eigene Vorgabe: `'db' => ['timezone' => '…']`.

Doctrine DBAL 4.6 kennzeichnet MySQL vor 8.4 und MariaDB vor 10.11 als veraltet; mit DBAL 5 entfällt ihre Unterstützung. Auch deshalb gilt für neue Installationen die Empfehlung oben. Details für Plugin-Hersteller: [`docs/handbuch/STICHPUNKTE.md`](./handbuch/STICHPUNKTE.md), Abschnitt DBAL 4.

## Browser

Die Skripte der Storefront brauchen einen Browser mit ES2015, `<picture>` und `srcset`. Das können die aktuellen Fassungen von Chrome, Edge, Firefox und Safari; die automatischen Prüfungen laufen nur in Chrome. Internet Explorer wird nicht unterstützt. Die Hilfsskripte für ältere Browser (picturefill, `CustomEvent`, `Symbol`) lädt der Shop seit dem 25.12.2026 nicht mehr.

## Webserver

Apache 2.4 mit `mod_rewrite`, `mod_alias` und `AllowOverride All` (Regeln in den mitgelieferten `.htaccess`-Dateien) oder nginx mit der Vorlage `nginx.conf.dist`. Andere Webserver sind möglich, wenn sie die Umschreibregeln und Sperren abbilden; nuevo5 prüft sie nicht.

**Apache:** Die `.htaccess` sperrt neben Konfiguration und Vorlagen auch Quelltext, Bibliotheken und Werkzeuge (`admin-app/`, `vendor/`, `bin/`, `_sql/`, `docs/`, `sbom/`, `tools/` usw.), versteckte Dateien (`.git/`, `.env` usw., außer `.well-known/`), vergessene Kopien (`config.php.bak`, `~`, `.old` usw.) und im Hauptverzeichnis Archive und Datenbank-Dumps (`.zip`, `.gz`, `.sql` usw.). PHP-Dateien des Shops, des Installers und des Updaters sind bis auf die Einstiegspunkte gesperrt, ebenso `update-assets/` und `.md`-Dateien unter `custom/`; eigene PHP-Dateien von Plugins führt Apache weiter aus. In `media/`, `files/` und `web/` wird kein PHP ausgeführt. Die CI prüft das mit Apache 2.4 für eine Installation im Hauptverzeichnis und in einem Unterverzeichnis (`.github/scripts/check-apache-config.sh`). Soll eine Datei aus dem Hauptverzeichnis doch abrufbar sein, lege sie unter `files/downloads/` ab.

**Komprimierung:** Beide Vorlagen liefern Textdateien mit gzip aus, die `.htaccess` mit Brotli, wenn Apache `mod_brotli`, `mod_filter` und `mod_setenvif` hat. Ohne diese Module läuft der Shop ebenso, nur unkomprimiert. Einrichtung, Messwerte und Prüfung mit curl: [`handbuch/komprimierung.md`](./handbuch/komprimierung.md).

**Sicherheitsheader:** Beide Vorlagen senden `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff` und `Referrer-Policy: strict-origin-when-cross-origin`, auch bei Fehlerseiten. Sendet eine Seite des Shops einen davon selbst, gilt ihr Wert.

**Vorlage für nginx:** [`nginx.conf.dist`](../nginx.conf.dist) enthält einen vollständigen `server`-Block für nginx mit PHP-FPM. Er bildet die Umschreibregeln und Sperren der `.htaccess`-Dateien ab, unter anderem:

- `/admin-app/` (Quelltext des neuen Backends), `var/`, `files/documents/`, `files/backup/`, `files/update/`, `update-assets/`, `media/temp/`, `vendor/`, `_sql/`, `sbom/`: Antwort 404. Aus `engine/Library/` sind nur Ext JS und TinyMCE abrufbar, die das klassische Backend braucht.
- `build/`, `docs/`, `snippets/`, `tests/`, `tools/`: Statt der Dateien antwortet der Shop, damit eine Kategorie ebenso heißen kann.
- Vergessene Kopien (`.bak`, `.old`, `~` usw.) und Archive im Hauptverzeichnis: Antwort 404.
- Versteckte Dateien (`.env`, `.git/` usw., außer `.well-known/`), Konfigurations-, Template- und Quelldateien (`.tpl`, `.yml`, `.ini`, `.xml` unter `engine/` und `custom/`, `composer.json` usw.) und Source-Maps (`.map`): Antwort 404.
- PHP wird nur über `shopware.php` und die Einstiegspunkte von Installer und Updater ausgeführt.

Die Vorlage beginnt mit drei `map`-Blöcken für die Sicherheitsheader. Sie stehen außerhalb des `server`-Blocks und gehören mit in Deine Konfiguration.

Vor dem Einsatz die mit `ANPASSEN` markierten Stellen anpassen (Port, `server_name`, `root`, PHP-FPM-Socket) und TLS ergänzen. Die CI startet die Vorlage bei jeder Änderung mit nginx 1.24 und PHP (FastCGI) und prüft rund 100 Pfade auf die erwartete Antwort (`.github/scripts/check-nginx-config.sh`). Liegt der Shop in einem Unterverzeichnis, die Pfade entsprechend anpassen; diese Variante prüft die CI nicht. Die Vorlage steht unter MIT-0 (`LICENSES/MIT-0.txt`).

Die Pfade `/admin/` und `/admin-api/` (bzw. die eigenen Pfade aus `config.php`) brauchen keine eigene Regel: Sie laufen wie alle anderen Anfragen über `shopware.php`, die gebauten Dateien unter `web/admin/` liefert der Webserver direkt aus.

**Selbsttest:** Unter *Einstellungen > Systeminfo* zeigt die Gruppe „Webserver“, ob `/admin-app/`, `var/`, `files/documents/`, `.git/`, `.env`, `vendor/`, PHP-Dateien des Shops und des Updaters, `update-assets/` und die Beschreibungen von Plugins von außen gesperrt sind. Der Shop ruft dazu seine eigene Adresse (Hauptshop, ohne Proxy-Umgehung) auf und legt für `var/`, `files/documents/` und, falls vorhanden, `update-assets/` kurz eine Prüfdatei an, die danach wieder gelöscht wird. Ein Pfad gilt nur dann als erreichbar, wenn der Inhalt tatsächlich ausgeliefert wird. Kann der Shop sich selbst nicht erreichen (z. B. Firewall, interner DNS), steht der Status auf „nicht geprüft“. Dasselbe gilt, wenn der Shop hinter einem Passwortschutz liegt (HTTP 401): Dann lässt sich die Sperre nicht beurteilen; prüfe erneut, sobald der Schutz entfernt ist. Dieselbe Prüfung auf der Konsole: `bin/console nuevo5:webserver:check` (Rückgabewert 1, wenn ein Pfad erreichbar ist, 2, wenn nicht geprüft werden konnte; ein Passwortschutz vor dem Shop zählt nicht als Fehler). Der Selbsttest warnt außerdem, wenn in den Theme-Einstellungen Source-Maps für den Theme-Compiler eingeschaltet sind.

## Schlüssel für gespeicherte Kennwörter

nuevo5 verschlüsselt Kennwörter in der Datenbank. Der Schlüssel liegt in `config_secrets.php` neben der `config.php`; das Verzeichnis muss dafür bei Installation und Update beschreibbar sein. Alternativ steht er in der `config.php` (`nuevo5_secrets`), nötig bei schreibgeschützter Konfiguration und in Containern. Mehrere Webserver brauchen denselben Schlüssel. Sicherung und Umzug: [`handbuch/gespeicherte-kennwoerter.md`](./handbuch/gespeicherte-kennwoerter.md).

## Optional: Varnish

Für Shops mit vielen gleichzeitigen Besuchern kann Varnish 7 fertige Seiten ausliefern (getestet mit 7.1.1, 6.0 LTS ungetestet). Vorlage [`varnish.vcl.dist`](../varnish.vcl.dist), Anleitung [`handbuch/varnish.md`](./handbuch/varnish.md).

## Optional: Suchserver

Empfohlen ist **OpenSearch 3** (geprüft mit 3.10.1). Elasticsearch 7 funktioniert weiter, bekommt aber keine Sicherheitsupdates mehr. Andere Versionen sind nicht geprüft oder nicht unterstützt. Der Suchserver braucht mindestens 1 GB eigenen Arbeitsspeicher und darf nie aus dem Internet erreichbar sein. Einrichtung: [`docs/backend/search-server.md`](./backend/search-server.md). Die CI prüft Suche und Artikellisten einmal in der Woche mit OpenSearch 3.10.1.

## nginx: `var/` sperren

Unter `var/` liegen Daten, die nie über das Web abrufbar sein dürfen, z. B. die Arbeitsverzeichnisse der Plugin-Migration mit hochgeladenem Fremdcode (`var/plugin-migration/`, nur wenn sie eingeschaltet ist; [`docs/handbuch/plugin-anpassen.md`](./handbuch/plugin-anpassen.md)). Unter Apache sperrt das `var/.htaccess`. Bei nginx sperrt es die Vorlage `nginx.conf.dist` (Abschnitt „Webserver“); wer eine eigene Konfiguration nutzt, übernimmt daraus mindestens:

```nginx
location ^~ /var/ {
    return 404;
}
```

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

Danach den Selbsttest in der Systeminfo aufrufen oder prüfen, dass zum Beispiel `https://shop.example/var/plugin-migration/jobs/` mit 404 antwortet. Alternativ das Arbeitsverzeichnis der Plugin-Migration außerhalb des Web-Verzeichnisses ablegen (`'plugin_migration' => ['directory' => …]` in `config.php`).

## Was getestet wird

- **Automatisch:** Testsuite und Referenz-Testset laufen in der CI mit PHP 8.3, 8.4 und 8.5 gegen **MySQL 8.0**. Die Testsuite läuft zusätzlich mit PHP 8.4 gegen **MySQL 8.4** und **MariaDB 10.11** (seit 21.12.2026; die Versionen, die Doctrine DBAL 4.6 nicht als veraltet kennzeichnet). Einmal in der Woche läuft sie mit PHP 8.3 gegen die Mindestversion **MariaDB 10.6** (seit 23.12.2026, Workflow „Mindestversion der Datenbank“).
- **Automatisch im Browser:** Storefront und alle Seiten des neuen Backends, mit axe-core nach WCAG 2.1 A und AA; Pflicht für jede Änderung seit 23.12.2026.
- **Persönlich:** Code-Änderungen prüfen wir vor dem Merge zusätzlich von Hand in Testshops mit PHP 8.3, 8.4 und 8.5 auf **Apache 2.4** und **MariaDB 10.11**, jeweils mit Demodaten. Das Update wird mit dem Updater eingespielt; danach prüfen wir Storefront und Backend.

Andere Datenbankversionen, andere Webserver und Elasticsearch sind nicht geprüft; mit OpenSearch 3 laufen einmal in der Woche die Tests von Suche und Artikellisten, mehr prüfen wir von Hand; die Regeln für Apache und die nginx-Vorlage prüft die CI nur auf die Antworten der Pfade (siehe „Webserver“), nicht mit einem vollständigen Shop. Grenzen der Tests: siehe [`README.md`](../README.md).

## Umstieg von Shopware 5

Ob ein bestehender Shop die Anforderungen erfüllt, prüft der Umstiegs-Check [`tools/umstiegs-check/nuevo5-umstiegs-check.php`](../tools/umstiegs-check/nuevo5-umstiegs-check.php) nur lesend. Die Schritte stehen in [`docs/handbuch/umstieg-von-shopware-5.md`](./handbuch/umstieg-von-shopware-5.md).
