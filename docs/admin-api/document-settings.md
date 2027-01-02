# Admin-API: PDF-Belege

Modul `document-settings` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler: [`README.md`](./README.md). Maschinenlesbar: [`openapi/document-settings.yaml`](./openapi/document-settings.yaml). Entscheidungen und Vergleich mit dem Ext-JS-Modul: [`../backend/document-settings.md`](../backend/document-settings.md).

Rechte wie bei den Grundeinstellungen: Ressource `config` (`read`, `create`, `update`, `delete`). Texte je Shop laufen über [`/v1/translations/document-type/…`](./shared-records.md) mit den Feldern `name`, `<Element>_Value` und `<Element>_Style`, die Verwendungen vor dem Löschen über `/v1/usages/document-type`. Belege zu Bestellungen: [`orders.md`](./orders.md).

Änderungen gelten für Belege, die danach entstehen. Vorhandene Belege sind Dateien und ändern sich nicht.

## `GET /v1/document-types` – alle Belegarten

Angemeldet, Recht `config` / `read`. Ohne Seiten, nach ID: `id`, `name`, `label` (Name in der Sprache des Benutzers), `key`, `numbers` (Nummernkreis), `template`, `delivered` (vom Shop mitgeliefert), `documentCount` (Belege zu Bestellungen) und `deletable`.

## `GET /v1/document-types/options` – Auswahl für das Formular

Angemeldet, Recht `config` / `read`.

- `numberRanges`: alle Nummernkreise mit `description`, `next` (nächste Nummer), `kind` und `usedBy` (Belegarten, die ihn verwenden). Mehrere Belegarten dürfen sich einen Nummernkreis teilen.
- `templates`: Dateien aus dem Ordner `documents` der Themes, die die Shops für Belege verwenden. `missingIn` nennt Shops, deren Theme die Datei nicht hat.
- `placeholders`: Platzhalter für Texte mit dem Wert im Standardshop, z. B. `{config name=bankAccount}`.

## `GET /v1/document-types/logo-text/{shopId}` – Text für das Logo

Angemeldet, Recht `config` / `read`. Was Screenreader auf den Belegen des Shops anstelle des Logos vorlesen, für alle Belegarten. Antwort: `text` (eigener Text oder der des übergeordneten Shops, darf leer sein), `shopName` (gilt, solange `text` leer ist) und `changed`. `404` bei unbekanntem Shop.

## `PUT /v1/document-types/logo-text/{shopId}` – Text für das Logo ändern

Angemeldet, Recht `config` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Body: `text` (Pflicht, bis 255 Zeichen, ohne Emojis, sonst `characters`; leer: Name des Shops) und `changed`; `409` mit `code: changed` wie bei der Belegart. Gilt für Belege, die danach entstehen, und nur, wo das Logo keinen eigenen Text hat.

## `GET /v1/document-types/{id}` – Belegart

Angemeldet, Recht `config` / `read`. Neben den Feldern unten: `elements` als Liste mit `name`, `value` (HTML mit Smarty), `style` (CSS) und `standard`. Elemente des Kerns stehen immer in der Liste, auch wenn sie nicht gespeichert sind; Elemente von Plugins folgen danach. Dazu `delivered`, `documentCount`, `deletable`, `keyEditable`, `sharesInvoiceNumber` (Stornorechnung: Nummer der Rechnung, außer die E-Rechnung ist eingeschaltet) und `changed` (Prüfsumme, unverändert zurückschicken). `404` bei unbekannter ID.

## `POST /v1/document-types` – Belegart anlegen

Angemeldet, Recht `config` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`. Pflicht: `name`, `key`, `numbers`, `template`.

| Feld | Regel |
|---|---|
| `name` | bis 255 Zeichen |
| `key` | technischer Name, bis 64 Zeichen, Kleinbuchstaben, Ziffern, `_` und `-`, beginnt mit einem Buchstaben; eindeutig (`taken`), danach unveränderlich |
| `numbers` | Name eines vorhandenen Nummernkreises (`option`) |
| `template` | Datei aus `options` (`option`), nie außerhalb des Themes (`invalid`) |
| `left`, `right`, `top`, `bottom` | Rand in mm, 0 bis 100 |
| `pageBreak` | Artikel je Seite, 1 bis 999 |
| `copyFrom` | ID einer Belegart, deren Elemente und Übersetzungen die neue übernimmt, dazu Ränder und Artikel je Seite, wenn sie nicht gesendet sind |

Ohne `copyFrom` beginnt die Belegart mit den Standardelementen. Antwort `201` wie `GET`, `422` mit `errors`, darunter `characters` für Emojis, die die Tabelle nicht speichern kann.

## `PUT /v1/document-types/{id}` – Belegart ändern

Angemeldet, Recht `config` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Nur gesendete Felder ändern sich, auch innerhalb von `elements`: `{"elements": {"Footer": {"value": "<p>…</p>"}}}` lässt den Stil der Fußzeile und alle anderen Elemente unverändert. `style` darf kein `<` enthalten (`invalid`), weil die Belegvorlage den Stil unverändert in `<style>` schreibt.

`changed` ist Pflicht: `409` mit `code: changed`, wenn jemand anderes inzwischen gespeichert hat, außer mit `force: true`. `409` mit `code: template_error` und `templateErrors` (`field` z. B. `elements.Footer.value`, `code`, `line`, `message`), wenn Smarty einen Text nicht verarbeiten kann; `ignoreTemplateErrors: true` speichert trotzdem. `key` ist nicht änderbar (`readOnly`); nur eine alte Belegart ohne `key` bekommt einmalig einen.

## `DELETE /v1/document-types/{id}` – Belegart löschen

Angemeldet, Recht `config` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. `409` mit `code: not_deletable` bei Rechnung, Lieferschein, Gutschrift und Stornorechnung, mit `code: in_use`, sobald es Belege dieser Art zu Bestellungen gibt. `?force=1` übergeht nur Verwendungen, die das Löschen nicht verhindern (gibt es nur durch Plugins). Elemente und Übersetzungen werden mit gelöscht. `204`.

## `POST /v1/document-types/{id}/copy-elements` – Elemente in andere Belegarten übernehmen

Angemeldet, Recht `config` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Body: `targetIds` und `elements` (Namen), beide Pflicht, wahlweise `translations`. Inhalt und Stil der genannten Elemente ersetzen die der Ziele, alles in einer Transaktion. Elemente, die nur das Ziel hat, bleiben. Mit `translations: true` bekommen die Ziele für diese Elemente genau die Übersetzungen der Quelle, sonst behalten sie ihre eigenen. Antwort: `updatedIds`.

## `GET /v1/document-types/{id}/preview` – Vorschau

Angemeldet, Recht `config` / `read`. Beleg mit erfundenen Daten, mit Einstellungen, Theme und Übersetzung des Shops `shopId` (ohne Angabe: Standardshop, auch ein noch nicht aktiver Shop). `multiplePages=1` wiederholt die Beispielartikel, bis eine zweite Seite entsteht. Es wird nichts gespeichert, keine Belegnummer verbraucht und keine Datei angelegt.

Antwort: `shopId`, `html` (ganze Seite ohne die Ränder), `margins`, `translatedFields`, `hiddenSettings` (Einstellungen, die durch ihren Namen in eckigen Klammern ersetzt sind), `unavailableImages` und `error`. Ein Fehler steht in `error` (Status `200`), `html` ist dann `null`; `field` ist z. B. `elements.Footer.value` oder `template` für die Vorlagendatei.

`unavailableImages` nennt Bilder, die in der PDF fehlen werden: `missing` (Datei im Shop nicht vorhanden) oder `host` (anderer Server, der nicht in `pdf.allowedRemoteHosts` steht).

## `POST /v1/document-types/{id}/preview` – Vorschau ungespeicherter Einstellungen

Angemeldet, Recht `config` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Body: `shopId`, `multiplePages`, `values` mit den Feldern wie bei `PUT` und `translation` mit Texten des Shops (`{"Footer_Value": "…"}`, `null`: ohne Übersetzung); `<Element>_Style` darf wie bei `PUT` kein `<` enthalten. `/v1/translations/…` prüft Texte nicht auf Fehler in Smarty, deshalb vor dem Speichern hier prüfen. Antwort wie `GET`; gespeichert wird nichts.

## `GET /v1/document-types/{id}/preview-pdf` – Vorschau als PDF

Angemeldet, Recht `config` / `read`. Parameter wie bei der Vorschau. Antwort: die PDF, wie der Shop sie erzeugt. `409` mit `code: template_error`, wenn der Beleg nicht erstellt werden kann.

## `POST /v1/document-types/{id}/preview-pdf` – PDF ungespeicherter Einstellungen

Angemeldet, Recht `config` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Body wie `POST …/preview`, Antwort wie `GET …/preview-pdf`.
