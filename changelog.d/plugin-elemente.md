# Plugin-SDK: Einkaufswelt-Elemente, Kacheln und Prüfungen

## CHANGELOG: Hinzugefügt
- **Elemente von Plugins im neuen Designer** (2026-12-23; neu `engine/Nuevo5/PluginSdk/Emotion/`, `engine/Nuevo5/AdminApi/Emotion/ElementDefinitions.php`, `ElementFields.php`, `docs/plugins/einkaufswelt-elemente.md`; geändert `ComponentLibrary.php`, `EmotionFieldMapper.php`, `EmotionInput.php`, `admin-app/src/features/emotion-designer/`): Ein Plugin kann Größe, Felder und Prüfung seiner Elemente für das neue Backend festlegen und ein eigenes Formular mitbringen. Auswahlfelder mit eigener Quelle werden so bearbeitbar. Vorhandene Elemente ohne diese Angaben bleiben unverändert, Inhalte überstehen das Ausschalten des Plugins und das Deinstallieren mit „Daten behalten“. Teil des Plugin-SDK 1.0, das noch in Arbeit ist.
  *Plugins can define size limits, fields, checks and an own form for their elements in the new shopping world designer. Elements without a definition stay as they are, and contents survive deactivating a plugin and uninstalling it with its data kept.*
- **Prüfungen von Plugins in der Systemprüfung** (2026-12-23; neu `engine/Nuevo5/PluginSdk/Check/`, `engine/Nuevo5/AdminApi/SystemCheck/PluginChecks.php`, `PluginSystemCheck.php`, `Check/ExtensionChecks.php`, `docs/plugins/systempruefung.md`; geändert `admin-app/src/features/system-check/`): neuer Bereich „Plugins“ mit Prüfungen, die Plugins mitbringen, dazu „Erweiterungen, die aus sind“. Eine fehlerhafte Prüfung stört die übrigen nicht.
  *System check: new section "Plugins" with checks brought by plugins and extensions that are off.*
- **Eigene Darstellung für Kacheln von Plugins** (2026-12-23; `admin-app/src/features/dashboard/DashboardTile.vue`, neu `docs/plugins/kacheln.md`): Scheitert sie, zeigt die Startseite die Zeilen der Kachel.
  *Plugins can draw their start page tiles themselves; if that fails, the rows are shown.*

## CHANGELOG: Geändert
- **Namen von Kacheln, Aufgaben und Berichten** (2026-12-23; `engine/Nuevo5/AdminApi/Dashboard/DashboardRegistry.php`, `Report/ReportRegistry.php`): Hat ein Plugin eine `extension.json`, müssen sie mit seinem Präfix beginnen. Für Plugins ohne diese Datei ändert sich nichts.
  *Names of tiles, tasks and reports must begin with the prefix of the plugin if it has an extension.json.*
- **Einkaufswelten: Elemente außerhalb der erlaubten Größe** (2026-12-23; `engine/Nuevo5/AdminApi/Emotion/EmotionGrid.php`, `admin-app/src/features/emotion-designer/layout.ts`): Sie lassen sich verschieben, solange ihre Größe bleibt.
  *Shopping worlds: elements outside the allowed size can be moved as long as their size stays.*
- **Plugins deinstallieren: Elemente in Einkaufswelten gehören zu den Daten** (2026-12-24; neu `engine/Nuevo5/Components/Plugin/EmotionComponents.php`; geändert `engine/Shopware/Bundle/PluginInstallerBundle/Service/PluginInstaller.php`, `engine/Shopware/Components/Plugin/Namespace.php`, `engine/Shopware/Components/Emotion/ComponentInstaller.php`, `engine/Shopware/Models/Emotion/Library/Component.php`, `engine/Shopware/Models/Plugin/Plugin.php`, `admin-app/src/features/plugins/`): Mit „Daten behalten“ und mit `sw:plugin:uninstall --secure` bleiben sie samt Inhalten gespeichert, eine neue Installation verwendet sie weiter. Bisher löschte der Shop sie immer. Mit den Daten oder mit dem Eintrag des Plugins werden sie wie bisher gelöscht.
  *Uninstalling a plugin with its data kept no longer deletes its elements in shopping worlds; installing it again uses them. Deleting the data or the plugin entry removes them as before.*

## CHANGELOG: Behoben
- **Kategorieseite: Menü „Weitere Aktionen“** (2026-12-24; `admin-app/src/features/categories/CategoryDetailView.vue`): Einträge mit Link sind für Screenreader jetzt richtig als Teil der Liste ausgezeichnet.
  *Category page: links in the menu "More actions" are proper list items for screen readers.*

## FEATURELISTE: Backend
| Plugin-SDK: Elemente für Einkaufswelten mit eigenen Feldern und Formularen, eigene Kacheln und eigene Prüfungen in der Systemprüfung | in Arbeit | Plugin-Anbieter | 2026-12-23 | [Elemente, Kacheln und Prüfungen](docs/handbuch/STICHPUNKTE.md#plugin-elemente) |

## HANDBUCH: Betreiberinnen und Betreiber
### Plugins in der Systemprüfung
- Was: Bereich „Plugins“ mit abgeschalteten Erweiterungen und Prüfungen, die Plugins mitbringen. Wo: „Einstellungen“ > „Systemprüfung“.
- Eine Erweiterung ist aus: Der übrige Shop läuft weiter. Den Grund nennt die Seite des Plugins, meist hilft ein Update.
- Rechte: zusätzlich `pluginmanager` / `read` oder die Rechte, die das Plugin nennt.

### Plugins mit Elementen für Einkaufswelten
- Deaktivieren: Der Shop zeigt die Elemente nicht, ihre Inhalte bleiben gespeichert und sind nach dem Aktivieren wieder da.
- Deinstallieren mit „Daten behalten“: wie Deaktivieren. Nach einer neuen Installation sind die Inhalte wieder da.
- Deinstallieren mit „Daten löschen“ oder das Plugin aus der Liste löschen: Die Elemente verschwinden mit ihren Inhalten aus allen Einkaufswelten. Vorher die Einkaufswelten exportieren.

## HANDBUCH: Plugin-Anbieter
### Elemente, Kacheln und Prüfungen
<a id="plugin-elemente"></a>
- Einkaufswelt-Elemente: Der `ComponentInstaller` bleibt. Ein Dienst mit dem Tag `nuevo5.admin_api.emotion_element` ergänzt Größe, Felder und Prüfung für das neue Backend. Anleitung: `docs/plugins/einkaufswelt-elemente.md`.
- Bausteine und ihre Felder behalten nach „Daten behalten“ und neuer Installation ihre Namen als Schlüssel: nicht umbenennen, nur über den `ComponentInstaller` anlegen.
- Systemprüfung: Dienst mit dem Tag `nuevo5.plugin_sdk.system_check`. Anleitung: `docs/plugins/systempruefung.md`.
- Kacheln: eigene Darstellung mit `sdk.tiles.component()`. Anleitung: `docs/plugins/kacheln.md`.
- Mit `extension.json` beginnen Namen von Kacheln, Aufgaben, Berichten und Prüfungen mit dem Präfix.

## HANDBUCH: Entwicklung und Betrieb
### Systemprüfung erweitern
<!-- ersetzt -->
- Prüfungen des Kerns liegen in `engine/Nuevo5/AdminApi/SystemCheck/Check/`. Aufbau, Regeln und Messwerte: `docs/backend/system-check.md`.
- Prüfungen von Plugins: `docs/plugins/systempruefung.md`.
- `bin/console nuevo5:cron:check` eignet sich für eigene Überwachung: Rückgabe 0, 1 oder 2.
