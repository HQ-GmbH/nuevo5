# Admin-API: Theme-Manager

Modul `shop-themes` der [Admin-API](./README.md). Anmeldung, Rechte und Fehler: [`README.md`](./README.md). Maschinenlesbar: [`openapi/shop-themes.yaml`](./openapi/shop-themes.yaml). Entscheidungen, Dienste und Vergleich mit dem Ext-JS-Modul: [`../backend/shop-themes.md`](../backend/shop-themes.md).

Ein Theme bestimmt das Aussehen eines Shops. Jeder Hauptshop hat ein Theme, Sprachshops übernehmen es. Rechte stehen an der Ressource `theme`:

| Recht | Erlaubt |
|---|---|
| `read` | Themes ansehen und neu einlesen |
| `preview` | Vorschau im Shop, nur für die angemeldete Person |
| `changeTheme` | Theme zuweisen |
| `configureTheme` | Einstellungen eines Themes je Shop |
| `configureSystem` | Erzeugung von CSS und JavaScript einstellen |
| `createTheme` | Theme anlegen und löschen |
| `uploadTheme` | Theme als ZIP-Datei hochladen |

**Design vorab erzeugen:** Nach dem Zuweisen und Speichern erzeugt der Server CSS und JavaScript, bevor der Shop umschaltet. Die Antwort dauert deshalb einige Sekunden. Enthält das Theme einen Fehler, bleibt alles, wie es war: `422` mit `code: compile_failed`, `reason` nennt Datei und Zeile. `compiledShopIds` nennt die Shops, für die erzeugt wurde. `cachesCleared: false` heißt, dass die Caches noch von Hand zu leeren sind ([`POST /v1/caches/clear`](./caches.md)).

**Passwort:** Anlegen, Hochladen und Löschen brauchen vorher [`POST /v1/auth/confirm-password`](./users-roles.md), sonst `403` mit `code: password_required`. Mit einem Zugangsschlüssel sind sie nicht möglich (`session_required`).

## `GET /v1/shop-themes` – Themes und Shops

Angemeldet, Recht `theme` / `read`. Ändert nichts. `data` sind die Themes, `shops` die Hauptshops mit ihrem Theme (`themeId`) und dem Theme der Belege (`documentThemeId`). `unregistered` nennt Theme-Ordner, die der Shop noch nicht eingelesen hat, auch aus aktiven Plugins. `filesBlocked` erklärt, warum sich keine Themes anlegen oder hochladen lassen: `disabled` (in `config.php` abgeschaltet), `not_writable` (Ordner für den Webserver schreibgeschützt), sonst `null`.

Je Theme: `bundled` (Bestandteil von nuevo5), `plugin` (gehört zu einem Plugin), `available: false` (Dateien fehlen), `usedBy` (Shops, `kind`: `storefront` oder `documents`), `childNames` (Themes, die davon erben), `deletable`.

## `POST /v1/shop-themes/refresh` – Themes neu einlesen

Angemeldet, Recht `theme` / `read`; mit Sitzung zusätzlich `X-CSRF-Token`. Übernimmt neue Ordner, geänderte Einstellungen und Texte aus den Dateien und entfernt Themes, deren Ordner gelöscht ist. Antwort wie `GET /v1/shop-themes`.

- `409` mit `code: theme_missing` und `themes`: Einem benutzten Theme fehlen die Dateien. Es wird nichts geändert, damit seine Einstellungen nicht verloren gehen.
- `422` mit `code: theme_error` und `reason`: Ein Theme enthält einen Fehler.

## `GET /v1/shop-themes/{id}/image` – Vorschaubild

Angemeldet, Recht `theme` / `read`. `preview.png` des Themes, `404` ohne Bild.

## `PUT /v1/shop-themes/assignments/{shopId}` – Theme zuweisen

Angemeldet, Recht `theme` / `changeTheme`; mit Sitzung zusätzlich `X-CSRF-Token`.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```json
{"themeId": 24, "changed": "h:5f1c0a2b3c4d5e6f"}
```

`changed` ist der Wert des Shops aus der Liste. Ist er veraltet, folgt `409` mit `code: changed`; mit `"force": true` wird trotzdem gespeichert. Weitere Codes mit `409`: `language_shop` (Sprachshop, `mainShopId` nennt den Hauptshop), `theme_missing`, `theme_unsupported` (Vorlage für eine ältere Version), `busy`. Eine laufende Vorschau endet.

## `POST /v1/shop-themes/previews` – Vorschau starten

Angemeldet mit Sitzung, Recht `theme` / `preview`; zusätzlich `X-CSRF-Token`. Body: `themeId`, `shopId`. `url` öffnet den Shop in diesem Browser mit dem Theme; der Link gilt einmal und `expiresIn` Sekunden. Andere Besucher sehen weiter das zugewiesene Theme. `409` mit `code: shop_inactive`, wenn der Shop nicht aktiv ist.

## `DELETE /v1/shop-themes/previews/{shopId}` – Vorschau beenden

Angemeldet mit Sitzung, Recht `theme` / `preview`; zusätzlich `X-CSRF-Token`. Antwort `204`.

## `GET /v1/shop-themes/{id}/config` – Einstellungen eines Themes

Angemeldet, Recht `theme` / `configureTheme`. `?shopId=…`: Hauptshop, ohne Angabe der Standardshop.

- `usage`: `active` (Theme des Shops), `inherited` (das Theme des Shops erbt davon und hat nicht alle Einstellungen selbst), `none` (Speichern ändert für Besucher nichts).
- `tabs`: Reiter mit Gruppen (`section` ist eine Zwischenüberschrift über mehreren Gruppen) und Feldern. Feldarten: `text`, `textarea`, `html`, `checkbox`, `number`, `length` (Größe mit `unit`), `date`, `color`, `media`, `select`.
- `values`: gespeicherter Wert je Einstellung, `null` steht für den Standardwert (`default` des Felds).
- `colors`: Farbe je Einstellung, auch für berechnete Werte wie `darken(@brand-primary, 8%)`.
- `contrast`: Paare aus Text und Hintergrund unter dem Kontrast nach WCAG 2.2 AA (Text 4,5 : 1, Feldrahmen 3 : 1; dieselben Werte wie in WCAG 2.1).
- `info`: HTML der Theme-Autorin oder des Theme-Autors, nur abgeschottet anzeigen.

## `PUT /v1/shop-themes/{id}/config` – Einstellungen speichern

Angemeldet, Recht `theme` / `configureTheme`; mit Sitzung zusätzlich `X-CSRF-Token`. `?shopId=…` wie oben.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```json
{"values": {"brand-primary": "#005A9C", "link-color": null}, "changed": "h:5f1c0a2b3c4d5e6f"}
```

- Nur die genannten Einstellungen ändern sich, `null` stellt den Standard her.
- Größen ohne Einheit erhalten die Einheit des Felds.
- `422` mit `errors`: Name der Einstellung und Code. Zusätzliche Codes: `theme_color` (keine Farbe), `theme_length` (keine Größe), `theme_style` (Zeichen oder Funktionen, die im Stylesheet nicht erlaubt sind: `;`, `{`, `}`, `` ` ``, `url()`, `data-uri()`, `@import`), `characters` (Emojis lassen sich nicht speichern).
- Zu geringer Kontrast verhindert das Speichern nicht.

## `POST /v1/shop-themes/{id}/config/check` – Farben und Kontrast prüfen

Angemeldet, Recht `theme` / `configureTheme`; mit Sitzung zusätzlich `X-CSRF-Token`. Body: `values` mit den noch nicht gespeicherten Werten. Antwort: `colors` und `contrast` wie oben. Speichert nichts.

## `GET /v1/shop-themes/{id}/config-sets` – Vorlagen für Einstellungen

Angemeldet, Recht `theme` / `configureTheme`. Fertige Sätze von Einstellungen, z. B. Farbschemata, des Themes und der Themes, von denen es erbt. Übernommen werden sie mit `PUT /v1/shop-themes/{id}/config`.

## `GET /v1/shop-themes/settings` – Erzeugung der Designs

Angemeldet, Recht `theme` / `configureSystem`. `compressCss` und `compressJs` verkleinern die Dateien; `forceCompile`, `createSourceMap` und `reloadSnippets` sind für die Entwicklung.

## `PUT /v1/shop-themes/settings` – Erzeugung einstellen

Angemeldet, Recht `theme` / `configureSystem`; mit Sitzung zusätzlich `X-CSRF-Token`. Alle fünf Angaben und `changed`. Wirkt, sobald die Designs neu erzeugt werden, z. B. mit [`POST /v1/maintenance-runs`](./maintenance-runs.md) und `kind: theme-warmup`.

## `POST /v1/shop-themes` – Theme anlegen

Angemeldet mit Sitzung und bestätigtem Passwort, Recht `theme` / `createTheme`; zusätzlich `X-CSRF-Token`. Legt in `themes/Frontend` ein leeres Theme an, das von einem anderen erbt.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```json
{"key": "MeinTheme", "name": "Mein Theme", "description": "", "author": "Beispiel GmbH", "license": "MIT", "parentId": 24}
```

`key` ist Ordner- und Klassenname: ein Buchstabe, dann Buchstaben, Ziffern und Unterstriche. `422` mit `theme_key` (unerlaubte Zeichen) oder `theme_taken` (vergeben). `409` mit `upload_disabled` oder `not_writable`. Antwort `201` mit dem Theme.

## `POST /v1/shop-themes/uploads` – Theme hochladen

Angemeldet mit Sitzung und bestätigtem Passwort, Recht `theme` / `uploadTheme`; zusätzlich `X-CSRF-Token`. `multipart/form-data` mit der ZIP-Datei in `file`. **Ein Theme enthält PHP-Code, der im Shop läuft. Nur Dateien aus vertrauenswürdiger Quelle hochladen.**

Der Server prüft alles, bevor er etwas schreibt: Pfade, symbolische Links, Verschlüsselung, höchstens 10.000 Einträge, 32 MB je Datei und 128 MB insgesamt, genau ein Ordner mit `Theme.php`, passende Klasse, vorhandenes Eltern-Theme. Den Code führt er dabei nicht aus.

`409` mit `code: theme_exists`: Der Name ist vergeben. Bei `replaceable: true` ersetzt `replace=1` die Dateien des eigenen Themes, seine Einstellungen bleiben. Themes von nuevo5 und aus Plugins lassen sich nicht ersetzen. Scheitert ein späterer Schritt, gelten wieder die bisherigen Dateien.

| Code (`422`) | Bedeutung |
|---|---|
| `no_zip`, `archive_invalid` | keine oder keine sichere ZIP-Datei, den Grund nennt `archive` ([Archivprüfung](./plugin-management.md#archivprüfung)) |
| `theme_empty`, `theme_no_folder`, `theme_several` | es muss genau ein Ordner mit dem Theme enthalten sein |
| `theme_name`, `theme_no_class`, `theme_class` | Ordnername, `Theme.php` oder Klasse passen nicht |
| `theme_syntax`, `theme_error` | Fehler im Code, `reason` nennt die Stelle |
| `theme_parent`, `theme_parent_missing`, `theme_no_parent` | Eltern-Theme ungültig, nicht installiert (`parent`) oder nicht angegeben |
| `compile_failed` | das Design eines Shops mit diesem Theme lässt sich nicht erzeugen |

Antwort `201` (neu) oder `200` (ersetzt) mit `theme`, `replaced`, `compiledShopIds`, `cachesCleared`.

## `DELETE /v1/shop-themes/{id}` – Theme löschen

Angemeldet mit Sitzung und bestätigtem Passwort, Recht `theme` / `createTheme`; zusätzlich `X-CSRF-Token`. Löscht Dateien und Einstellungen aller Shops, das lässt sich nicht rückgängig machen. `409` mit `code: bundled_theme`, `plugin_theme` oder `in_use` (`usedBy`, `childNames`). Antwort `204`.
