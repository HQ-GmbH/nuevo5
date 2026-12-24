# Plugin-SDK und Backend: Nacharbeiten

## CHANGELOG: Hinzugefügt
- **Plugin-SDK: `sdk.closeRecord()`** (2026-12-24; `plugin-sdk/admin/index.d.ts`, `admin-app/src/extensions/facade.ts`, `plugin-sdk/examples/AcmeSizeAdvisor/`): Plugins können einen gelöschten Datensatz aus „Offene Vorgänge“ nehmen. Bestehende Plugins müssen nichts tun.
  *Plugin SDK: `sdk.closeRecord()` removes a deleted record from the open records.*
- **Plugin-SDK: Hinweis auf Templates, die der Shop nicht kennt** (2026-12-24; `engine/Nuevo5/PluginSdk/Internal/ExtensionCheck.php`): `nuevo5:extension:check` gibt eine Warnung, wenn ein Plugin mit `extension.json` Templates in `Resources/views/` hat, aber `$autoloadViews` nicht setzt.
  *nuevo5:extension:check warns about templates without `$autoloadViews`.*

## CHANGELOG: Geändert
- **Plugin-SDK: Anleitung ergänzt** (2026-12-24; `docs/plugins/`, `docs/admin-api/plugins.md`, `CONTRIBUTING.md`, `docs/RELEASE-CHECKLISTE.md`, `.gitattributes`): wie Änderungen der Schnittstelle auffallen und wie oft wir sie anstreben, Webhooks wie im Beispiel. `docs/plugins/` liegt nur noch im Repository, nicht im Release-Archiv.
  *Plugin SDK: guide explains changes of the interface; docs/plugins/ is no longer part of the release archive.*
- **Systemprüfung: Abgeschaltete Webhooks öffnen die Seite „Webhooks“** (2026-12-24; `admin-app/src/features/system-check/`, `system-info/`, `admin-app/src/i18n/backgroundRuns.ts`): Steht die Hintergrundverarbeitung still, nennen die Hinweise auch die Webhooks.
  *System check: the finding about disabled webhooks links to their page.*

## CHANGELOG: Behoben
- **Neues Backend: Seite eines Datensatzes, den es nicht gibt** (2026-12-24; neu `admin-app/src/missingRecord.ts`, geändert `ShellLayout.vue`, `useRecordTabs.ts`, alle Detailseiten): Statt „Neuer Artikel“ mit „Ungespeicherte Änderungen“ steht dort „Diesen Datensatz gibt es nicht“ mit dem Weg zur Übersicht, und in „Offene Vorgänge“ bleibt kein Reiter zurück.
  *New backend: the page of a record that does not exist says so instead of looking like a new record.*
- **Cronjobs: alte Links und gespeicherte Ansichten** (2026-12-24; `admin-app/src/lists.ts`, `ResourceList.vue`, `CronjobsView.vue`): Eine Sortierung nach dem früheren Spaltennamen gilt für den angezeigten Namen.
  *Cron jobs: links and saved views with the former sort column keep working.*
