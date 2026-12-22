# Medienverwaltung

Modul `media` des neuen Backends: Seiten „Medienverwaltung“ (`/media`) und „Unbenutzte Medien aufräumen“ (`/media/cleanup`). Endpunkte: [`../admin-api/media.md`](../admin-api/media.md). Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md), Läufe: [`background-runs.md`](./background-runs.md).

## Dateien

| Datei | Aufgabe |
|---|---|
| `engine/Nuevo5/Components/Media/MediaReferenceScanner.php` | sucht Verwendungen in der ganzen Datenbank |
| `engine/Nuevo5/AdminApi/Media/MediaRuns.php` | Läufe und ihre Medien (`s_nuevo5_media_runs`, `s_nuevo5_media_run_items`) |
| `engine/Nuevo5/AdminApi/Media/MediaBackgroundRunHandler.php` | arbeitet die Läufe ab, Typ `media` |
| `engine/Nuevo5/AdminApi/Media/AlbumEditor.php`, `MediaEditor.php` | Alben und einzelne Medien |
| `engine/Nuevo5/AdminApi/Media/SvgCheck.php` | weist SVG mit aktiven Inhalten ab |
| `admin-app/src/features/media/` | Seiten |

## Wann ein Medium als verwendet gilt

Der Suchlauf liest jede Tabelle der Datenbank, nicht nur eine Liste bekannter Stellen. Ausgenommen sind die Medientabellen selbst, Sitzungen, Protokolle und Statistiken. Ein Medium gilt als verwendet, wenn einer dieser Punkte zutrifft:

- **Dateiname in einem Text**: in jeder Spalte mit Text, auch in JSON, serialisierten Daten, Smarty-Tags und kodierten Adressen. Verglichen wird der Name ohne Ordner, Endung und Größe eines Vorschaubilds, ohne Groß- und Kleinschreibung. Haben zwei Medien denselben Namen, gelten beide als verwendet.
- **Nummer in einer Medienspalte**: Fremdschlüssel auf `s_media` und Spalten, die nach einem Medium heißen; dazu die Positionen des Ereignisses `Shopware_Collect_MediaPositions`.
- **Nummer in strukturierten Daten**: Schlüssel wie `mediaId` in JSON und serialisierten Daten, zum Beispiel in Einkaufswelten.
- **Freitextfelder** mit einem Medium, auch ihre Übersetzungen.
- **Medienfelder** von Einkaufswelten-Elementen, Einstellungen und Themes, auch wenn sie nur die Nummer speichern (`valueField: 'id'`).
- **Inhaltstypen** (`s_custom_*`): Felder für ein Medium oder mehrere, auch ihre Übersetzungen. Ist der Inhaltstyp nicht bekannt, etwa weil sein Plugin nicht aktiv ist, gilt jede Zahl der Tabelle als Nummer eines Mediums; ebenso bei einer Feldart, die ein Plugin ergänzt hat.

Im Zweifel bleibt ein Medium liegen:

- Dateinamen mit Leerzeichen, Umlauten oder anderen Sonderzeichen lassen sich in Texten nicht sicher finden (`unsure`).
- Medien von heute und gestern (`recent`): Sie können gerade für einen noch nicht gespeicherten Eintrag hochgeladen worden sein. `s_media.created` hat nur ein Datum.
- Vor dem Verschieben und Löschen sucht der Lauf noch einmal.
- Lässt sich ein Text nicht durchsuchen, hält der Lauf an, statt weiterzumachen.

Nicht geprüft werden Dateien von Themes und Plugins, andere Datenbanken und fremde Webseiten. Die Seite sagt das.

Ein Plugin mit eigenen Stellen muss nichts tun, wenn es Dateinamen speichert oder die Spalte nach dem Medium heißt. Sonst meldet es seine Spalte wie bisher über `Shopware_Collect_MediaPositions`.

`sw:media:cleanup` nutzt dieselbe Suche. Der Befehl fragt nicht nach und kennt die Ausnahme für neue Medien nicht.

## Ablauf eines Laufs

`searching` → `checked` (wartet auf den Benutzer) → `rechecking` → `applying` → `done`; aufgeräumte Medien lassen sich mit `undoing` → `undone` zurücklegen. Es arbeitet immer nur ein Lauf. Der Aufräumlauf legt Medien in den Papierkorb, nur der Lauf „Papierkorb leeren“ löscht. Medien im Papierkorb behalten Datei und Vorschaubilder und funktionieren im Shop weiter.

## Vergleich mit dem Ext-JS-Modul

- Löschen: Dort löscht der Knopf endgültig. Hier kommt ein Medium zuerst in den Papierkorb, vorher nennt die Seite die Verwendungen. Endgültig gelöscht wird nur aus dem Papierkorb, nach einer Suche und mit eingetipptem Bestätigungswort.
- Aufräumen: dort ohne Vorschau und ohne Rückweg, hier mit Liste, Auswahl und „Rückgängig machen“.
- Umbenennen ändert wie dort die Adresse der Datei; bei verwendeten Medien fragt die Seite vorher.
- Ersetzen: mit derselben Endung bleibt die Adresse. Die alte Datei wird erst gelöscht, wenn die neue gespeichert ist; scheitern nur die Vorschaubilder, bleibt die neue Datei.
- Vorschaubilder eines Albums entstehen im Hintergrund; fehlende Dateien halten den Lauf nicht an.
- Rechte `mediamanager`: `read`, `upload`, `create` (Alben), `update` (Medien, Alben, Verschieben, Ersetzen, Vorschaubilder), `delete` (Papierkorb, Aufräumen, Löschen, Alben löschen).
- Gespeichert und gelöscht wird über die Modelle, damit Ereignisse und Dateien stimmen. Ausnahme: Der Papierkorb setzt wie der Kern nur das Album, damit keine Vorschaubilder verloren gehen.
- HTTP-Cache: Wird ein verwendetes Medium umbenannt, beschrieben oder als Bild in ein anderes Album verschoben, wird er geleert, weil Shopseiten Adresse, Alternativtext und Vorschaubilder enthalten.
- Ansicht und Dateien pro Seite merkt sich der Browser, nicht das Benutzerkonto.
- Nicht übernommen: mehrere Dateien in einem Fenster ersetzen (nur einzeln), Medien mit der Maus auf ein Album ziehen (stattdessen „Verschieben“) und die Einstellung der Kachelgröße.
