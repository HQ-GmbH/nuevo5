# Admin-API: Einkaufswelten und Templates

Modul `emotions` der [Admin-API](./README.md). Anmeldung, Rechte und Fehler: [`README.md`](./README.md). Maschinenlesbar: [`openapi/emotions.yaml`](./openapi/emotions.yaml). Entscheidungen: [`../backend/emotions.md`](../backend/emotions.md); Formulare der Elemente: [`../backend/emotion-elements-content.md`](../backend/emotion-elements-content.md).

Rechte wie im klassischen Modul, Ressource `emotion`: `read`, `create`, `update`, `delete`. Übersetzungen von Name und SEO-Texten laufen über [`/v1/translations/emotion/…`](./shared-records.md), die Verwendungen auch über `/v1/usages/emotion` und `/v1/usages/emotion-template`. Für die Texte der Elemente gibt es [eigene Endpunkte](#get-v1emotionsidelementselementidtranslationsshopid--übersetzung-eines-elements).

## `GET /v1/emotions` – Liste

Angemeldet, Recht `emotion` / `read`. Liste nach den Regeln unter „Listen“, Standard `-modifiedAt`; exportierbar. Vorschaukopien fehlen. Suche in den Namen der Einkaufswelten und ihrer Kategorien.

| Filter | Bedeutung |
|---|---|
| `active`, `landingPage`, `position`, `modifiedAt`, `validFrom`, `validTo`, `mode`, `listingVisibility`, `template` | wie in der Zeile; auch zum Sortieren |
| `state` | `active`, `inactive`, `scheduled` (Beginn in der Zukunft), `expired` |
| `master` | Landingpages, denen andere untergeordnet sein können |
| `parentId` | untergeordnete Landingpages |
| `templateId`, `device` (0 bis 4) | Template, Ansicht |
| `categoryId` | auch Einkaufswelten der Unterkategorien |
| `categoryName` | Name einer zugeordneten Kategorie |
| `shopId` | wo die Einkaufswelt erscheint: ohne Zuordnung in jedem Shop, eine Landingpage in keinem; untergeordnete Landingpages folgen der übergeordneten |

Je Zeile neben den Spalten der Filter: `parentName`, `childCount`, `categories` (die ersten fünf) mit `categoryCount`, `shops`, `streams` (nur für Kunden aus Customer Streams), `editable` (`false` bei Rastern, die das neue Backend nicht bearbeitet, etwa `masonry`) und `statusChanged` für `PATCH …/status`. `listingVisibility` ist bei Landingpages `null`, dort wirkt es nicht.

## `GET /v1/emotions/schema` – Spalten der Liste

Angemeldet, Recht `emotion` / `read`. Spalten, Sortierung, Filter und Suche.

## `PATCH /v1/emotions/{id}/status` – Status und Position ändern

Angemeldet, Recht `emotion` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`.

```json
{"changed": "h:0123456789abcdef", "active": false, "position": 3}
```

Mindestens `active` oder `position` (ab 1); `changed` ist Pflicht und kommt aus `statusChanged`. Der Prüfwert umfasst nur diese beiden Felder, damit eine Änderung am Inhalt kein Konflikt ist. `409` mit `code: changed` bei einer fremden Änderung, außer mit `force: true`. `422` mit `shopIds: required`, wenn eine übergeordnete Landingpage ohne Shop aktiv werden soll. Antwort: die Zeile der Liste mit `warnings` wie [beim Speichern](#put-v1emotionsid--einkaufswelt-speichern). Ohne Änderung wird nichts geschrieben, auch kein Änderungsdatum.

## `DELETE /v1/emotions/{id}` – Einkaufswelt löschen

Angemeldet, Recht `emotion` / `delete`; `X-CSRF-Token`. Löscht auch Elemente, Zuordnungen, Freitextfelder, Übersetzungen und die Vorschaukopie. `204`; `409` mit `code: in_use` und den Verwendungen:

| Verwendung | Wirkung |
|---|---|
| untergeordnete Landingpages (`emotion`, `blocks`) | sperrt; zuerst löschen oder umhängen |
| Einstellungen wie die Seite für nicht gefundene Adressen (`setting`, `blocks`) | sperrt; zuerst ein anderes Ziel wählen |
| Einkaufswelten, die diese für Customer Streams ersetzen (`emotion`, `resets`) | mit `?force=1` möglich, der Verweis wird entfernt |
| Links in Texten und Elementen (`breaks`) | mit `?force=1` möglich, die Links führen ins Leere |

SEO-Adressen bleiben wie im klassischen Modul in der Tabelle.

## `POST /v1/emotions/batch-delete` – Mehrere Einkaufswelten löschen

Angemeldet, Recht `emotion` / `delete`; `X-CSRF-Token`. Body `{"ids": [2, 3], "force": false}`, 1 bis 100 IDs. Jede wird einzeln geprüft und gelöscht, untergeordnete Landingpages zuerst. `results` in der Reihenfolge der Anfrage mit `status` `deleted`, `blocked` (dazu `usages`, `forceable`, `suggestion`), `not_found` oder `failed` (unerwarteter Fehler, steht im Protokoll).

## `GET /v1/emotions/form-options` – Auswahl für die Einstellungen

Angemeldet, Recht `emotion` / `read`. `modes` (Raster), `listingVisibilities`, `devices` (Ansichten mit Nummer `id`, Name `alias` und kleinster Fensterbreite `minWidth`), `templates`, `sortings` (Sortierungen für Kategorien in `autofill`; `random` lässt sich nicht mit `loadMore` verbinden), `defaults` (Vorgaben einer neuen Einkaufswelt) und `attributes` (Beschreibung der Freitextfelder).

## `GET /v1/emotions/components` – Bausteine

Angemeldet, Recht `emotion` / `read`. Alle Bausteine des Kerns und der Plugins mit ihren Feldern, Texte in der Sprache des Benutzers. `xType` benennt einen Baustein unabhängig von der Installation, `id` nicht. `plugin.active` ist `false`, wenn der Baustein nur noch in vorhandenen Einkaufswelten vorkommen, aber nicht neu hinzugefügt werden kann. `limits` sind die Grenzen für die Größe; `known: false` heißt, dass weder der Kern noch das Plugin sie nennt.

Je Feld stehen die gespeicherten Angaben (`xType`, `valueType`, `defaultValue`, `required`, …) und `form`, die Beschreibung für das Formular des neuen Backends im Format der [Konfigurationsfelder](./plugin-config.md). Ist `form` gleich `null`, nennt `reason` den Grund:

| `reason` | Bedeutung |
|---|---|
| `unknown_type` | eigenes Formularfeld eines Plugins oder JSON mit unbekanntem Aufbau |
| `unknown_store` | Auswahl aus einer Quelle, die nur das klassische Modul kennt |
| `invalid_store` | Auswahl ohne gültige Quelle |
| `radio_group` | weitere Auswahlmöglichkeit; das erste Feld gleichen Namens beschreibt alle |

Ein Plugin kann `limits` und `form` seiner eigenen Bausteine festlegen: [`../plugins/einkaufswelt-elemente.md`](../plugins/einkaufswelt-elemente.md).

`form` und die Werte einer Einkaufswelt haben verschiedene Formen: `default` ist ein Formularwert (`true`, `500`), gespeichert ist Text (`"1"`, `"500"`). Die Umrechnung steht in [`../backend/emotion-elements-content.md`](../backend/emotion-elements-content.md).

## `GET /v1/emotions/{id}` – Einkaufswelt mit Elementen

Angemeldet, Recht `emotion` / `read`. `404` bei unbekannter ID und bei Kopien, die das klassische Modul für die Vorschau anlegt.

```json
{
  "id": 12,
  "changed": "h:0123456789abcdef",
  "modifiedAt": "2026-12-22T10:00:00+01:00",
  "modifiedBy": {"name": "Ada Beispiel", "self": false},
  "createdAt": "2026-12-01T09:00:00+01:00",
  "settings": {"name": "Startseite", "active": true, "mode": "fluid", "cols": 4, "rows": 20, "devices": [0, 1, 2, 3, 4]},
  "autofill": null,
  "attributes": {},
  "elements": [{
    "id": 81, "componentId": 3, "xType": "emotion-components-banner", "cssClass": null,
    "position": {"startRow": 1, "startCol": 1, "endRow": 2, "endCol": 4},
    "viewports": {"xl": {"startRow": 1, "startCol": 1, "endRow": 2, "endCol": 4, "visible": true}},
    "values": [{"fieldId": 3, "name": "file", "value": "media/image/start.jpg"}],
    "unknownValues": 0, "translatedShopIds": [2]
  }],
  "children": [], "addresses": [],
  "media": {"media/image/start.jpg": {"id": 5, "name": "start", "url": "https://shop.example.org/media/image/start.jpg", "path": "media/image/start.jpg", "thumbnail": null, "width": 1200, "height": 600}}
}
```

Das Beispiel ist gekürzt; vollständig ist `tests/Unit/AdminApi/Emotion/fixtures/emotion.json`.

- `changed`: Prüfwert über Einstellungen, Elemente, Ansichten, Werte, Kategorien, Shops und Freitextfelder, auch über Spalten, die die API nicht kennt. Übersetzungen gehören nicht dazu.
- `modifiedBy`: wer zuletzt gespeichert oder den Status geändert hat. Den Namen gibt es für eigene Änderungen, sonst nur mit `usermanager` / `read` oder `log` / `read`. `null`, wenn er fehlt: Änderung über einen Zugriffsschlüssel, gelöschter Benutzer oder kein Recht. Antworten älterer Versionen haben das Feld nicht.
- `elements`: nach Zeile, Spalte und ID. Zeilen und Spalten zählen ab 1, die Endwerte gehören dazu.
- `viewports`: nur gespeicherte Ansichten; für die übrigen gilt `position`. Ist eine Ansicht doppelt gespeichert, gilt die mit der kleinsten ID.
- `values`: Text wie gespeichert, bei `valueType` `json` dekodiert. Leeres JSON (`''`, NULL, `null`) ist `null`. Nicht lesbares JSON bleibt Text und trägt `"invalid": true`. Ist ein Feldname doppelt gespeichert, gilt wie im Shop die letzte Zeile.
- `unknownValues`: Zahl der Werte, deren Feld es nicht mehr gibt.
- `xType` ist `null`, wenn der Baustein nicht mehr installiert ist.
- `media`: zu jedem gespeicherten Pfad Adresse, kleine Vorschau und Originalmaße. Fehlende Medien fehlen hier; der Wert am Element bleibt. `path` und `thumbnail` liegen unterhalb der Installation, damit das Backend sie vom eigenen Ursprung lädt.
- `autofill`: Einstellungen für automatisch gefüllte Flächen, Aufbau wie in der [Vorschau](./emotion-autofill.md). `null` ohne Einstellungen und bei gespeicherten Angaben, die sich nicht lesen lassen; der Shop füllt dann nichts.
- `addresses`: nur bei Landingpages, für untergeordnete Landingpages die der übergeordneten. Leer, wenn diese inaktiv ist oder keinem Shop zugeordnet ist.
- `warnings`: Hinweise auf das, was der Shop anders zeigt als erwartet, wie beim [Speichern](#put-v1emotionsid--einkaufswelt-speichern). Antworten älterer Versionen haben das Feld nicht.

## `POST /v1/emotions` – Einkaufswelt anlegen

Angemeldet, Recht `emotion` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`. Body bis 8 MiB (sonst `413`) mit `settings`, `autofill`, `attributes` und `elements`, Aufbau wie beim Lesen. Pflicht ist `settings.name`, bei normalen Einkaufswelten auch `settings.categoryIds`. Nicht gesendete Einstellungen bekommen die `defaults` aus `form-options`; neue Einkaufswelten sind also inaktiv. Antwort `201` wie beim Speichern.

Mit `"emptyOldLinks": true` leert der Server Links in Bannern, Bannerbereichen und Slidern, die nach den heutigen Regeln nicht erlaubt sind, statt sie mit `422` abzulehnen, und nennt sie in `warnings` (`link_removed`). Gedacht ist das für Kopien alter Einkaufswelten. Die Regeln selbst bleiben gleich; ein nicht erlaubter Link wird nie gespeichert.

## `PUT /v1/emotions/{id}` – Einkaufswelt speichern

Angemeldet, Recht `emotion` / `update`; `X-CSRF-Token`. Body bis 8 MiB. Alles in einer Transaktion: ganz oder gar nicht.

```json
{
  "changed": "h:0123456789abcdef",
  "settings": {"name": "Startseite", "validTo": "2027-01-31"},
  "elements": [
    {"id": 81, "position": {"startRow": 1, "startCol": 1, "endRow": 2, "endCol": 4}, "values": [{"fieldId": 3, "name": "file", "value": "media/image/neu.jpg"}]},
    {"id": null, "key": "neu-1", "copyOf": 81, "componentId": 3, "position": {"startRow": 3, "startCol": 1, "endRow": 4, "endCol": 4}}
  ]
}
```

- `changed` ist Pflicht: `409` mit `code: changed`, wenn inzwischen jemand gespeichert hat, außer mit `force: true`.
- Nicht gesendete Blöcke, Einstellungen, Freitextfelder, Ansichten und Werte bleiben. `elements` dagegen ist die vollständige Liste: Fehlende Elemente werden samt Übersetzungen gelöscht.
- Was dem gespeicherten Stand entspricht, wird weder geprüft noch geschrieben. Eine gelesene Einkaufswelt lässt sich deshalb immer unverändert zurücksenden, auch mit Werten, die heute ungültig wären. `xType`, `unknownValues` und `translatedShopIds` werden dabei übergangen.
- Neue Elemente haben `id: null`, einen eigenen `key` (1 bis 40 Zeichen aus `A-Z a-z 0-9 _ -`) und eine `componentId`. Fehlende Werte bekommen die Vorgabe des Feldes. `copyOf` nennt ein gespeichertes Element derselben Einkaufswelt, dessen Übersetzungen und nicht gesendete Werte übernommen werden.
- `null` leert einen Wert, die Zeile bleibt.
- `autofill` ist immer das vollständige Objekt, geprüft gegen Spalten, Raster, Ansichten und Kategorien nach dem Speichern. `null` entfernt die Einstellungen, ohne das Feld bleiben sie. Nicht lesbare Angaben bleiben stehen, bis neue gespeichert werden. Gelöschte Streams, Kategorien und Sortierungen dürfen in unveränderten Quellen bleiben. Ein neuer Product Stream braucht `productstream` / `read` (`forbidden`).

Die Antwort ist die ganze Einkaufswelt wie bei `GET`, dazu `created` (ID je `key`); `warnings` gelten für den gespeicherten Stand.

| Einstellung | Regel |
|---|---|
| `name`, `seoTitle`, `seoKeywords` | bis 255 Zeichen, `name` nicht leer |
| `seoDescription` | bis 65 535 Byte |
| `position` | ab 1 |
| `cols`, `rows` | 1 bis 12, 1 bis 1 000 |
| `cellSpacing`, `cellHeight` | ab 0, ab 10 |
| `mode`, `listingVisibility`, `devices`, `templateId` | Werte aus `form-options`, mindestens eine Ansicht; `only_listing` schaltet `showListing` ein |
| `validFrom`, `validTo` | Datum mit oder ohne Uhrzeit und Zeitzone; ohne Uhrzeit gilt der ganze Tag; `validTo` nach `validFrom` |
| `categoryIds`, `shopIds`, `customerStreamIds`, `replacementIds` | vorhandene Datensätze; gespeicherte IDs gelöschter Datensätze dürfen bleiben. Ersatz ist nie die Einkaufswelt selbst, eine Landingpage oder eine Vorschaukopie |
| `parentId` | Landingpage ohne übergeordnete; eine Landingpage mit untergeordneten kann selbst keine werden (`has_children`) |

Eine aktive Landingpage ohne übergeordnete braucht einen Shop. `customerStreamIds: null` macht die Einkaufswelt für alle sichtbar, auch wenn ein leerer Text gespeichert ist (Hinweis `stream_list_empty`); `[]` gilt dort als unverändert. Beim Wechsel zur Landingpage bleiben Kategorien, Kunden-Streams und Ersatz gespeichert, wirken aber nicht.

`422` nennt alle Fehler auf einmal, der Pfad enthält die Stelle im Body, z. B. `elements.3.values.file`, `elements.3.viewports.xs` oder `elements.3.values.bannerMapping.0.link`. Neben den allgemeinen Codes:

| Code | Bedeutung |
|---|---|
| `unknown` | unbekanntes Feld; bei `elements.N.id`: das Element gehört nicht (mehr) zur Einkaufswelt |
| `immutable` | `componentId` eines vorhandenen Elements geändert |
| `readOnly` | Feld ohne Formular oder Element eines inaktiven Plugins: Wert nur unverändert |
| `outside` | liegt außerhalb des Rasters, auch ausgeblendet |
| `overlap` | geändertes Element liegt auf einem anderen sichtbaren |
| `row_mode` | im Modus `rows` höher als eine Zeile |
| `size` | kleiner oder größer als das Element erlaubt; ein vorhandenes Element außerhalb der Grenzen darf mit unveränderter Größe umziehen |
| `format` | der Wert passt nicht zum Feld, z. B. der Link eines Banners (`values.link`) oder eines Bildes im Slider (`values.banner_slider.1.link`); vorhandene Links bleiben gültig, bis sie geändert werden |
| `too_many` | mehr als 1 000 Elemente oder 200 Werte je Element |
| weitere | bei `elements.N.values.*` eines Plugins: Codes seiner eigenen Prüfung, z. B. `not_found` |

Werden `mode`, `cols` oder `rows` kleiner oder anders, zählen alle Elemente. Ohne `elements` im Body steht der Fehler dann bei `settings.mode`, `settings.cols` oder `settings.rows`.

`warnings` verhindern das Speichern nicht:

| Code | Bedeutung |
|---|---|
| `no_shop` | Landingpage ohne Shop |
| `parent_inactive` | übergeordnete Landingpage inaktiv oder nicht mehr vorhanden |
| `replacement_without_streams` | Ersatz wirkt nur zusammen mit Kunden-Streams |
| `stream_list_empty` | eine leere Liste von Kunden-Streams ist gespeichert, der Shop zeigt die Einkaufswelt niemandem; mit `customerStreamIds: null` ist sie für alle sichtbar |
| `stream_missing` | kein gespeicherter Kunden-Stream ist noch vorhanden, der Shop zeigt die Einkaufswelt niemandem |
| `same_category_device` | weitere aktive Einkaufswelten (`emotions`) mit derselben Kategorie und Ansicht im selben Zeitraum |
| `outside_grid` | Elemente (`elementIds`) außerhalb des Rasters |
| `value_missing` | Pflichtfelder (`fields`) ohne Wert |
| `link_removed` | nur nach dem Anlegen mit `emptyOldLinks`: geleerte Links (`links`, höchstens zehn) eines Elements (`elementIds`) |

## `POST /v1/emotions/{id}/duplicate` – Einkaufswelt kopieren

Angemeldet, Recht `emotion` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"name": "Startseite Frühjahr", "devices": [3, 4]}`, beides wahlweise, sonst `{}`. Antwort `201` wie beim Speichern, `created` ist leer.

- Die Kopie ist immer inaktiv. Ohne `name` heißt sie „… (Kopie)“.
- Kopiert werden alle Einstellungen, Zuordnungen, Freitextfelder, `autofill`, Elemente mit Ansichten und Werten, auch unbekannten, sowie die Übersetzungen der Einkaufswelt und ihrer Elemente. Der übersetzte Name bleibt der des Originals.
- Die Kopie einer Landingpage wird ihr untergeordnet, die Kopie einer untergeordneten gehört zur selben übergeordneten.
- Zuordnungen zu gelöschten Kategorien und Shops kommen mit. Ohne den letzten Shop erschiene die Kopie sonst in allen.
- `devices` ersetzt die Ansichten der Kopie.

## `GET /v1/emotions/{id}/elements/{elementId}/translations/{shopId}` – Übersetzung eines Elements

Angemeldet, Recht `emotion` / `read`. `404`, wenn das Element nicht zur Einkaufswelt gehört oder es den Shop nicht gibt; `422` mit `shopId: default_shop` für den Standardshop, dort steht das Original.

```json
{"shopId": 2, "changed": "h:0123456789abcdef", "fields": [
  {"name": "text", "fieldId": 4, "value": "<p>Welcome</p>", "original": "<p>Willkommen</p>", "inherited": null}
]}
```

`fields` enthält die übersetzbaren Felder des Bausteins, Werte als Text wie am Element. `value` ist `null` ohne Übersetzung, `inherited` der Text des Shops, von dem dieser erbt. Listen (`json`) und Felder ohne Formular lassen sich nicht übersetzen.

## `PUT /v1/emotions/{id}/elements/{elementId}/translations/{shopId}` – Element übersetzen

Angemeldet, Recht `emotion` / `update`; `X-CSRF-Token`. Body `{"changed": "h:0123456789abcdef", "values": {"text": "<p>Welcome</p>", "cms_title": null}}`.

- `changed` ist Pflicht (`null` ohne Übersetzung): `409` mit `code: changed`, außer mit `force: true`. Der Wert gilt nur für diese Übersetzung, ein geöffneter Editor meldet danach keinen Konflikt.
- `null` und leerer Text entfernen die Übersetzung eines Feldes, nicht gesendete und unbekannte bleiben. Wurde ein leerer Text gelesen, bleibt er beim Zurücksenden stehen; `null` entfernt ihn.
- Werte prüft der Server wie beim Speichern, Pfade z. B. `values.text`. `unknown`: kein übersetzbares Feld; `readOnly`: Element eines inaktiven Plugins.
- `409` mit `code: unreadable`, wenn sich die gespeicherte Übersetzung nicht lesen lässt; sie bleibt unverändert.

Antwort wie bei `GET`.

## `GET /v1/emotion-templates` – Templates

Angemeldet, Recht `emotion` / `read`. Je Template `id`, `name`, `file` (Datei in `widgets/emotion/` des Themes), `protected` (nicht löschbar), `usageCount` (Einkaufswelten ohne Vorschaukopien), `missingIn` (Themes aktiver Shops, in denen die Datei fehlt) und `changed`. `missingIn` ist ein Hinweis: Dateien aus Plugins sieht die Prüfung nicht.

## `GET /v1/emotion-templates/{id}` – Template

Angemeldet, Recht `emotion` / `read`. Felder wie in der Liste.

## `POST /v1/emotion-templates` – Template anlegen

Angemeldet, Recht `emotion` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`. Pflicht sind beide Felder.

| Feld | Regel |
|---|---|
| `name` | 1 bis 255 Zeichen |
| `file` | Dateiname aus Buchstaben, Ziffern, `-` und `_` mit `.tpl`, höchstens 100 Zeichen vor der Endung, kein Pfad (`format`) |

Die Datei muss noch nicht vorhanden sein, und mehrere Templates dürfen dieselbe Datei nennen.

## `PUT /v1/emotion-templates/{id}` – Template ändern

Angemeldet, Recht `emotion` / `update`; `X-CSRF-Token`. Nur gesendete Felder ändern sich. `changed` ist Pflicht (`409` mit `code: changed`, außer mit `force: true`). Ein vorhandener Dateiname mit Pfad bleibt gültig, bis ihn jemand ändert. Mit einer anderen Datei werden die Seiten der betroffenen Einkaufswelten im HTTP-Cache erneuert.

## `POST /v1/emotion-templates/{id}/duplicate` – Template kopieren

Angemeldet, Recht `emotion` / `create`; `X-CSRF-Token`. Antwort `201` mit der Kopie „… (Kopie)“, die dieselbe Datei nennt.

## `DELETE /v1/emotion-templates/{id}` – Template löschen

Angemeldet, Recht `emotion` / `delete`; `X-CSRF-Token`. `409` mit `code: protected` bei Template 1 und mit `code: in_use`, wenn Einkaufswelten es verwenden; ihnen zuerst ein anderes zuweisen.

## `POST /v1/emotion-templates/batch-delete` – Mehrere Templates löschen

Angemeldet, Recht `emotion` / `delete`; `X-CSRF-Token`. Body `{"ids": [2, 3]}`, 1 bis 100 IDs. Jedes Template wird einzeln geprüft: `{"results": [{"id": 2, "status": "deleted"}, {"id": 3, "status": "blocked", "usages": […]}]}`, `status` ist `deleted`, `blocked`, `protected` oder `not_found`.
