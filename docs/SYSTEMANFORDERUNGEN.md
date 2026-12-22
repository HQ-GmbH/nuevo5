# Systemanforderungen

Stand: 21.12.2026 (Datenbank ab MySQL 8.0 oder MariaDB 10.6). nuevo5 ist eine Entwicklungs- und Testversion ohne Release; die Angaben gelten für den aktuellen Stand von `main` und können sich bis zum ersten Release ändern.

Maßgeblich sind die Systemprüfung in [`engine/Shopware/Components/Check/Data/System.xml`](../engine/Shopware/Components/Check/Data/System.xml) (Installer, Updater, Systeminfo im Backend) und die Plattform-Angaben in [`composer.json`](../composer.json). Diese Seite fasst sie zusammen. Bei jeder Änderung an einer der beiden Dateien wird sie im selben Pull Request angepasst (siehe `docs/RELEASE-CHECKLISTE.md`).

*English summary: nuevo5 requires PHP 8.3 to 8.5 (recommended 8.4), MySQL 8.0 or later or MariaDB 10.6 or later (installer and updater stop on older servers), the PHP extensions listed below and at least 256 MB `memory_limit`. Automated tests run with PHP 8.3, 8.4 and 8.5 against MySQL 8.0, and with PHP 8.4 against MySQL 8.4 and MariaDB 10.11; in addition, code changes are tested by hand before merging in test shops with PHP 8.3, 8.4 and 8.5 on Apache 2.4 and MariaDB 10.11. Authoritative sources are `System.xml` and `composer.json`; this page is updated in the same pull request whenever they change.*

## PHP

| Anforderung | Wert |
|---|---|
| PHP-Version | 8.3, 8.4 oder 8.5 (empfohlen: 8.4); PHP 7.4 bis 8.2 werden nicht unterstützt |
| Erweiterungen | `ctype`, `curl` (ab 7.0.0), `date`, `dom`, `fileinfo`, `filter`, `ftp`, `gd` (ab 2.0.0, mit JPEG- und FreeType-Unterstützung), `hash`, `iconv`, `intl`, `json`, `libxml` (ab 2.6.26), `mbstring`, `openssl`, `pdo`, `pdo_mysql`, `session`, `simplexml`, `xml`, `xmlreader`, `xmlwriter` (seit 20.12.2026 für den Artikel-Import und -Export mit PhpSpreadsheet), `zip`, `zlib` |
| Empfohlen | `sodium` (prüft die Signatur von Updates; ohne diese Erweiterung lassen sich Updates nur von Hand einspielen, siehe [`backend/software-updates.md`](./backend/software-updates.md)) |
| `memory_limit` | mindestens 256M |
| `max_execution_time` | mindestens 30 Sekunden |
| `upload_max_filesize` / `post_max_size` | mindestens 6M / 8M |
| Weitere Einstellungen | `allow_url_fopen` und `file_uploads` an; `ini_set`, `parse_ini_file`, `curl_exec` und `curl_multi_exec` nicht gesperrt; `session.auto_start` aus |

## Datenbank

| Anforderung | Wert |
|---|---|
| MySQL | ab 8.0 (seit 21.12.2026, vorher 5.7.0) |
| MariaDB | ab 10.6 (seit 21.12.2026, vorher 10.4.3) |

Auf einem älteren Server bricht der Installer beim Schritt „Datenbank Konfiguration“ ab und der Updater, bevor er die Datenbank ändert, jeweils mit einer Meldung, die die gefundene und die nötige Version nennt. Das gilt im Browser und auf der Konsole. Die Systeminfo im Backend und der Umstiegs-Check melden die Version ebenfalls. Manche MariaDB-Server stellen ihrer Version `5.5.5-` voran (z. B. `5.5.5-10.6.12-MariaDB`); die Prüfungen werten dann die eigentliche Version aus (hier 10.6.12).

Nach einem Abbruch des Updaters bleibt der Shop im Wartungsmodus. Aktualisiere den Datenbank-Server und rufe den Updater erneut auf. Soll stattdessen der bisherige Stand weiterlaufen: Wurde das Update im Backend gestartet, genügt es, `files/update/update.json` zu löschen, denn die Shop-Dateien sind noch nicht ersetzt. Hast Du die Dateien selbst kopiert, geht es nur mit der Sicherung zurück ([Anleitung zum Umstieg](./handbuch/umstieg-von-shopware-5.md)).

Doctrine DBAL 4.6 kennzeichnet MySQL vor 8.4 und MariaDB vor 10.11 als veraltet; mit DBAL 5 entfällt ihre Unterstützung. Für neue Installationen sind deshalb neuere Versionen sinnvoll. Details für Plugin-Hersteller: [`docs/handbuch/STICHPUNKTE.md`](./handbuch/STICHPUNKTE.md), Abschnitt DBAL 4.

## Webserver

Apache mit `mod_rewrite` (Regeln in der mitgelieferten `.htaccess`). Andere Webserver sind möglich, wenn sie die Umschreibregeln abbilden; nuevo5 prüft sie nicht.

**Vorlage für nginx:** [`nginx.conf.dist`](../nginx.conf.dist) enthält einen vollständigen `server`-Block für nginx mit PHP-FPM. Er bildet die Umschreibregeln und Sperren der `.htaccess`-Dateien ab, unter anderem:

- `/admin-app/` (Quelltext des neuen Backends), `var/`, `files/documents/`, `files/backup/`, `files/update/`, `media/temp/`, `vendor/`, Entwicklungs- und Build-Verzeichnisse: Antwort 404.
- Versteckte Dateien (`.env`, `.git/` usw., außer `.well-known/`), Konfigurations-, Template- und Quelldateien (`.tpl`, `.yml`, `.ini`, `.xml` unter `engine/` und `custom/`, `composer.json` usw.) und Source-Maps (`.map`): Antwort 404.
- PHP wird nur über `shopware.php` und die Einstiegspunkte von Installer und Updater ausgeführt.

Vor dem Einsatz die mit `ANPASSEN` markierten Stellen anpassen (Port, `server_name`, `root`, PHP-FPM-Socket) und TLS ergänzen. Die CI startet die Vorlage bei jeder Änderung mit nginx 1.24 und PHP (FastCGI) und prüft rund 80 Pfade auf die erwartete Antwort (`.github/scripts/check-nginx-config.sh`). Liegt der Shop in einem Unterverzeichnis, die Pfade entsprechend anpassen; diese Variante prüft die CI nicht. Die Vorlage steht unter MIT-0 (`LICENSES/MIT-0.txt`).

Die Pfade `/admin/` und `/admin-api/` (bzw. die eigenen Pfade aus `config.php`) brauchen keine eigene Regel: Sie laufen wie alle anderen Anfragen über `shopware.php`, die gebauten Dateien unter `web/admin/` liefert der Webserver direkt aus.

**Selbsttest:** Unter *Einstellungen > Systeminfo* zeigt die Gruppe „Webserver“, ob `/admin-app/`, `var/`, `files/documents/`, `.git/` und `.env` von außen gesperrt sind. Der Shop ruft dazu seine eigene Adresse (Hauptshop, ohne Proxy-Umgehung) auf und legt für `var/` und `files/documents/` kurz eine Prüfdatei an, die danach wieder gelöscht wird. Ein Pfad gilt nur dann als erreichbar, wenn der Inhalt tatsächlich ausgeliefert wird. Kann der Shop sich selbst nicht erreichen (z. B. Firewall, interner DNS), steht der Status auf „nicht geprüft“. Dasselbe gilt, wenn der Shop hinter einem Passwortschutz liegt (HTTP 401): Dann lässt sich die Sperre nicht beurteilen; prüfen Sie erneut, sobald der Schutz entfernt ist. Dieselbe Prüfung auf der Konsole: `bin/console nuevo5:webserver:check` (Rückgabewert 1, wenn ein Pfad erreichbar ist, 2, wenn nicht geprüft werden konnte; ein Passwortschutz vor dem Shop zählt nicht als Fehler). Der Selbsttest warnt außerdem, wenn in den Theme-Einstellungen Source-Maps für den Theme-Compiler eingeschaltet sind.

## Optional: Suchserver

Empfohlen ist **OpenSearch 3** (geprüft mit 3.10.1). Elasticsearch 7 funktioniert weiter, bekommt aber keine Sicherheitsupdates mehr. Andere Versionen sind nicht geprüft oder nicht unterstützt. Der Suchserver braucht mindestens 1 GB eigenen Arbeitsspeicher und darf nie aus dem Internet erreichbar sein. Einrichtung: [`docs/backend/search-server.md`](./backend/search-server.md). In der CI läuft kein Suchserver.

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

- **Automatisch:** Testsuite und Referenz-Testset laufen in der CI mit PHP 8.3, 8.4 und 8.5 gegen **MySQL 8.0**. Die Testsuite läuft zusätzlich mit PHP 8.4 gegen **MySQL 8.4** und **MariaDB 10.11** (seit 21.12.2026; die Versionen, die Doctrine DBAL 4.6 nicht als veraltet kennzeichnet).
- **Persönlich:** Code-Änderungen prüfen wir vor dem Merge zusätzlich von Hand in Testshops mit PHP 8.3, 8.4 und 8.5 auf **Apache 2.4** und **MariaDB 10.11**, jeweils mit Demodaten. Das Update wird mit dem Updater eingespielt; danach prüfen wir Storefront und Backend.

Andere Datenbankversionen, darunter die Mindestversion MariaDB 10.6, andere Webserver und Elasticsearch sind nicht geprüft; OpenSearch 3 prüfen wir von Hand; die nginx-Vorlage prüft die CI nur auf die Antworten der Pfade (siehe „Webserver“), nicht mit einem vollständigen Shop. Grenzen der Tests: siehe [`README.md`](../README.md).

## Umstieg von Shopware 5

Ob ein bestehender Shop die Anforderungen erfüllt, prüft der Umstiegs-Check [`tools/umstiegs-check/nuevo5-umstiegs-check.php`](../tools/umstiegs-check/nuevo5-umstiegs-check.php) nur lesend. Die Schritte stehen in [`docs/handbuch/umstieg-von-shopware-5.md`](./handbuch/umstieg-von-shopware-5.md).
