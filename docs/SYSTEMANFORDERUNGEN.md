# Systemanforderungen

Stand: 20.12.2026 (Erweiterungen `xmlreader` und `xmlwriter`). nuevo5 ist eine Entwicklungs- und Testversion ohne Release; die Angaben gelten für den aktuellen Stand von `main` und können sich bis zum ersten Release ändern.

Maßgeblich sind die Systemprüfung in [`engine/Shopware/Components/Check/Data/System.xml`](../engine/Shopware/Components/Check/Data/System.xml) (Web-Installer, Systeminfo im Backend) und die Plattform-Angaben in [`composer.json`](../composer.json). Diese Seite fasst sie zusammen. Bei jeder Änderung an einer der beiden Dateien wird sie im selben Pull Request angepasst (siehe `docs/RELEASE-CHECKLISTE.md`).

*English summary: nuevo5 requires PHP 8.3 to 8.5 (recommended 8.4), MySQL 5.7.0 or later or MariaDB 10.4.3 or later, the PHP extensions listed below and at least 256 MB `memory_limit`. Automated tests run with PHP 8.3, 8.4 and 8.5 against MySQL 8.0, and with PHP 8.4 against MySQL 8.4 and MariaDB 10.11; in addition, code changes are tested by hand before merging in test shops with PHP 8.3, 8.4 and 8.5 on Apache 2.4 and MariaDB 10.11. Authoritative sources are `System.xml` and `composer.json`; this page is updated in the same pull request whenever they change.*

## PHP

| Anforderung | Wert |
|---|---|
| PHP-Version | 8.3, 8.4 oder 8.5 (empfohlen: 8.4); PHP 7.4 bis 8.2 werden nicht unterstützt |
| Erweiterungen | `ctype`, `curl` (ab 7.0.0), `date`, `dom`, `fileinfo`, `filter`, `ftp`, `gd` (ab 2.0.0, mit JPEG- und FreeType-Unterstützung), `hash`, `iconv`, `intl`, `json`, `libxml` (ab 2.6.26), `mbstring`, `openssl`, `pdo`, `pdo_mysql`, `session`, `simplexml`, `xml`, `xmlreader`, `xmlwriter` (seit 20.12.2026 für den Artikel-Import und -Export mit PhpSpreadsheet), `zip`, `zlib` |
| `memory_limit` | mindestens 256M |
| `max_execution_time` | mindestens 30 Sekunden |
| `upload_max_filesize` / `post_max_size` | mindestens 6M / 8M |
| Weitere Einstellungen | `allow_url_fopen` und `file_uploads` an; `ini_set`, `parse_ini_file`, `curl_exec` und `curl_multi_exec` nicht gesperrt; `session.auto_start` aus |

## Datenbank

| Anforderung | Wert |
|---|---|
| MySQL | ab 5.7.0 |
| MariaDB | ab 10.4.3 (seit 14.12.2026, vorher 10.1.0; Grund: Doctrine DBAL 4) |

Doctrine DBAL 4.6 kennzeichnet MySQL 5.7 bis 8.3 und MariaDB vor 10.11 als veraltet; mit DBAL 5 entfällt ihre Unterstützung. Für neue Installationen sind deshalb neuere Versionen sinnvoll. Details für Plugin-Hersteller: [`docs/handbuch/STICHPUNKTE.md`](./handbuch/STICHPUNKTE.md), Abschnitt DBAL 4.

## Webserver

Apache mit `mod_rewrite` (Regeln in der mitgelieferten `.htaccess`). Andere Webserver sind möglich, wenn sie die Umschreibregeln abbilden; nuevo5 prüft sie nicht.

**nginx und das neue Backend:** Die `.htaccess` sperrt den Quelltext des neuen Backends unter `/admin-app/` (Antwort 404). Bei nginx muss diese Sperre in die Server-Konfiguration, zusätzlich zu den Sperren, die die `.htaccess` sonst vornimmt. Beispiel für eine Installation im Wurzelverzeichnis der Domain (bei einem Unterverzeichnis den Pfad davor setzen), nicht von uns getestet:

```nginx
location ^~ /admin-app {
    return 404;
}
```

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

Die Pfade `/admin/` und `/admin-api/` (bzw. die eigenen Pfade aus `config.php`) brauchen keine eigene Regel: Sie laufen wie alle anderen Anfragen über `shopware.php`, die gebauten Dateien unter `web/admin/` liefert der Webserver direkt aus.

## Optional: Suche mit Elasticsearch

Der Kern nutzt den PHP-Client `elasticsearch/elasticsearch` in Version 7. Die Elasticsearch-Anbindung ist unter dem aktuellen Stand nicht in der CI geprüft.

## nginx: `var/` sperren

Unter `var/` liegen Daten, die nie über das Web abrufbar sein dürfen, z. B. die Arbeitsverzeichnisse der Plugin-Migration mit hochgeladenem Fremdcode (`var/plugin-migration/`, nur wenn sie eingeschaltet ist; [`docs/handbuch/plugin-anpassen.md`](./handbuch/plugin-anpassen.md)). Unter Apache sperren das die mitgelieferten `.htaccess`-Dateien. Bei nginx muss die Server-Konfiguration es tun, falls sie `var/` nicht bereits sperrt. Beispiel für eine Installation im Wurzelverzeichnis der Domain (bei einem Unterverzeichnis den Pfad davor setzen), nicht von uns getestet:

```nginx
location ^~ /var/ {
    return 404;
}
```

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

Danach prüfen, dass zum Beispiel `https://shop.example/var/plugin-migration/jobs/` mit 404 antwortet. Alternativ das Arbeitsverzeichnis der Plugin-Migration außerhalb des Web-Verzeichnisses ablegen (`'plugin_migration' => ['directory' => …]` in `config.php`).

## Was getestet wird

- **Automatisch:** Testsuite und Referenz-Testset laufen in der CI mit PHP 8.3, 8.4 und 8.5 gegen **MySQL 8.0**. Die Testsuite läuft zusätzlich mit PHP 8.4 gegen **MySQL 8.4** und **MariaDB 10.11** (seit 21.12.2026; die Versionen, die Doctrine DBAL 4.6 nicht als veraltet kennzeichnet).
- **Persönlich:** Code-Änderungen prüfen wir vor dem Merge zusätzlich von Hand in Testshops mit PHP 8.3, 8.4 und 8.5 auf **Apache 2.4** und **MariaDB 10.11**, jeweils mit Demodaten. Das Update wird mit dem Updater eingespielt; danach prüfen wir Storefront und Backend.

Andere Datenbankversionen, andere Webserver und Elasticsearch sind nicht geprüft. Grenzen der Tests: siehe [`README.md`](../README.md).

## Umstieg von Shopware 5

Ob ein bestehender Shop die Anforderungen erfüllt, prüft der Umstiegs-Check [`tools/umstiegs-check/nuevo5-umstiegs-check.php`](../tools/umstiegs-check/nuevo5-umstiegs-check.php) nur lesend. Die Schritte stehen in [`docs/handbuch/umstieg-von-shopware-5.md`](./handbuch/umstieg-von-shopware-5.md).
