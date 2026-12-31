# Eigene Seiten von Plugins

## CHANGELOG: Hinzugefügt
- **Eigene Seiten von Plugins in Konfiguration und Plugin-Liste** (2026-12-31; neu `admin-app/src/features/plugins/PluginMore.vue`, `PluginPageLinks.vue`; geändert `PluginConfigView.vue`, `PluginsView.vue`, `PluginView.vue`, `admin-app/src/extensions/registry.ts`): Die Plugin-Konfiguration, die Plugin-Liste und die Seite eines Plugins verlinken die Seiten, die es im neuen Backend mitbringt. Die Konfiguration fragt nach, bevor ungespeicherte Eingaben beim Verlassen verloren gehen.
  *Plugin configuration, plugin list and the page of a plugin link to the pages the plugin adds to the new backend. The configuration asks before unsaved input is lost.*
- **Plugin-SDK: `replacedSettings` in der `extension.json`** (2026-12-31; `engine/Nuevo5/PluginSdk/Extension/ExtensionManifest.php`, `ExtensionProblem.php`, `engine/Nuevo5/PluginSdk/Internal/ExtensionCheck.php`, `engine/Nuevo5/AdminApi/Controller/PluginConfigController.php`): Ein Plugin kann angeben, welche seiner Seiten einen Knopf der `config.xml` ersetzt. Die Konfiguration verlinkt dann die Seite statt auf das klassische Backend zu verweisen. Die Angabe ist freiwillig, vorhandene Plugins müssen nichts tun. `GET` und `PUT /v1/plugins/{name}/config` nennen die Seite unter `unsupported` als `page`.
  *Plugin SDK: with the optional `replacedSettings` in `extension.json` a plugin names the page that replaces a button of `config.xml`. Existing plugins need no change.*

## FEATURELISTE: Backend
| Eigene Seiten von Plugins direkt in Plugin-Konfiguration und Plugin-Liste verlinkt; Plugins können angeben, welche Knöpfe der `config.xml` sie ersetzen | in Arbeit | Betreiber, Plugin-Anbieter | 2026-12-31 | [Plugin-Konfiguration](docs/handbuch/STICHPUNKTE.md#plugin-konfiguration) |

## HANDBUCH: Betreiberinnen und Betreiber
### Plugin-Konfiguration im neuen Backend
- Eigene Seiten eines Plugins (seit 31.12.2026): Die Konfiguration zeigt sie unter „Mehr zu diesem Plugin“, die Plugin-Liste in der Spalte „Konfiguration“. Du siehst nur Seiten, für die du das Recht hast.
- „Nicht im Formular“: Sieh zuerst auf den Seiten des Plugins nach. Fehlt dort etwas, findest du es im klassischen Backend.

## HANDBUCH: Plugin-Anbieter
### Knöpfe der config.xml durch eigene Seiten ersetzen
- Was: `replacedSettings` in der `extension.json` nennt je Knopf die Seite, die ihn ersetzt. Die Plugin-Konfiguration verlinkt sie dann.
- Anleitung: [`docs/plugins/oberflaeche.md`](../plugins/oberflaeche.md#knöpfe-der-configxml-ersetzen).
