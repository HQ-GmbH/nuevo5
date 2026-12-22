# Medienverwaltung im neuen Backend

## CHANGELOG: Hinzugefügt
- **Medienverwaltung im neuen Backend** (2026-12-22; neu `admin-app/src/features/media/`, `engine/Nuevo5/AdminApi/Media/`, `engine/Nuevo5/AdminApi/Controller/MediaAlbumController.php`, `MediaDetailController.php`, `MediaRunController.php`, `_sql/migrations/3201-media-runs.php`): Alben mit Einstellungen, Suche, Hochladen, Bearbeiten, Ersetzen, Verschieben, Papierkorb und Vorschaubilder; Export der Liste. Das klassische Modul bleibt erreichbar.
  *New backend: media manager with albums, trash, replacing files and thumbnails.*
- **Unbenutzte Medien aufräumen mit Vorschau** (2026-12-22; neu `engine/Nuevo5/Components/Media/MediaReferenceScanner.php`): Der Lauf durchsucht die ganze Datenbank, zeigt das Ergebnis und legt nur bestätigte Medien in den Papierkorb. Das lässt sich rückgängig machen.
  *Clean-up of unused media with a preview, confirmation and undo.*

## CHANGELOG: Geändert
- **`sw:media:cleanup` findet mehr Verwendungen** (2026-12-22; `engine/Shopware/Bundle/MediaBundle/GarbageCollector.php`, `GarbageCollectorFactory.php`): Der Befehl prüft jetzt auch Inhaltstypen, Freitextfelder, Übersetzungen, Textbausteine, E-Mail-Vorlagen, Einstellungen und Plugin-Tabellen. Medien, deren Dateiname sich nicht sicher suchen lässt, bleiben liegen. Der Befehl braucht dadurch länger.
  *`sw:media:cleanup` searches the whole database for uses.*
- **Verwendungen von Medien vollständiger** (2026-12-22; `engine/Nuevo5/AdminApi/Usage/MediaUsages.php`): auch Inhaltstypen, Blog, Newsletter-Banner, Varianten-Gruppen, Zahlungs- und Versandarten, Textbausteine und Übersetzungen.
  *Usage check of media covers more places.*

## CHANGELOG: Sicherheit und Datenschutz
- **SVG-Dateien mit aktiven Inhalten werden abgewiesen** (2026-12-22; neu `engine/Nuevo5/AdminApi/Media/SvgCheck.php`): Hochladen und Ersetzen im neuen Backend nehmen keine SVG-Dateien mit Skripten, Ereignis-Attributen oder eingebettetem HTML an.
  *The new backend refuses SVG files with active content.*

## CHANGELOG: Behoben
- **Ersetzen von Medien verliert die alte Datei nicht mehr bei einem Fehler** (2026-12-22; `engine/Shopware/Bundle/MediaBundle/MediaReplaceService.php`): Die alte Datei wird erst gelöscht, wenn die neue gespeichert ist, auch wenn sich keine Vorschaubilder erzeugen lassen. Bei einer anderen Endung bleiben keine alten Vorschaubilder zurück.
  *Replacing a medium deletes the old file only after the new one is stored.*

## FEATURELISTE: Backend
| Medienverwaltung im neuen Backend: Alben, Papierkorb, Ersetzen, Vorschaubilder | in Arbeit | Betreiber | 2026-12-22 | [Medienverwaltung](docs/handbuch/STICHPUNKTE.md#medienverwaltung) |
| Unbenutzte Medien aufräumen: Suche in der ganzen Datenbank, Vorschau, Bestätigung, Rückgängig | in Arbeit | Betreiber | 2026-12-22 | [Medienverwaltung](docs/handbuch/STICHPUNKTE.md#medienverwaltung) |

## HANDBUCH: Betreiberinnen und Betreiber
### Medienverwaltung
- Wo: neues Backend, Inhalte > Medien. Links die Alben, rechts die Dateien als Kacheln oder Liste.
- Hochladen: Album öffnen, „Hochladen“, Dateien wählen oder in das Feld ziehen. Ohne Album kommen sie nach „Unsortiert“.
- Datei ändern: anklicken. Beschreibung, Freitextfelder und Name; darunter steht, wo die Datei verwendet wird. Ein neuer Name ändert die Adresse der Datei.
- Ersetzen: Mit derselben Endung bleiben Adresse und alle Verwendungen gleich. Das alte Bild kann noch eine Weile in Zwischenspeichern stehen.
- Papierkorb: Gelöschte Dateien liegen zuerst dort und funktionieren im Shop weiter. „Wiederherstellen“ bringt sie zurück. „Papierkorb leeren“ prüft jede Datei und löscht erst nach Eingabe des Bestätigungsworts.
- Aufräumen: „Unbenutzte Medien suchen“ ändert nichts, sondern zeigt eine Liste. Erst die Bestätigung verschiebt in den Papierkorb; „Rückgängig machen“ legt alles zurück.
- Beim Aufräumen nicht geprüft: Theme-Dateien, Dateien von Plugins und fremde Webseiten. Alben mit solchen Bildern in den Album-Einstellungen vom Aufräumen ausnehmen.
- Vorschaubilder: Größen je Album in den Album-Einstellungen. Nach einer Änderung „Vorschaubilder neu erzeugen“, sonst gelten sie nur für neue Bilder.
- Voraussetzung: Hintergrundverarbeitung (Cronjob) für Aufräumen, Papierkorb leeren und Vorschaubilder.
- Rechte: Medienverwaltung mit Lesen, Hochladen, Anlegen, Ändern und Löschen.
- Code: `docs/backend/media.md`, `docs/admin-api/media.md`.

## HANDBUCH: Entwicklung und Betrieb
### Verwendungen von Medien für Plugins
- Der Aufräumlauf durchsucht alle Tabellen nach Dateinamen und alle Spalten, die nach einem Medium heißen. Speichert ein Plugin Nummern von Medien in einer anders benannten Spalte, meldet es sie über `Shopware_Collect_MediaPositions`.
- `sw:media:cleanup` nutzt dieselbe Suche, verschiebt aber ohne Rückfrage. Bei großen Datenbanken außerhalb der Hauptzeiten ausführen.
