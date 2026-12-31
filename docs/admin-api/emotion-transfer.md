# Admin-API: Vorlagen, Export und Import von Einkaufswelten

Modul `emotion-transfer` der [Admin-API](./README.md). Anmeldung, Rechte und Fehler: [`README.md`](./README.md). Maschinenlesbar: [`openapi/emotion-transfer.yaml`](./openapi/emotion-transfer.yaml). Regeln und Dateiformat: [`../backend/emotion-transfer.md`](../backend/emotion-transfer.md). Einkaufswelten selbst: [`emotions.md`](./emotions.md).

Alle Endpunkte brauchen die Ressource `emotion`; bei schreibenden Aufrufen mit Sitzung zusätzlich `X-CSRF-Token`.

## `GET /v1/emotion-presets` – Liste

Recht `read`. Eigene Vorlagen zuerst, danach die aus Plugins; ohne Seiten. `q` sucht in Name und Beschreibung, `usable=1` nennt nur verwendbare, `usable=0` nur die anderen.

```json
{"data": [{
  "id": 3, "name": "startseite", "label": "Startseite", "description": "", "thumbnail": "/media/…", "thumbnailPath": "media/image/start.jpg",
  "preview": null, "previewPath": null, "custom": true, "premium": false, "assetsImported": true,
  "requiredPlugins": [{"name": "Beispiel", "label": "Beispiel", "version": "1.0.0", "status": "ok"}], "usable": true, "editable": true
}]}
```

`status` eines Plugins: `ok`, `missing`, `inactive`, `outdated`. Name und Beschreibung stehen in der Sprache des Benutzers, sonst auf Deutsch, sonst im ersten Text.

## `GET /v1/emotion-presets/{id}` – Eine Vorlage

Recht `read`. Dazu `translations` (Texte je Sprache) und `changed` für die nächste Änderung.

## `POST /v1/emotion-presets` – Einkaufswelt als Vorlage speichern

Recht `create`. Antwort `201` wie bei „Eine Vorlage“.

```json
{"label": "Startseite", "description": "", "thumbnail": "media/image/start.jpg", "source": {"emotionId": 12}}
```

- `source.draft` nimmt einen Bearbeitungsstand in der Form von `PUT /v1/emotions/{id}`. Die Einkaufswelt ändert sich in keinem Fall.
- `422` mit `label` / `exists`, wenn es den Namen gibt. `thumbnail` und `preview` sind Bilder der Medienverwaltung.

## `PUT /v1/emotion-presets/{id}` – Ändern oder überschreiben

Recht `update`. Nur gesendete Felder ändern sich; mit `source` wird der Inhalt ersetzt. `409`, wenn `changed` veraltet ist und `force` fehlt, `409` mit `protected` bei Vorlagen aus Plugins. Der technische Name bleibt.

## `DELETE /v1/emotion-presets/{id}` – Löschen

Recht `delete`. Damit erstellte Einkaufswelten bleiben. `409` mit `protected` bei Vorlagen aus Plugins.

## `POST /v1/emotion-presets/{id}/assets` – Bilder übernehmen

Recht `create`. Nur nötig, solange `assetsImported` `false` ist. Übernimmt die Bilder und Videos des nächsten Elements in die Medienverwaltung; wiederholen, bis `finished` `true` ist.

```json
{"done": 2, "total": 5, "finished": false}
```

`409`: `busy` (eine andere Anfrage arbeitet daran), `assets_failed` (eine Datei ist nicht lesbar).

## `GET /v1/emotion-presets/{id}/draft` – Inhalt für eine neue Einkaufswelt

Recht `read`. Liefert `settings`, `autofill` und `elements` in der Form von `POST /v1/emotions`, dazu `media` und `warnings`. Speichert nichts.

`409`: `plugins_missing` mit `plugins` und `components`, `assets_open` (erst die Bilder übernehmen), `preset_invalid`.

## `POST /v1/emotions/{id}/export` – ZIP-Datei

Recht `read`. Antwort ist die Datei. Fehlen Bilder oder Videos, `409` mit `media_missing`, den Pfaden in `media` (höchstens 50) und der Anzahl in `mediaCount`; mit `{"skipMissing": true}` entsteht die Datei ohne sie.

## `POST /v1/emotion-imports` – Datei hochladen und prüfen

Recht `create`. `multipart/form-data` mit dem Feld `file`, höchstens 100 MB. Schreibt noch nichts in den Shop. Antwort `201`:

```json
{
  "id": 7, "status": "checked", "fileName": "startseite.zip", "name": "Startseite", "landingPage": false, "elementCount": 12, "assetCount": 9,
  "plugins": [], "components": {"missing": []},
  "translations": [{"key": "t0", "locale": "en_GB", "shopName": "English", "suggestedShopId": 2}],
  "shops": [{"id": 2, "name": "English", "locale": "en_GB"}],
  "startable": true, "warnings": [{"code": "reference_missing", "element": 3, "key": "e2", "component": "Artikel", "fields": ["Artikel"]}],
  "done": 0, "total": 13, "emotionId": null, "mediaCount": 0, "background": false, "backgroundError": null,
  "createdAt": "2026-12-22 10:00:00", "finishedAt": null
}
```

`422` mit `code: archive_invalid`: unsichere oder beschädigte ZIP-Datei, `archive` nennt den Grund. `422` für `file`: `format` (keine exportierte Einkaufswelt), `asset_invalid` (etwas anderes als Bilder und Videos, Namen in `assets`). `413`: zu groß.

## `GET /v1/emotion-imports` – Eigene laufende Importe

Recht `create`. Nur Importe des Benutzers oder Zugriffsschlüssels, die gestartet und noch nicht fertig sind, die neuesten 20: `id`, `fileName`, `name`, `done`, `total`, `createdAt`.

## `GET /v1/emotion-imports/{id}` – Stand

Recht `create`, nur für den Benutzer oder Zugriffsschlüssel, der die Datei hochgeladen hat; für andere `404`. `status`: `checked`, `running`, `done`, `failed`. Nach dem Start entfallen die Angaben zur Datei.

## `POST /v1/emotion-imports/{id}/start` – Import starten

Recht `create`.

```json
{"name": "Startseite", "translationShops": {"t0": 2}, "landingPage": false, "categoryIds": [5], "shopIds": []}
```

- Jede Übersetzung der Datei muss in `translationShops` stehen, `null` lässt sie weg. Derselbe Shop zweimal: `422` mit `duplicate`.
- `categoryIds` darf leer bleiben: Die neue Einkaufswelt ist immer inaktiv.
- Kleine Dateien sind mit der Antwort fertig, andere laufen im Hintergrund weiter (Stand auch über `GET /v1/background-runs/emotion_import/{id}`, nur für den, der den Import gestartet hat).
- `409`: `plugins_missing`, `closed` (schon gestartet), `busy`.

## `DELETE /v1/emotion-imports/{id}` – Abbrechen oder entfernen

Recht `create`. Löscht die Dateien des Imports. Eine erstellte Einkaufswelt und übernommene Medien bleiben. Läuft gerade ein Schritt, wartet der Aufruf bis zu 15 Sekunden auf dessen Ende, danach `409` mit `busy`.

## Hinweise in `warnings`

| `code` | Bedeutung |
|---|---|
| `reference_removed` | Customer Streams oder Ersatzwelten wurden weggelassen (`names`) |
| `setting_replaced` | Wert nicht möglich, Vorgabe gesetzt (`names`) |
| `field_missing` | Das Element hat dieses Feld hier nicht (`fields`) |
| `field_unsupported` | Diesen Wert setzt nur das Plugin des Elements |
| `asset_missing` | Bild oder Video fehlt, das Feld ist leer |
| `reference_missing` | Artikel, Kategorie usw. gibt es hier nicht; der Wert bleibt stehen |
| `value_invalid` | Liste nicht lesbar, das Feld ist leer (`fields`) |
| `characters_removed` | Emojis und andere Zeichen entfernt, die der Shop nicht speichern kann: in Feldern eines Elements (`fields`), im Namen (`name`, nur in der Prüfung eines Imports), in Einstellungen oder in der Übersetzung eines Shops (`names`) |
| `autofill_skipped`, `autofill_sources_missing`, `autofill_sorting_missing` | Freie Flächen: Einstellung nicht lesbar, Quelle oder Sortierung fehlt |

`element` zählt ab 1, `key` ist der Schlüssel im Entwurf. Ein fertiger Import nennt auch die Hinweise des Speicherns ([`emotions.md`](./emotions.md)).
