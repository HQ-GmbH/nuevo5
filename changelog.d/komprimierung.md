# Komprimierung

## CHANGELOG: Hinzugefügt
- **Brotli für Textdateien** (2026-12-25; `.htaccess.dist`, `nginx.conf.dist`, `.github/scripts/check-apache-config.sh`, `check-nginx-config.sh`, `webserver-testtree.sh`; neu `docs/handbuch/komprimierung.md`): Apache liefert HTML, CSS, JavaScript, JSON, XML und SVG mit Brotli aus, wenn das Modul da ist und der Browser es annimmt, sonst wie bisher mit gzip. Neu komprimiert werden auch XML, Feeds, Manifeste und WebAssembly; WOFF-Schriften sind es schon und stehen nicht mehr in der Liste. Eigene Zeilen in der `.htaccess`, die weitere Dateiarten nur mit `DEFLATE` komprimieren, brauchen auf Servern mit `mod_brotli` zusätzlich `BROTLI_COMPRESS`. Fehlt `mod_filter`, antwortet Apache nicht mehr mit Fehler 500. Die nginx-Vorlage setzt `Vary: Accept-Encoding` und enthält die Zeilen für Brotli auskommentiert (ungetestet).
  *Text files are delivered with Brotli if Apache has the module and the browser accepts it, otherwise with gzip as before. Own lines in `.htaccess` that compress further types only with `DEFLATE` also need `BROTLI_COMPRESS` on servers with `mod_brotli`. No error 500 any more without `mod_filter`. The nginx template sends `Vary: Accept-Encoding`; its lines for Brotli are commented out and untested.*
- **Systemprüfung: „Komprimierte Übertragung“** (2026-12-25; neu `engine/Nuevo5/Components/Webserver/CompressionCheck.php`, `engine/Nuevo5/AdminApi/SystemCheck/Check/ServerChecks.php`, `engine/Shopware/Components/DependencyInjection/services.xml`, `admin-api/system-check.xml`, `admin-app/src/features/system-check/i18n.ts`; Test `tests/Unit/Components/Webserver/CompressionCheckTest.php`): zeigt im neuen Backend, ob CSS und JavaScript komprimiert ankommen und ob Brotli genutzt wird. Nie ein Fehler, höchstens eine Warnung.
  *System check "Compressed transfer": shows whether CSS and JavaScript arrive compressed and whether Brotli is used; at most a warning.*

## FEATURELISTE: Backend
| Textdateien mit Brotli, sonst gzip (Apache; nginx-Vorlage mit gzip), Prüfung im neuen Backend | umgesetzt | Betreiber, Hoster | 2026-12-25 | [Komprimierung](docs/handbuch/komprimierung.md) |

## HANDBUCH: Betreiberinnen und Betreiber
### Komprimierte Übertragung
- Was: Der Webserver schickt HTML, CSS und JavaScript komprimiert. Mit Brotli sind sie etwas kleiner als mit gzip.
- Wo prüfen: „Einstellungen“ > „Systemprüfung“ > „Komprimierte Übertragung“.
- Warnung „unkomprimiert“: an den Hoster geben. Hinweis „ohne Brotli“: freiwillig.
- „Konnte nicht geprüft werden“: Der Server erreicht seine eigene Adresse nicht, oder ein Passwortschutz liegt davor. Besucher sind nicht betroffen.
- Einrichten bei Apache, nginx und Varnish, Messwerte, Prüfung mit curl: [`komprimierung.md`](./komprimierung.md).
