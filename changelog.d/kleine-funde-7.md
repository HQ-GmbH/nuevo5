# Kleine Funde 7

## CHANGELOG: Behoben
- **Einstellungen von Plugins und Shop: Werte in der Form ihres Typs** (2026-12-26; `engine/Nuevo5/AdminApi/Form/ConfigValueFormat.php`, `Form/ConfigFieldMapper.php`, `Settings/SettingsFieldFactory.php`, `Controller/PluginConfigController.php`, `Controller/SettingsController.php`, `Performance/PerformanceSettings.php`): Ja/Nein-Einstellungen, die alte Plugins als `1`, `"0"` oder leer speichern, zeigte das neue Backend falsch an, und unverändertes Speichern scheiterte. Auswahllisten mit einer Zahl als Vorgabe zeigten die Zahl statt der Bezeichnung.
  *Settings of plugins and shop: yes/no settings that old plugins store as `1`, `"0"` or empty were shown wrongly in the new backend and could not be saved unchanged; selections with a number as default showed the number instead of its label.*
- **Fehler in Widgets** (2026-12-26; `engine/Shopware/Controllers/Widgets/Error.php`, neu `themes/Frontend/Bare/widgets/error/generic_error.tpl`): Ein Fehler unter `/widgets/` löste einen zweiten aus, weil die Vorlage fehlte. Die Antwort ist jetzt leer und trägt den passenden Status (400, 404, 503); ein unbekanntes Widget liefert immer 404 und nie die Seite für nicht gefundene Seiten.
  *Widgets: an error below `/widgets/` caused a second one because of a missing template. The answer is now empty with the proper status; an unknown widget always answers with 404.*
- **Seiten-Cache: ein defekter Block hielt die ganze Seite an** (2026-12-26; `engine/Shopware/Plugins/Default/Core/HttpCache/Bootstrap.php`, `engine/Shopware/Kernel.php`, `engine/Shopware/Components/HttpCache/AppCache.php`): Mit dem eingebauten Cache kam eine leere Seite mit Status 500. Jetzt bleibt nur der Block leer, wie mit Varnish, und der Fehler steht im Log, auch bei Fehlern von PHP wie `TypeError`. Mit `front.throwExceptions` bleibt der Fehler sichtbar.
  *Page cache: one failing block (ESI) no longer stops the whole page; it stays empty as with Varnish, and the error is logged.*
- **Neue Plugins mit `Bootstrap.php`: keine falsche Aktualisierung** (2026-12-26; `engine/Shopware/Components/Plugin/Bootstrap.php`): Beim ersten Einlesen meldete PHP 8 `version_compare(): Passing null`, und das Plugin galt sofort als aktualisierbar.
  *New plugins with `Bootstrap.php`: no deprecation and no false update when they are found for the first time.*
- **Konsole nennt ein defektes Plugin** (2026-12-26; `bin/console`, `engine/Shopware/Components/Console/Application.php`, `engine/Library/Enlight/Event/Handler/Plugin.php`, neu `engine/Nuevo5/Components/Plugin/PluginOfError.php`, `PluginNotLoadableError.php`): Fehlte der Ordner eines eingeschalteten Plugins oder hatte seine Hauptdatei einen Syntaxfehler, endeten fast alle Befehle ohne Meldung mit dem Exitcode 255. Jetzt stehen Ursache, Plugin und der Befehl zum Ausschalten auf der Fehlerausgabe und im Log.
  *Console: if the files of an active plugin are missing or broken, the message now names the plugin, the reason and the command that switches it off; before, almost every command ended silently with exit code 255.*
- **Einstellungen von Plugins mit verborgenen Zugangsdaten** (2026-12-26; `engine/Shopware/Controllers/Backend/Config.php`): Ohne das Recht für Zugangsdaten ließen sich im klassischen Formular auch die übrigen Felder nicht speichern, weil es verborgene Felder leer zurückschickt. Ein leeres verborgenes Feld gilt jetzt als unverändert.
  *Settings of plugins with hidden credentials: without the right for credentials, the classic form could not save the other fields either, because it sends hidden fields back empty. These now count as unchanged.*

## HANDBUCH: Betreiberinnen und Betreiber
### Plugins verwalten im neuen Backend
- Die Konsole bricht ab und nennt ein Plugin: `php bin/console nuevo5:plugin:rescue <Name>` schaltet es aus, ohne seinen Code auszuführen. Sind seine Dateien defekt, nimmt `--withdraw` auch sie zurück. Danach die Dateien neu einspielen und das Plugin wieder einschalten.

## HANDBUCH: Entwicklung und Betrieb
### HTTP-Cache öffentlicher Seiten
- Seit 26.12.2026 tragen die Blöcke `onerror="continue"`: Ein Block mit Fehler bleibt leer, der Fehler steht in `var/log/core_<Umgebung>-<Datum>.log`. Zum Entwickeln `front.throwExceptions` einschalten, dann bricht die Seite mit dem Fehler ab.
### Fehler auf der Konsole
- Seit 26.12.2026 zeigt `bin/console` auch Fehler von PHP (`Error`, Syntaxfehler, Speicherende) und schreibt sie ins Log. Exitcode 1, bei nicht abfangbaren Fehlern 255.
- Stammt der Fehler aus einem Plugin, stehen dessen Name und der Befehl zum Ausschalten dabei. Vor dem Start des Befehls zählen auch die Aufrufer im Stacktrace, danach nur die Datei, in der der Fehler entstand.
- Fundstellen: `engine/Shopware/Components/Console/Application.php` (`reportErrors()`), `engine/Nuevo5/Components/Plugin/PluginOfError.php`, [`../backend/plugin-management.md`](../backend/plugin-management.md#notfall-zugang).
