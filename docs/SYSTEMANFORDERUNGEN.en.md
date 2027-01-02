# System requirements

*German version: [SYSTEMANFORDERUNGEN.md](./SYSTEMANFORDERUNGEN.md)*

As of 23 December 2026 (database from MySQL 8.0 or MariaDB 10.6, recommended MySQL 8.4 or MariaDB 10.11). nuevo5 is a development and test version; there is no stable version yet. The information applies to the current state of `main` and may change until the first stable version.

The authoritative sources are the system check in [`engine/Shopware/Components/Check/Data/System.xml`](../engine/Shopware/Components/Check/Data/System.xml) (installer, updater, system info in the backend) and the platform entries in [`composer.json`](../composer.json). This page summarises them. Whenever one of the two files changes, this page is updated in the same pull request (see `docs/RELEASE-CHECKLISTE.md`, in German).

## PHP

| Requirement | Value |
|---|---|
| PHP version | 8.3, 8.4 or 8.5 (recommended: 8.4); PHP 7.4 to 8.2 are not supported |
| Extensions | `ctype`, `curl` (7.0.0 or later), `date`, `dom`, `fileinfo`, `filter`, `ftp`, `gd` (2.0.0 or later, with JPEG and FreeType support), `hash`, `iconv`, `intl`, `json`, `libxml` (2.6.26 or later), `mbstring`, `openssl`, `pdo`, `pdo_mysql`, `session`, `simplexml`, `tokenizer`, `xml`, `xmlreader`, `xmlwriter` (since 20 December 2026, for the product import and export with PhpSpreadsheet), `zip`, `zlib` |
| Recommended | `sodium` (checks the signature of updates; without this extension you can only install updates by hand, see [`backend/software-updates.md`](./backend/software-updates.md) (in German)) |
| `memory_limit` | at least 256M |
| `max_execution_time` | at least 30 seconds |
| `upload_max_filesize` / `post_max_size` | at least 6M / 8M |
| Other settings | `allow_url_fopen` and `file_uploads` on; `ini_set`, `parse_ini_file`, `curl_exec` and `curl_multi_exec` not blocked; `session.auto_start` off |

## Database

| Server | Minimum | Recommended |
|---|---|---|
| MySQL | 8.0 (since 21 December 2026, previously 5.7.0) | **8.4** |
| MariaDB | 10.6 (since 21 December 2026, previously 10.4.3) | **10.11** |

**Why newer?** The minimum versions no longer receive security updates from their vendors. The dates and the day they were checked are in [`SupportEnd.php`](../engine/Nuevo5/AdminApi/SystemInfo/SupportEnd.php) (22 December 2026); the system check in the new backend uses them:

| Version | Security updates from the vendor until |
|---|---|
| MySQL 8.0 | 30 April 2026 |
| MySQL 8.4 | 30 April 2029 |
| MariaDB 10.6 | 6 July 2026 |
| MariaDB 10.11 | 16 February 2028 |

Some hosting providers and Linux distributions supply updates for longer; ask them. An existing shop keeps running on the minimum versions.

On an older server, the installer stops at the step “Connect the database” and the updater stops before it changes the database. Each shows a message with the version found and the version needed. This applies in the browser and on the console. The system info in the backend and the migration check report the version too. Some MariaDB servers put `5.5.5-` in front of their version (e.g. `5.5.5-10.6.12-MariaDB`); the checks then use the actual version (here 10.6.12).

After the updater has stopped, the shop stays in maintenance mode. Update the database server and open the updater again. If you want to keep running the previous version instead: if the update was started in the backend, it is enough to delete `files/update/update.json`, because the shop files have not been replaced yet. If you copied the files yourself, the only way back is your backup ([migration guide](./handbuch/umstieg-von-shopware-5.en.md)).

**Time** (since 2 January 2027): the shop gives its database connections the time zone of PHP (`phpsettings` > `date.timezone` in `config.php`, otherwise `Europe/Berlin`). So the database server may run in universal time. We recommend loading the time zone tables (`mysql_tzinfo_to_sql`, for MariaDB `mariadb-tzinfo-to-sql`): without them, and if the server has another time zone, the shop uses the current offset from universal time. A connection that is open while the clocks change then keeps the old one until it ends. With statement-based replication (`binlog_format` `STATEMENT` or `MIXED`), the replica needs the time zone tables too. To set your own: `'db' => ['timezone' => '…']`.

Doctrine DBAL 4.6 marks MySQL before 8.4 and MariaDB before 10.11 as deprecated; DBAL 5 drops support for them. This is another reason for the recommendation above for new installations. Details for plugin vendors: [`docs/handbuch/STICHPUNKTE.md`](./handbuch/STICHPUNKTE.md) (in German), section DBAL 4.

## Browsers

The storefront scripts need a browser with ES2015, `<picture>` and `srcset`. The current versions of Chrome, Edge, Firefox and Safari support these; the automated checks run in Chrome only. Internet Explorer is not supported. Since 25 December 2026 the shop no longer loads the helper scripts for older browsers (picturefill, `CustomEvent`, `Symbol`).

## Web server

Apache 2.4 with `mod_rewrite`, `mod_alias` and `AllowOverride All` (rules in the supplied `.htaccess` files) or nginx with the template `nginx.conf.dist`. Other web servers are possible if they reproduce the rewrite rules and blocks; nuevo5 does not test them.

**Apache:** Besides configuration and templates, the `.htaccess` also blocks source code, libraries and tools (`admin-app/`, `vendor/`, `bin/`, `_sql/`, `docs/`, `sbom/`, `tools/` etc.), hidden files (`.git/`, `.env` etc., except `.well-known/`), forgotten copies (`config.php.bak`, `~`, `.old` etc.) and, in the root directory, archives and database dumps (`.zip`, `.gz`, `.sql` etc.). PHP files of the shop, the installer and the updater are blocked except for the entry points, as are `update-assets/` and `.md` files under `custom/`; Apache still executes PHP files of plugins. No PHP is executed in `media/`, `files/` and `web/`. The CI checks this with Apache 2.4 for an installation in the root directory and in a subdirectory (`.github/scripts/check-apache-config.sh`). If a file from the root directory should be available for download after all, put it in `files/downloads/`.

**Compression:** Both templates deliver text files with gzip. The `.htaccess` also uses Brotli if Apache has `mod_brotli`, `mod_filter` and `mod_setenvif`. Without these modules the shop runs just the same, only uncompressed. Setup, measurements and testing with curl: [`handbuch/komprimierung.md`](./handbuch/komprimierung.md) (in German).

**Security headers:** Both templates send `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff` and `Referrer-Policy: strict-origin-when-cross-origin`, also with error pages. If a page of the shop sends one of them itself, its value counts.

**Template for nginx:** [`nginx.conf.dist`](../nginx.conf.dist) contains a complete `server` block for nginx with PHP-FPM. It reproduces the rewrite rules and blocks of the `.htaccess` files, including:

- `/admin-app/` (source code of the new backend), `var/`, `files/documents/`, `files/backup/`, `files/update/`, `update-assets/`, `media/temp/`, `vendor/`, `_sql/`, `sbom/`: response 404. From `engine/Library/`, only Ext JS and TinyMCE can be accessed, which the classic backend needs.
- `build/`, `docs/`, `snippets/`, `tests/`, `tools/`: the shop responds instead of the files, so that a category can have the same name.
- Forgotten copies (`.bak`, `.old`, `~` etc.) and archives in the root directory: response 404.
- Hidden files (`.env`, `.git/` etc., except `.well-known/`), configuration, template and source files (`.tpl`, `.yml`, `.ini`, `.xml` under `engine/` and `custom/`, `composer.json` etc.) and source maps (`.map`): response 404.
- PHP is only executed through `shopware.php` and the entry points of the installer and updater.

The template starts with three `map` blocks for the security headers. They are outside the `server` block and belong in your configuration, too.

Before you use the template, adjust the places marked `ANPASSEN` (adjust): port, `server_name`, `root` and PHP-FPM socket. Also add TLS. On every change, the CI starts the template with nginx 1.24 and PHP (FastCGI) and checks around 100 paths for the expected response (`.github/scripts/check-nginx-config.sh`). If the shop is in a subdirectory, adjust the paths accordingly; the CI does not check this variant. The template is licensed under MIT-0 (`LICENSES/MIT-0.txt`).

The paths `/admin/` and `/admin-api/` (or your own paths from `config.php`) do not need their own rule: like all other requests, they go through `shopware.php`. The web server delivers the built files under `web/admin/` directly.

**Self-test:** Under *Settings > System info*, the group “Web server: protected paths” shows whether `/admin-app/`, `var/`, `files/documents/`, `.git/`, `.env`, `vendor/`, PHP files of the shop and the updater, `update-assets/` and the descriptions of plugins are blocked from outside. To do this, the shop calls its own address (main shop, without bypassing a proxy) and briefly creates a test file for `var/`, `files/documents/` and, if it exists, `update-assets/`, which is deleted again afterwards. A path only counts as reachable if the content is actually delivered. If the shop cannot reach itself (e.g. firewall, internal DNS), the status is “not checked”. The same applies if the shop is behind password protection (HTTP 401): it is then not possible to tell whether the path is blocked; check again once the protection has been removed. The same check on the console: `bin/console nuevo5:webserver:check` (exit code 1 if a path is reachable, 2 if a check was not possible; password protection in front of the shop does not count as an error). The self-test also warns you if source maps for the theme compiler are switched on in the theme settings.

## Key for stored passwords

nuevo5 encrypts passwords in the database. The key is in `config_secrets.php` next to `config.php`; the directory must be writable for this during installation and update. Alternatively, the key is in `config.php` (`nuevo5_secrets`), which is necessary with a write-protected configuration and in containers. Several web servers need the same key. Backup and moving: [`handbuch/gespeicherte-kennwoerter.md`](./handbuch/gespeicherte-kennwoerter.md) (in German).

## Optional: Varnish

For shops with many visitors at the same time, Varnish 7 can deliver finished pages (tested with 7.1.1, 6.0 LTS untested). Template [`varnish.vcl.dist`](../varnish.vcl.dist), guide [`handbuch/varnish.md`](./handbuch/varnish.md) (in German).

## Optional: search server

**OpenSearch 3** is recommended (tested with 3.10.1). Elasticsearch 7 still works but no longer receives security updates. Other versions are not tested or not supported. The search server needs at least 1 GB of memory of its own and must never be reachable from the internet. Setup: [`docs/backend/search-server.md`](./backend/search-server.md) (in German). Once a week the CI tests search and listings with OpenSearch 3.10.1.

## nginx: block `var/`

`var/` contains data that must never be accessible over the web, e.g. the working directories of the plugin migration with uploaded third-party code (`var/plugin-migration/`, only if it is switched on; [`docs/handbuch/plugin-anpassen.md`](./handbuch/plugin-anpassen.md) (in German)). Under Apache, `var/.htaccess` blocks this. For nginx, the template `nginx.conf.dist` blocks it (section [“Web server”](#web-server)); if you use your own configuration, copy at least this from it:

```nginx
location ^~ /var/ {
    return 404;
}
```

*MIT-0: our own example code, free to copy (`LICENSES/MIT-0.txt`).*

Then open the self-test in the system info, or check that, for example, `https://shop.example/var/plugin-migration/jobs/` responds with 404. Alternatively, put the working directory of the plugin migration outside the web directory (`'plugin_migration' => ['directory' => …]` in `config.php`).

## What is tested

- **Automatically:** The test suite and the reference test set run in the CI with PHP 8.3, 8.4 and 8.5 against **MySQL 8.0**. The test suite also runs with PHP 8.4 against **MySQL 8.4** and **MariaDB 10.11** (since 21 December 2026; the versions that Doctrine DBAL 4.6 does not mark as deprecated). Once a week it runs with PHP 8.3 against the minimum version **MariaDB 10.6** (since 23 December 2026, workflow “Mindestversion der Datenbank” (minimum version of the database)).
- **Automatically in the browser:** the storefront and all pages of the new backend, with axe-core according to WCAG 2.1 A and AA; mandatory for every change since 23 December 2026.
- **In person:** Before merging, we also test code changes by hand in test shops with PHP 8.3, 8.4 and 8.5 on **Apache 2.4** and **MariaDB 10.11**, each with demo data. The update is installed with the updater; then we check the storefront and the backend.

Other database versions, other web servers and Elasticsearch are not tested. With OpenSearch 3, the tests of search and listings run once a week; we test everything else by hand. For the Apache rules and the nginx template, the CI only checks the responses of the paths (see [“Web server”](#web-server)), not a complete shop. Limits of testing: see [`README.md`](../README.md).

## Migration from Shopware 5

The migration check [`tools/umstiegs-check/nuevo5-umstiegs-check.php`](../tools/umstiegs-check/nuevo5-umstiegs-check.php) tests whether an existing shop meets the requirements. It is read-only. The steps are in [`docs/handbuch/umstieg-von-shopware-5.en.md`](./handbuch/umstieg-von-shopware-5.en.md).
