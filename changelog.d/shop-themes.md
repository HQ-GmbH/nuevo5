# Theme-Manager

## CHANGELOG: Hinzugefügt
- **Theme-Manager im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/Theme/Theme*.php`, `engine/Nuevo5/AdminApi/Controller/ShopTheme*.php`, `admin-app/src/features/shop-themes/`, geändert `engine/Nuevo5/PluginMigration/Archive/SafeZipExtractor.php`, `engine/Nuevo5/Components/Theme/ContrastCheck.php`, `engine/Shopware/Configs/Default.php`): Themes zuweisen, in der Vorschau ansehen, je Shop einstellen, anlegen, als ZIP-Datei hochladen und löschen. Das neue Design entsteht, bevor der Shop umschaltet; bei einem Fehler bleibt das bisherige. Farbfelder zeigen zu geringen Kontrast nach WCAG 2.2 AA. `nuevo5_code_upload.enabled` schaltet Anlegen und Hochladen in beiden Backends ab.
  *Theme manager in the new backend: assign, preview, configure, create, upload and delete themes. The new design is generated before the shop changes over. Colour fields warn about low contrast (WCAG 2.2 AA).*

## CHANGELOG: Geändert
- **Klassischer Theme-Manager** (2026-12-22; `engine/Shopware/Controllers/Backend/Theme.php`): Hochgeladene Themes werden wie im neuen Backend geprüft, bevor eine Datei in den Theme-Ordner kommt.
  *Classic theme manager: uploaded themes pass the same checks as in the new backend before a file reaches the theme directory.*

## CHANGELOG: Behoben
- **Theme-Manager** (2026-12-22; `engine/Shopware/Components/Theme/Generator.php`): Fehlerkorrektur beim Anlegen von Themes.
  *Fixes creating themes.*

## FEATURELISTE: Backend
| Theme-Manager im neuen Backend: zuweisen, Vorschau, Einstellungen mit Kontrasthinweis, anlegen, hochladen, löschen | umgesetzt | Betreiber | 2026-12-22 | [Theme-Manager](docs/handbuch/STICHPUNKTE.md#theme-manager-im-neuen-backend) |

## HANDBUCH: Betreiberinnen und Betreiber
### Theme-Manager im neuen Backend
- Was: Aussehen je Shop wählen und anpassen. Wo: Einstellungen > Theme-Manager.
- „Vorschau“ zeigt das Theme nur dir in diesem Browser, „Verwenden“ allen Besuchern. Sprachshops haben das Theme ihres Hauptshops.
- Nach „Verwenden“ und „Speichern“ erzeugt der Shop zuerst das neue Design. Gelingt das nicht, bleibt das bisherige aktiv und die Meldung nennt den Grund.
- „Anpassen“: Farben, Schriften, Logos und Verhalten je Shop. Ist ein Text auf seinem Hintergrund schwer lesbar (WCAG 2.2 AA), steht ein Hinweis am Feld. „Vorlagen“ füllen mehrere Felder auf einmal.
- Für andere Farben oder Logos braucht es kein eigenes Theme. „Neues Theme“ ist für eigene Vorlagen und Stile gedacht.
- „Hochladen“ nimmt ein Theme als ZIP-Datei an und fragt nach deinem Passwort. Ein Theme enthält Programmcode: nur Dateien aus vertrauenswürdiger Quelle verwenden. Ein vorhandenes eigenes Theme wird nur nach Rückfrage ersetzt, seine Einstellungen bleiben.
- „Löschen“ entfernt auch den Ordner auf dem Server. Mitgelieferte und benutzte Themes sind geschützt.
- Rechte: `theme` mit `read`, `preview`, `changeTheme`, `configureTheme`, `configureSystem`, `createTheme` (auch löschen), `uploadTheme`.
- Themes aus Plugins erscheinen, sobald das Plugin aktiv ist. Fehlt eines, hilft „Neu einlesen“.
- Abschalten: `'nuevo5_code_upload' => ['enabled' => false]` in `config.php` sperrt Anlegen und Hochladen in beiden Backends, auch das Hochladen von Plugins.

## HANDBUCH: Plugin-Anbieter
### Themes im neuen Backend
- `Theme.php` braucht für den Upload einen festen Text in `$extend` und die Klasse `Shopware\Themes\<Ordner>\Theme`. Die ZIP-Datei enthält genau einen Ordner mit diesem Namen.
- Alle Felder aus `createConfig()` erscheinen auch im neuen Backend. Erweiterungen des Ext-JS-Fensters gibt es nur im klassischen Modul.
- Die Ereignisse `Shopware_Theme_Listing_Loaded`, `Shopware_Theme_Detail_Loaded` und `Shopware_Theme_Preview_Starts` werden in beiden Modulen ausgelöst.
