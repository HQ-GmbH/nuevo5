# Admin-API: Medien

Modul `media` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/media.yaml`](./openapi/media.yaml).

Medien suchen, auflösen und hochladen, für alle Auswahlfelder des neuen Backends. `GET` und `POST /v1/articles/media` bleiben für die Artikelseite und nutzen denselben Dienst.

Ein Medium hat `mediaId`, `name`, `description`, `extension`, `type` (`IMAGE`, `VIDEO`, `MUSIC`, `PDF`, `ARCHIVE`, `MODEL`, `UNKNOWN`), `fileSize`, `width`, `height`, `albumId`, `album`, `created`, `url` (öffentliche Adresse), `path` und `previewPath` (Vorschau 140 × 140; beide relativ zur Installation und nur bei lokaler Medienablage) und `file` (der gespeicherte Pfad, z. B. `media/image/strandtuch.jpg`). Module, die Pfade speichern, vergleichen mit `file`.

## `GET /v1/media/schema` – Spalten der Medienliste

Angemeldet, Recht `mediamanager` / `read`. Schema wie bei allen Listen.

## `GET /v1/media` – Medienliste

Angemeldet, Recht `mediamanager` / `read`. Liste mit `limit`, `page`, `after`, `sort`, `filter` und `q` (Suche im Namen); neueste zuerst. Filter: `mediaId`, `name`, `extension`, `type`, `albumId`, `fileSize`, `created`. Medien im Papierkorb (Album `-13`) erscheinen nur mit einem Filter auf `albumId`.

```bash
curl -b cookies.txt 'https://shop.example/admin-api/v1/media?filter[type][eq]=IMAGE&filter[albumId][eq]=-1&q=strand'
```

## `GET /v1/media/resolve` – Medien zu gespeicherten Werten

Angemeldet, Recht `mediamanager` / `read`. Genau eines von beiden: `ids[]` (1 bis 100) oder `paths[]` (1 bis 20 Pfade zu je höchstens 500 Zeichen). Antwort: `data` mit `key` (der angefragte Wert) und `media`, dazu `missing` mit den Werten ohne Medium. Pfade werden nur mit der Datenbank verglichen, nie mit dem Dateisystem; Adressen anderer Server stehen in `missing`, auch wenn es hier eine Datei mit demselben Pfad gibt.

## `GET /v1/media/albums` – Albumbaum

Angemeldet, Recht `mediamanager` / `read`. Alle Alben mit `id`, `name`, `parentId`, `position`, `icon`, `mediaCount`, `trash` (Papierkorb) und `children`.

## `POST /v1/media` – Datei hochladen

Angemeldet, Recht `mediamanager` / `upload`; mit Sitzung zusätzlich `X-CSRF-Token`. `multipart/form-data` mit einer Datei in `file`, optional `albumId` (Standard `-10`, „Unsortiert“; der Papierkorb ist nicht erlaubt) und `accept` (`image` nimmt nur Bilder an, Standard `any`). Antwort `201` mit dem Medium. Es gelten die Prüfungen der Medienverwaltung: Dateiart und gesperrte Endungen (`extension`), Inhalt passend zur Endung (`content_type`), Upload-Limit von PHP (`413`).

`422` nennt `file` (`extension`, `not_image`, `content_type`), `albumId` (`invalid`, `not_found`) oder `accept` (`option`). `409` mit `album_missing`, wenn das Album während des Hochladens gelöscht wurde. Mehrere Dateien einzeln senden, damit jede ihren eigenen Fehler hat.
