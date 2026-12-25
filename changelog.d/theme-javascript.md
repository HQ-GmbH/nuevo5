# JavaScript der Storefront

## CHANGELOG: Geändert
- **Kleineres JavaScript in der Storefront** (2026-12-25; neu `admin-app/build/theme-javascript.ts`, `engine/Nuevo5/Components/Theme/MinifiedJavascript.php`, `.github/scripts/check-theme-javascript.php`, `themes/Frontend/Responsive/frontend/_public/src/js/nuevo5.flatpickr.js` und `nuevo5.compatibility.js`; geändert `engine/Shopware/Components/Theme/Compiler.php`, `themes/Frontend/Responsive/Theme.php`, `themes/Frontend/Responsive/frontend/_public/src/js/jquery.datepicker.js`, `themes/Frontend/Bare/frontend/index/datepicker-config.tpl`, `build/update/update.php`, `admin-app/package.json`, `.github/workflows/ci.yml`): Beide Themes laden 407 statt 526 KB, mit gzip 111 statt 136 KB. Das Release-Paket enthält minimierte Kopien der Theme-Skripte; der Theme-Compiler nimmt sie nur, wenn sie zur Quelle passen. flatpickr lädt der Shop erst, wenn eine Seite ein Datumsfeld hat oder ein Plugin es braucht.
  *Smaller storefront JavaScript: 407 instead of 526 KB, 111 instead of 136 KB with gzip. The release package contains minified copies of the theme scripts, used only if they belong to the source. flatpickr is loaded on demand.*

## CHANGELOG: Entfernt
- **Hilfsskripte für alte Browser** (2026-12-25; `themes/Frontend/Responsive/Theme.php`): picturefill und die Polyfills für `CustomEvent` und `Symbol` sind nicht mehr Teil des Theme-JavaScripts. Aufrufe von `picturefill()` in Plugins bleiben ohne Fehler. Die Dateien liegen weiter im Theme.
  *Helpers for old browsers (picturefill, polyfills for CustomEvent and Symbol) are no longer part of the theme JavaScript; calls of picturefill() still work.*

## FEATURELISTE: Themes und Frontend
<!-- ersetzt: JavaScript-Komprimierung der Themes mit -->
| Kleineres JavaScript in der Storefront: minimierte Kopien im Release-Paket, sonst `matthiasmullie/minify`; flatpickr nur bei Bedarf | umgesetzt | Betreiber | 2026-12-25 | [JavaScript-Komprimierung der Themes](docs/handbuch/STICHPUNKTE.md#javascript-komprimierung-der-themes) |

## HANDBUCH: Betreiberinnen und Betreiber
### JavaScript-Komprimierung der Themes
<!-- ersetzt -->
- Was: Ist die Komprimierung in den Theme-Einstellungen an, fasst der Theme-Compiler alle Skripte zusammen. Für die Skripte des Themes „Responsive“ nimmt er minimierte Kopien aus dem Release-Paket, alles andere (eigene Themes, Plugins, geänderte Dateien) komprimiert `matthiasmullie/minify` (1.3, MIT). Kommentare mit `/*!` bleiben erhalten.
- Kopien: `themes/Frontend/Responsive/javascript.min.json`, geschrieben von `npm run build` (oder `npm run theme-javascript`) in `admin-app/`, nicht eingecheckt. Zu jeder Datei steht die SHA-256-Prüfsumme der Quelle; passt sie nicht, gilt die Quelle. Ohne die Datei (Installation aus dem Repository) ist die Ausgabe wie vorher.
- Umbenannt sind nur lokale Variablen. Namen von Funktionen, Plugins, Optionen, Methoden und Ereignissen sowie die Reihenfolge der Dateien bleiben.
- Prüfung: `php .github/scripts/check-theme-javascript.php [<Verzeichnis>]` in der CI und vor dem Packen; `build/update/update.php sign` lehnt ein Paket ohne passende Kopien ab.
- flatpickr: `nuevo5.flatpickr.js` lädt die Bibliothek beim ersten Datumsfeld oder beim ersten Zugriff eines Skripts. Hinweise für Plugins: [`plugin-anpassen.md`](./plugin-anpassen.md), Abschnitt 6.
- Wo: Klassen `Shopware\Components\Theme\Compiler`, `Nuevo5\Components\Theme\MinifiedJavascript`, `Shopware\Components\Theme\Compressor\Js`; Konsolenbefehl `bin/console sw:theme:cache:generate`.
- Tests: `tests/Unit/Components/Theme/MinifiedJavascriptTest.php`, `admin-app/tests/theme-javascript.test.ts`, `themes/Frontend/Responsive/tests/nuevo5.flatpickr-spec.js`.
