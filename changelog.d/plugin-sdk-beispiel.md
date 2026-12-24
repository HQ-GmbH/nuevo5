# Plugin-SDK: Beispiel, Vorlagen und Anleitung

## CHANGELOG: Hinzugefügt
- **Plugin-SDK: Anleitung, Beispiele und Vorlagen für Hersteller** (2026-12-24; neu `docs/plugins/README.md`, `oberflaeche.md`, `build.md`, `storefront.md`, `sicherheit.md`, `version.md`, `plugin-sdk/examples/`, `plugin-sdk/templates/`, Tests; geändert `docs/plugins/ereignisse.md`, `listen.md`, `einkaufswelt-elemente.md`, `systempruefung.md`, `plugin-sdk/README.md`): Das kleinste Plugin kommt ohne Build aus. Der „Größenberater“ nutzt jeden Erweiterungspunkt einmal und läuft in den Tests des Kerns. Vorlagen für Server, Backend mit Build und Storefront, alles unter MIT-0.
  *Plugin SDK: guide, examples and templates for vendors, all under MIT-0.*
- **Plugin-SDK: Hinweis auf jQuery in neuen Plugins** (2026-12-24; `engine/Nuevo5/PluginSdk/Internal/ExtensionCheck.php`): `nuevo5:extension:check` gibt eine Warnung, wenn ein Plugin mit `extension.json` im Shop jQuery benutzt. Bestehende Plugins laufen unverändert weiter.
  *nuevo5:extension:check warns about jQuery in the storefront scripts of new plugins.*

## FEATURELISTE: Backend
| Plugin-SDK: Anleitung mit kleinstem Plugin, Beispiel für jeden Erweiterungspunkt und Vorlagen ohne jQuery | in Arbeit | Plugin-Anbieter | 2026-12-24 | [Eigene Plugins entwickeln](docs/handbuch/STICHPUNKTE.md#plugin-anleitung) |

## HANDBUCH: Entwicklung und Betrieb
### Eigene Plugins entwickeln
<a id="plugin-anleitung"></a>
- Was: Anleitung für Hersteller, vom kleinsten Plugin mit einer Seite im Backend bis zu jedem Erweiterungspunkt. Beispiele und Vorlagen darf jeder übernehmen (MIT-0).
- Wo: [`docs/plugins/README.md`](../plugins/README.md), Dateien in `plugin-sdk/examples/` und `plugin-sdk/templates/`.
- Neue Plugins nutzen im Shop kein jQuery mehr. Bestehende Plugins mit jQuery laufen weiter, ein Enddatum gibt es nicht.
