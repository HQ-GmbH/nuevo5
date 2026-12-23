# Einkaufswelten: Vorlagen, Export und Import

Vorlagen liegen in `s_emotion_presets`, Dateien sind ZIP-Archive. Beide enthalten denselben Aufbau, den `EmotionToPresetDataTransformer` erzeugt. Das klassische Modul liest unsere Dateien und Vorlagen, und wir lesen seine. Endpunkte: [`../admin-api/emotion-transfer.md`](../admin-api/emotion-transfer.md).

## Aufbau

| Datei | Aufgabe |
|---|---|
| `EmotionPresets`, `EmotionPresetImage` | Vorlagen lesen, speichern, löschen; Bilder schrittweise übernehmen |
| `EmotionPresetSource` | Inhalt einer Vorlage aus der gespeicherten Einkaufswelt oder einem Bearbeitungsstand |
| `EmotionPresetData` | liest den Aufbau für diesen Shop: Namen statt IDs, Hinweise, Entwurf oder Speicherplan |
| `EmotionPlugins` | Stand der benötigten Plugins |
| `EmotionExport` | prüft fehlende Medien, liefert die Datei als Datenstrom |
| `EmotionImportPackage` | entpackt und prüft eine Datei |
| `EmotionImportRuns` | Import als Hintergrundlauf (`emotion_import`), Tabelle `s_nuevo5_emotion_import_runs` (Migration 3232) |
| `EmotionImportCleanupSubscriber` | Cronjob `Nuevo5EmotionImportCleanup`, stündlich |
| `Nuevo5\Components\Emotion\AutofillTransfer` | freie Flächen: Quellen mit Namen speichern und im Zielshop wiederfinden |
| `admin-app/src/features/emotion-transfer/` | Seiten „Vorlagen“ und „Importieren“, Dialoge |

Die Klassen ohne Pfad liegen in `Nuevo5\AdminApi\Emotion`.

## Regeln für Vorlagen

- Ausgeblendete Vorlagen (`hidden`) gehören zu einem Export oder Import und sind über die API nicht zu finden.
- Das Verwenden einer Vorlage ändert sie nicht. Das klassische Modul schreibt dagegen IDs dieses Shops hinein; solche Vorlagen werden ebenfalls gelesen.
- Customer Streams und Ersatzwelten werden nicht übernommen, eine unbekannte Template-ID wird zu 1.
- Verweise auf Artikel und Kategorien bleiben auch dann stehen, wenn es sie nicht gibt; ein Hinweis nennt sie.
- Vorlagen enthalten keine Übersetzungen der Elemente.
- Listen (`json`), die der Shop nicht lesen kann, werden geleert (`value_invalid`). Emojis und andere Zeichen, die die Tabellen nicht aufnehmen, entfallen (`characters_removed`). Beides gilt auch für den Import und bricht ihn nicht ab.

Beim Verwenden legt die Oberfläche die Einkaufswelt über `POST /emotions` an. Lehnt der Server nur Elemente ab, etwa weil ein Link fehlt, entsteht sie ohne Elemente, und der Designer setzt die Vorlage ein (`?preset=<ID>`). Die Einstellung der freien Flächen ist auch dann schon gespeichert. „Vorlage wählen“ im leeren Raster übernimmt Aufbau und Elemente, nicht die freien Flächen und andere Einstellungen. Das Einsetzen im Designer braucht `update` und, für die Medien der Vorlage, `create`. Fehlt eines davon, bleibt die Einkaufswelt leer; Dialog und Designer sagen das.

„Beginnen mit einer Vorlage“ beim Anlegen übergibt Name, Ort und Vorlage an denselben Dialog (`UsePresetDialog`, `start`), der dann sofort erstellt.

## Dateiformat

`emotion.json` enthält `requiredPlugins`, `emotionTranslations` und `presetData`, die Medien liegen in `images/`. Gegenüber dem klassischen Format gibt es zwei zusätzliche Angaben, die andere Systeme übergehen:

- `presetData.autofill`: Einstellungen der freien Flächen. Jede Quelle nennt neben der ID den Namen des Streams, den Pfad der Kategorie und die Bezeichnung der Sortierung.
- `presetData.syncData.nuevo5Media`: Medien in Feldern ohne eigene Übernahme-Klasse, etwa das Vorschaubild eines YouTube-Videos.

Bilder innerhalb von HTML-Texten sind nicht enthalten. Fehlende Dateien stehen nicht in `syncData.assets`.

## Freie Flächen

Eine Quelle passt, wenn ID und Name übereinstimmen, sonst gilt der einzige Datensatz mit diesem Namen. Findet sich eine Quelle nicht, bleibt die Einstellung erhalten, ist aber ausgeschaltet. Das klassische Modul übergeht die Angabe beim Verwenden einer Vorlage und beim Import.

## Import

1. **Hochladen:** Entpacken in ein eigenes Verzeichnis unter `plugin_management.directory`, Prüfung von Aufbau, Plugins, Medien und Übersetzungen. Medien werden nur aus `images/` der Datei gelesen, andere Angaben gelten als fehlend.
2. **Start:** je Schritt die Medien eines Elements, zusammen mit dem Fortschritt in einer Transaktion.
3. **Letzter Schritt:** Einkaufswelt, Elemente und Übersetzungen in einer Transaktion, immer inaktiv.

Bricht PHP in einem Schritt ab (Speicher, Laufzeit), wird er höchstens dreimal begonnen; danach endet der Lauf mit `aborted` und hält andere Läufe nicht auf. Schlägt ein Schritt fehl, entsteht keine Einkaufswelt; bereits übernommene Medien bleiben und werden im Lauf gezählt. Dateien und die ausgeblendete Vorlage werden nach dem Ende gelöscht. Nicht gestartete Dateien verschwinden nach 24 Stunden, abgeschlossene Läufe nach 30 Tagen.

Die Importseite zeigt eigene laufende Importe, damit man sie nach dem Verlassen der Seite wiederfindet.

Grenzen: Datei 100 MB, 1000 Einträge, 300 MB entpackt, `emotion.json` 8 MB, 1000 Elemente.
