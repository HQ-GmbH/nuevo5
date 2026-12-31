# Einkaufswelten, Startseite und „Plugin anpassen“

## CHANGELOG: Hinzugefügt
- **„Plugin anpassen“: große Plugins im Hintergrund** (2026-12-31; neu `engine/Nuevo5/AdminApi/PluginMigration/PluginMigrationRuns.php`, `_sql/migrations/3371-plugin-migration-runs.php`; geändert `engine/Nuevo5/PluginMigration/Job/`, `Scanner/PluginScanner.php`, `Fix/PluginFixer.php`, `Migration/PluginWriter.php`, `Report/ScanReport.php`, `engine/Nuevo5/AdminApi/Controller/PluginMigrationController.php`, `admin-app/src/features/plugins/`): Prüfung und Umbau, die länger als etwa 15 Sekunden dauern, laufen mit Fortschritt im Hintergrund weiter; die Seite darf geschlossen werden. Ein Abbruch hinterlässt keinen halben Stand, die frühere angepasste Kopie bleibt erhalten. Der Vergleich prüft das Plugin nicht noch einmal. Plugins, deren Dateien nicht in UTF-8 geschrieben sind, brechen die Prüfung nicht mehr ab.
  *"Adapt plugin": checking and adapting a large plugin goes on in the background with its progress, and the page can be closed. Cancelling leaves nothing half done and keeps the earlier copy. Plugins that are not written in UTF-8 no longer end the check.*
- **Kachel „Gefragt und ausverkauft“ auf der Startseite** (2026-12-31; neu `engine/Nuevo5/AdminApi/Dashboard/Tile/DemandTile.php`, `admin-app/src/features/dashboard/tiles/DemandTile.vue`, `_sql/migrations/3370-notification-index.php`): zeigt die ausverkauften Artikel, für die die meisten Benachrichtigungen warten, ohne Kundendaten. Sie ist ausgeblendet, bis du sie über „Startseite anpassen“ einschaltest.
  *Dashboard tile with the sold-out items most customers wait for, without customer data; hidden until chosen.*

## CHANGELOG: Geändert
- **Einkaufswelten: Konflikt nennt, wer geändert hat** (2026-12-31; `engine/Nuevo5/AdminApi/Emotion/`, `engine/Shopware/Controllers/Backend/Emotion.php`, `admin-app/src/features/emotions/`, `admin-app/src/features/emotion-designer/`): sofern bekannt und nur, wenn du Benutzer oder das Protokoll sehen darfst.
  *Shopping worlds: the conflict names who made the other change, if known and if you may see users or the log.*
- **Einkaufswelten: „Meine Fassung als Kopie“ mit alten Links** (2026-12-31; neu `engine/Nuevo5/AdminApi/Emotion/EmotionOldLinks.php`): Links, die heute nicht mehr erlaubt sind, werden in der Kopie geleert und genannt. Die Prüfung der Links bleibt unverändert.
  *Shopping worlds: "My version as a copy" empties and names links that are no longer allowed; the check itself is unchanged.*
- **Fortschritt eines Imports von Einkaufswelten** (2026-12-31; neu `engine/Nuevo5/AdminApi/Runs/OwnedRunProgress.php`, geändert `engine/Nuevo5/AdminApi/Controller/BackgroundRunController.php`): sieht nur noch, wer ihn gestartet hat.
  *The progress of an import of shopping worlds is only visible to the user who started it.*
- **„Plugin anpassen“: anonyme Klassen** (2026-12-31; `engine/Nuevo5/PluginMigration/Scanner/Php/`, `Fix/Fixer/DynamicPropertiesFixer.php`): Klassen ohne Namen, die geänderte Kernklassen erweitern, werden wie benannte gemeldet und umgebaut.
  *"Adapt plugin": anonymous classes that extend changed core classes are reported and adapted like named ones.*

## CHANGELOG: Behoben
- **Hintergrundverarbeitung geht nach einem harten Abbruch weiter** (2026-12-31; neu `_sql/migrations/3372-background-run-starts.php`, geändert `engine/Nuevo5/AdminApi/Runs/BackgroundRuns.php`, `engine/Nuevo5/Components/Cron/CronjobRuns.php`, `engine/Library/Enlight/Components/Cron/Adapter/DBAL.php`): Fehlte PHP Speicher oder Laufzeit, blieb der Cronjob bis zum Freigeben von Hand stehen, und mit ihm Importe, Exporte, Massenänderungen und Webhooks. Jetzt macht der nächste Aufruf weiter; ein Lauf, der PHP immer wieder beendet, wird angehalten und nennt den Grund.
  *Background processing goes on by itself after PHP ran out of memory or time; a run that ends PHP again and again is stopped with its reason.*
- **Fortschritt eines abgebrochenen Laufs** (2026-12-31; `admin-app/src/components/RunProgress.vue`, `admin-app/src/features/plugins/PluginMigrationView.vue`): Ein zweiter offener Tab zeigt „Abgebrochen“ statt eines Ladefehlers.
  *A second open tab shows a cancelled run as cancelled instead of a loading error.*
- **Bannerflächen ohne Link** (2026-12-31; `themes/Frontend/Bare/widgets/emotion/components/component_banner.tpl`): sind nicht mehr anklickbar; vorher lud ein Klick die Seite neu.
  *Banner areas without a link are no longer clickable; a click used to reload the page.*

## FEATURELISTE: Backend
| Startseite: Kachel „Gefragt und ausverkauft“ mit den am häufigsten nachgefragten ausverkauften Artikeln (abwählbar, ohne Kundendaten) | fertig (Vorabversion) | Betreiber | 2026-12-31 | [Startseite](docs/handbuch/STICHPUNKTE.md#startseite) |
<!-- ersetzt: Plugin-Migrationstool im neuen Backend (Seite „Plugin anpassen“) -->
| Plugin-Migrationstool im neuen Backend (Seite „Plugin anpassen“) und über die Admin-API: Shopware-5-Plugin als ZIP hochladen, Bericht, Zustimmung des Herstellers, Vergleich, angepasstes Plugin als ZIP herunterladen oder direkt im Testshop installieren und aktivieren (vorhandene Plugins werden nie überschrieben); große Plugins im Hintergrund mit Fortschritt und Abbruch; standardmäßig aus (Schalter in `config.php`), nur Administratoren | fertig (M1c1–M1c4) | Betreiber, Plugin-Anbieter | 2026-12-31 | [Plugin anpassen](docs/handbuch/plugin-anpassen.md) |

## HANDBUCH: Betreiberinnen und Betreiber
### Startseite des neuen Backends
- „Gefragt und ausverkauft“: die fünf ausverkauften Artikel, auf die am meisten Kundschaft wartet, aus den Benachrichtigungen „wieder verfügbar“. Der Link führt zur vollständigen Liste. Die Kachel ist zunächst ausgeblendet; „Startseite anpassen“ schaltet sie ein. Sie braucht das Leserecht für Benachrichtigungen.

### Einkaufswelten im neuen Backend
- Hat jemand die Einkaufswelt inzwischen geändert, nennt die Meldung Zeit und Namen. Den Namen siehst du nur, wenn du Benutzer oder das Protokoll sehen darfst, sonst nur die Zeit.
- „Meine Fassung als Kopie“ übernimmt alte Links nicht, die heute nicht mehr erlaubt sind. Die Meldung nennt die Elemente und die Links; trage dort gültige ein.

### Hintergrundverarbeitung (Massenbearbeitung, Import, Export)
- Bricht PHP mitten in der Arbeit ab (zu wenig Speicher oder Laufzeit), macht der nächste Aufruf des Cronjobs von selbst weiter. Passiert das beim selben Lauf mehrmals hintereinander, hält er an und nennt den Grund; die anderen Läufe gehen weiter.

## HANDBUCH: Plugin-Anbieter
### Plugin-Migrationstool
- Große Plugins (Stand 31.12.2026): Was in der Anfrage nicht in etwa 15 Sekunden fertig wird, übernimmt die Hintergrundverarbeitung (Lauf `plugin_migration`, Cronjob oder `nuevo5:runs:work`). Die Seite zeigt den Fortschritt und lässt sich schließen. Einzelheiten: `docs/backend/plugin-migration.md`.
- Anonyme Klassen (Stand 31.12.2026): werden wie benannte geprüft und umgebaut, auch über Variablen, denen sie zugewiesen sind.
