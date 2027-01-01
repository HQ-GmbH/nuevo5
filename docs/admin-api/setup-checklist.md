# Admin-API: Einrichtung

Modul `setup-checklist` der [Admin-API](./README.md). Anmeldung, Rechte und Fehler: [`README.md`](./README.md). Maschinenlesbar mit allen Feldern: [`openapi/setup-checklist.yaml`](./openapi/setup-checklist.yaml). Punkte, Regeln und Vergleich mit dem klassischen Erstassistenten: [`../backend/setup-checklist.md`](../backend/setup-checklist.md).

## `GET /v1/setup-checklist` – alle Punkte

Angemeldet, Recht `config` / `read`. Der Stand wird bei jedem Aufruf aus den Daten des Shops gelesen, gespeichert ist nur „nicht nötig“.

- `items[]`: `key`, `status`, `findings`, `facts` (höchstens fünf Namen, `factCount` ist die volle Zahl), `skipped` mit `reason`, `user`, `createdAt`.
- `status`: `open` (es fehlt etwas), `done`, `skipped` (nicht nötig), `unknown` (nicht lesbar, Grund im Log). Ein erledigter Punkt ist `done`, auch wenn er als nicht nötig gekennzeichnet war.
- `findings[]`: `code` und `count`. `check` nennt die [Systemprüfung](./system-check.md), von der der Fund stammt, `shops` höchstens fünf Namen betroffener Shops (leer bei nur einem aktiven Shop).
- `restricted: true`: Dem Benutzer fehlt das Recht des Punkts, `findings`, `facts` und `skipped` sind leer.
- `complete`: Nichts ist offen, und alles war lesbar.

## `POST /v1/setup-checklist/items/{key}/skip` – nicht nötig

Angemeldet, Recht `config` / `update` und das Recht des Punkts; mit Sitzung zusätzlich `X-CSRF-Token`. Rumpf `{"reason": "Verkauf nur auf Rechnung"}`, Pflicht, höchstens 500 Zeichen. Ein neuer Grund ersetzt den alten. Antwort ist die ganze Liste. `404` bei unbekanntem Punkt, `422` bei fehlendem Grund.

## `GET /v1/setup-checklist/demo-data` – Beispieldaten

Angemeldet, Recht `config` / `read`.

- `present`: Es gibt etwas zu entfernen, auch nach einem Abbruch. `unrecorded`: Es gibt Beispielartikel ohne Herkunftsvermerk (ältere Stände oder beim Entfernen geblieben); sie werden nicht entfernt. `incomplete`: Es fehlt etwas, das sich anlegen lässt. `articles` von `articleCount` Beispielartikeln sind da.
- `own`: eigene Artikel und Bestellungen (ohne Abbrüche). Ist eine Zahl größer 0, verlangt das Anlegen `acceptOwnData`.
- `themeName`, `themeChanges`: Theme des Standardshops und ob das Anlegen es wechselt.
- `allowed.install`, `allowed.remove`: Ob dem Benutzer alle Rechte dafür erteilt sind.
- `run`: letzter Lauf mit `id`, `action` (`install`, `remove`), `status`, `background`, `backgroundError`, `failed`, `kept`, `createdAt`, `finishedAt`, sonst `null`. `kept` nennt nach dem Entfernen, was geblieben ist, mit `type`, `name`, `deactivated` und `reasons`. Fortschritt: `GET /v1/background-runs/maintenance/{id}`.

## `POST /v1/setup-checklist/demo-data/install` – Beispieldaten anlegen

Alle diese Rechte: `config` / `update`, `article` / `save`, `category` / `create`, `emotion` / `create`, `blog` / `create`, `theme` / `changeTheme`. Rumpf `{}` oder `{"acceptOwnData": true}`. Antwort `202` mit dem Stand. Ein stehen gebliebener Lauf geht weiter. `409` mit `own_data`, wenn der Shop eigene Daten hat und die Bestätigung fehlt; `409` mit `running`, solange die Beispieldaten entfernt werden, `409` mit `busy`, solange die Konsole daran arbeitet.

## `GET /v1/setup-checklist/demo-data/removal` – Was beim Entfernen bleibt

Recht `config` / `read` und alle Rechte zum Entfernen. `kept` wie im Lauf: alles, was geändert ist oder benutzt wird.

Gründe (`reasons[].type`): `changed` (inzwischen bearbeitet), `order` (bestellt), sonst die Art der Einträge, die den Datensatz verwenden, z. B. `voucher`.

## `POST /v1/setup-checklist/demo-data/remove` – Beispieldaten entfernen

Alle diese Rechte: `config` / `update`, `article` / `delete`, `category` / `delete`, `emotion` / `delete`, `blog` / `delete`. Ohne Rumpf, Antwort `202` mit dem Stand. Ein stehen gebliebener Lauf zum Anlegen wird beendet, `409` mit `running`, solange er noch arbeitet, `409` mit `busy`, solange die Konsole daran arbeitet.

## `POST /v1/setup-checklist/demo-data/cancel` – Lauf abbrechen

Dieselben Rechte wie zum Starten des Laufs. Was schon angelegt oder entfernt ist, bleibt so. Ohne offenen Lauf geschieht nichts.

## `POST /v1/setup-checklist/items/{key}/skip/delete` – wieder aufnehmen

Rechte wie beim Kennzeichnen, ohne Rumpf. Antwort ist die ganze Liste.
