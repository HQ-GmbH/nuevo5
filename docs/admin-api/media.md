# Admin-API: Medien

Modul `media` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/media.yaml`](./openapi/media.yaml).

Medienverwaltung mit Alben, Papierkorb, Aufräumlauf und Vorschaubildern ([Seiten und Regeln](../backend/media.md)); dazu Medien suchen, auflösen und hochladen für alle Auswahlfelder des neuen Backends. `GET` und `POST /v1/articles/media` bleiben für die Artikelseite und nutzen denselben Dienst.

Ein Medium hat `mediaId`, `name`, `description`, `extension`, `type` (`IMAGE`, `VIDEO`, `MUSIC`, `PDF`, `ARCHIVE`, `MODEL`, `UNKNOWN`), `fileSize`, `width`, `height`, `albumId`, `album`, `created`, `url` (öffentliche Adresse), `path` und `previewPath` (Vorschau 140 × 140; beide relativ zur Installation und nur bei lokaler Medienablage) und `file` (der gespeicherte Pfad, z. B. `media/image/strandtuch.jpg`). Module, die Pfade speichern, vergleichen mit `file`.

## `GET /v1/media/schema` – Spalten der Medienliste

Angemeldet, Recht `mediamanager` / `read`. Schema wie bei allen Listen.

## `GET /v1/media` – Medienliste

Angemeldet, Recht `mediamanager` / `read`. Liste mit `limit`, `page`, `after`, `sort`, `filter` und `q` (Suche in Name und Beschreibung); neueste zuerst. Filter: `mediaId`, `name`, `description`, `extension`, `type`, `albumId`, `fileSize`, `created`. Medien im Papierkorb (Album `-13`) erscheinen nur mit einem Filter auf `albumId`.

```bash
curl -b cookies.txt 'https://shop.example/admin-api/v1/media?filter[type][eq]=IMAGE&filter[albumId][eq]=-1&q=strand'
```

## `GET /v1/media/resolve` – Medien zu gespeicherten Werten

Angemeldet, Recht `mediamanager` / `read`. Genau eines von beiden: `ids[]` (1 bis 100) oder `paths[]` (1 bis 20 Pfade zu je höchstens 500 Zeichen). Antwort: `data` mit `key` (der angefragte Wert) und `media`, dazu `missing` mit den Werten ohne Medium. Pfade werden nur mit der Datenbank verglichen, nie mit dem Dateisystem; Adressen anderer Server stehen in `missing`, auch wenn es hier eine Datei mit demselben Pfad gibt.

## `GET /v1/media/albums` – Albumbaum

Angemeldet, Recht `mediamanager` / `read`. Alle Alben mit `id`, `name`, `parentId`, `position`, `icon`, `mediaCount`, `trash` (Papierkorb) und `children`.

## `POST /v1/media` – Datei hochladen

Angemeldet, Recht `mediamanager` / `upload`; mit Sitzung zusätzlich `X-CSRF-Token`. `multipart/form-data` mit einer Datei in `file`, optional `albumId` (Standard `-10`, „Unsortiert“; der Papierkorb ist nicht erlaubt) und `accept` (`image` nimmt nur Bilder an, Standard `any`). Antwort `201` mit dem Medium. Es gelten die Prüfungen der Medienverwaltung: Dateiart und gesperrte Endungen (`extension`), Inhalt passend zur Endung (`content_type`), SVG ohne Skripte, Ereignis-Attribute und eingebettetes HTML (`active_content`), Upload-Limit von PHP (`413`).

`422` nennt `file` (`extension`, `not_image`, `content_type`, `active_content`), `albumId` (`invalid`, `not_found`) oder `accept` (`option`). `409` mit `album_missing`, wenn das Album während des Hochladens gelöscht wurde. Mehrere Dateien einzeln senden, damit jede ihren eigenen Fehler hat.

## `GET /v1/media/options` – Angaben für die Seiten

Angemeldet, Recht `mediamanager` / `read`. `attributes` (Freitextfelder von `s_media_attributes`), `maxUploadBytes` (Upload-Limit von PHP), `maxNameLength`, `maxTrash` und `maxMove` (Medien je Anfrage).

## `GET /v1/media/{id}` – Ein Medium

Angemeldet, Recht `mediamanager` / `read`. `media`, `thumbnails` (Adressen der Vorschaubilder in den Größen des Albums), `attributes` und `changed`. Wo ein Medium verwendet wird, beantwortet `GET /v1/usages/media?ids[]=…`.

## `PUT /v1/media/{id}` – Name, Beschreibung und Freitextfelder ändern

Angemeldet, Recht `mediamanager` / `update`, `X-CSRF-Token`. `changed` ist Pflicht (`409` mit `changed`, wenn jemand anders gespeichert hat; `force` überschreibt). Nicht gesendete Felder bleiben.

`name` ist der Name der Datei. Umlaute, Leerzeichen und Sonderzeichen werden ersetzt; die Antwort enthält den gespeicherten Namen. Ein neuer Name ändert die Adresse der Datei. Wird das Medium verwendet, kommt `409` mit `in_use` und `usages`, bis `acceptUsages` `true` ist. `409` mit `file_missing`, wenn die Datei fehlt; `422` mit `duplicate`, wenn es den Namen schon gibt.

```bash
curl -b cookies.txt -X PUT -H 'X-CSRF-Token: …' -H 'Content-Type: application/json' -d '{"changed":"h:…","description":"Rotes Strandtuch am Meer"}' https://shop.example/admin-api/v1/media/42
```

## `POST /v1/media/{id}/file` – Datei ersetzen

Angemeldet, Recht `mediamanager` / `update`, `X-CSRF-Token`. `multipart/form-data` mit `file`, `changed` und optional `acceptUsages` (`1`). Nur dieselbe Art von Datei (Bild für Bild). Mit derselben Endung bleibt die Adresse, sonst gilt `in_use` wie beim Namen. Fehler für `file`: `extension`, `media_type`, `content_type`, `active_content`, `duplicate`.

## `GET /v1/media/{id}/download` – Datei herunterladen

Angemeldet, Recht `mediamanager` / `read`. Immer als Anhang, nie zur Anzeige im Browser.

## `POST /v1/media/move` – In ein anderes Album verschieben

Angemeldet, Recht `mediamanager` / `update`, `X-CSRF-Token`. `mediaIds` (höchstens 20, weil Vorschaubilder entstehen) und `albumId` (nicht der Papierkorb). Holt Medien auch aus dem Papierkorb zurück. Antwort: `moved` und `failed` mit `code` `not_found`, `failed` oder `not_tried` (noch einmal senden).

## `POST /v1/media/trash` – In den Papierkorb legen

Angemeldet, Recht `mediamanager` / `delete`, `X-CSRF-Token`. `mediaIds` (höchstens 100) und `used`: `ask` (Standard) verschiebt nichts, wenn eines davon verwendet wird, und nennt die Stellen in `used`; `skip` lässt verwendete Medien liegen; `include` verschiebt alle. Dateien und Vorschaubilder bleiben erhalten, bis der Papierkorb geleert wird.

## `GET /v1/media/albums/{id}` – Ein Album mit Einstellungen

Angemeldet, Recht `mediamanager` / `read`. Alben des Systems haben negative Nummern (`system`).

## `POST /v1/media/albums` – Album anlegen

Angemeldet, Recht `mediamanager` / `create`, `X-CSRF-Token`. `name` ist Pflicht; `parentId`, `garbageCollectable`, `createThumbnails`, `thumbnailSizes` (`width`, `height`, je 1 bis 9999, höchstens 20 Größen), `thumbnailHighDpi`, `thumbnailQuality`, `thumbnailHighDpiQuality` (1 bis 100) und `icon` sind optional. Ein Unteralbum übernimmt nicht gesendete Einstellungen vom übergeordneten Album.

## `PUT /v1/media/albums/{id}` – Album ändern

Angemeldet, Recht `mediamanager` / `update`, `X-CSRF-Token`. Felder wie beim Anlegen ohne `parentId`, dazu `changed` und `force`. Vorhandene Vorschaubilder ändern sich erst mit `POST /v1/media/thumbnail-runs`.

## `PUT /v1/media/albums/{id}/position` – Album verschieben

Angemeldet, Recht `mediamanager` / `update`, `X-CSRF-Token`. `parentId` (`null`: oberste Ebene) und `previousId` (das Album davor, `null`: an den Anfang). `422` mit `cycle`, wenn das Album unter sich selbst läge.

## `DELETE /v1/media/albums/{id}` – Album löschen

Angemeldet, Recht `mediamanager` / `delete`, `X-CSRF-Token`. Die Medien kommen in das Album „Unsortiert“. `409` mit `system_album`, `has_children` oder, ohne `?force=1`, `has_media`.

## `POST /v1/media/cleanup-runs` – Unbenutzte Medien suchen

Angemeldet, Recht `mediamanager` / `delete`, `X-CSRF-Token`. Legt einen Lauf der [Hintergrundverarbeitung](./background-runs.md) an und ändert noch nichts.

- `{"type":"cleanup","albumIds":null}`: Medien aller Alben mit `garbageCollectable` (oder der genannten); sie kommen später in den Papierkorb.
- `{"type":"trash","mediaIds":null}`: Medien im Papierkorb (oder die genannten); sie werden später endgültig gelöscht.

Der Lauf durchsucht die ganze Datenbank (`searching`) und wartet dann auf die Bestätigung (`checked`). `409` mit `run_open` und `runId`, solange ein anderer Lauf arbeitet. Ein unbestätigtes älteres Ergebnis verfällt.

## `GET /v1/media/cleanup-runs` – Letzte Läufe

Angemeldet, Recht `mediamanager` / `read`. `limit` 1 bis 50, neueste zuerst.

## `GET /v1/media/cleanup-runs/{id}` – Ein Lauf

Angemeldet, Recht `mediamanager` / `read`. `status`, Fortschritt (`done`, `total`), `counts` und `undoable`.

## `GET /v1/media/cleanup-runs/{id}/items` – Medien eines Laufs

Angemeldet, Recht `mediamanager` / `read`. Filter `state`, `result` und `q` (Name), dazu `page` und `limit` (höchstens 200).

| `state` | Bedeutung |
|---|---|
| `unused` | keine Verwendung gefunden |
| `used` | verwendet; `source` nennt die Tabelle mit dem ersten Fund |
| `unsure` | der Dateiname lässt sich in Texten nicht sicher finden; gilt als verwendet |
| `recent` | heute oder gestern hochgeladen; bleibt liegen |

`result` nach der Bestätigung: `done`, `undone`, `used` (inzwischen verwendet), `changed` (inzwischen verschoben oder gelöscht), `failed`.

## `PUT /v1/media/cleanup-runs/{id}/selection` – Auswahl ändern

Angemeldet, Recht `mediamanager` / `delete`, `X-CSRF-Token`. `mediaIds` (höchstens 1000) und `selected`. Beim Aufräumen lassen sich nur unbenutzte Medien auswählen, im Papierkorb auch verwendete.

## `POST /v1/media/cleanup-runs/{id}/apply` – Auswahl bestätigen

Angemeldet, Recht `mediamanager` / `delete`, `X-CSRF-Token`. Der Lauf sucht noch einmal (`rechecking`); was inzwischen verwendet wird, bleibt. Danach verschiebt oder löscht er (`applying`, `done`). `409` mit `closed` oder `nothing_selected`, im Papierkorb wie schon beim Anlegen des Laufs auch mit `in_use`, wenn ein Plugin nicht sagen kann, ob es Medien noch braucht ([`plugin-check`](shared-records.md)).

## `POST /v1/media/cleanup-runs/{id}/undo` – Aufräumen rückgängig machen

Angemeldet, Recht `mediamanager` / `delete`, `X-CSRF-Token`. Bringt Medien, die noch im Papierkorb liegen, in ihre Alben zurück. `409` mit `closed` oder `not_undoable`.

## `POST /v1/media/cleanup-runs/{id}/cancel` – Lauf beenden

Angemeldet, Recht `mediamanager` / `delete`, `X-CSRF-Token`. Was schon erledigt ist, bleibt.

## `POST /v1/media/cleanup-runs/{id}/resume` – Angehaltenen Lauf fortsetzen

Angemeldet, Recht `mediamanager` / `delete`, `X-CSRF-Token`. Nach einem Stopp der Hintergrundverarbeitung (`backgroundError`), ab dann mit den Rechten des Aufrufers.

## `GET /v1/media/thumbnail-runs` – Letzte Läufe für Vorschaubilder

Angemeldet, Recht `mediamanager` / `read`. `limit` 1 bis 50.

## `POST /v1/media/thumbnail-runs` – Vorschaubilder eines Albums neu erzeugen

Angemeldet, Recht `mediamanager` / `update`, `X-CSRF-Token`. `albumId`. `422` mit `no_sizes`, wenn das Album keine Größen hat; `409` mit `run_open`. `counts.results.failed` zählt Bilder, für die es nicht ging.

## `POST /v1/media/thumbnail-runs/{id}/cancel` – Erzeugen abbrechen

Angemeldet, Recht `mediamanager` / `update`, `X-CSRF-Token`.
