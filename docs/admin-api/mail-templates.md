# Admin-API: E-Mail-Vorlagen

Modul `mail-templates` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler: [`README.md`](./README.md). Maschinenlesbar: [`openapi/mail-templates.yaml`](./openapi/mail-templates.yaml). Entscheidungen und Vergleich mit dem Ext-JS-Modul: [`../backend/mail-templates.md`](../backend/mail-templates.md).

Rechte wie im Ext-JS-Backend: Ressource `mail` (`read`, `create`, `update`, `delete`). Übersetzungen laufen über [`/v1/translations/mail-template/…`](./shared-records.md), die Verwendungen vor dem Löschen über `/v1/usages/mail-template`.

Vorschau, Testmail und Variablen enthalten nur erfundene Daten. Den gespeicherten Daten der letzten echten Mail wird nur entnommen, welche Variablen es gibt.

## `GET /v1/mail-templates` – alle Vorlagen

Angemeldet, Recht `mail` / `read`. Alle Vorlagen ohne Seiten: `id`, `name` (danach sucht der Shop die Vorlage), `group` (`orderStatus`, `paymentStatus`, `system`, `document`, `user`), `label` (Name des Bestell- oder Zahlungsstatus oder der Belegart in der Sprache des Benutzers, sonst `null`), `subject`, `isHtml`, `edited` (im Backend geändert oder angelegt), `attachments` (Anzahl) und `deletable`.

## `GET /v1/mail-templates/{id}` – Vorlage

Angemeldet, Recht `mail` / `read`. `name`, `group`, `label`, `fromMail`, `fromName`, `subject`, `content` (nur Text), `contentHtml`, `isHtml`, `edited`, `nameEditable`, `deletable`, `attributes` (Freitextfelder) und `changed` (Prüfsumme, unverändert zurückschicken). `404` bei unbekannter ID.

## `POST /v1/mail-templates` – eigene Vorlage anlegen

Angemeldet, Recht `mail` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`. Pflicht: `name` und `subject`.

| Feld | Regel |
|---|---|
| `name` | bis 255 Zeichen, eindeutig (`taken`), nur bei eigenen Vorlagen änderbar (`readOnly`) |
| `fromMail` | Adresse oder Text mit Variablen wie `{config name=mail}`; leer: Absender des Shops |
| `fromName`, `subject` | bis 255 Zeichen, keine Zeilenumbrüche (`invalid`) |
| `content`, `contentHtml` | Smarty-Texte, werden unverändert gespeichert; `contentHtml` ist mit `isHtml` Pflicht |
| `isHtml` | `false`: Der Shop verschickt nur `content` |
| `attributes` | Freitextfelder wie `GET /v1/attributes/s_core_config_mails_attributes` |
| `ignoreTemplateErrors` | speichert auch Texte, die Smarty nicht verarbeiten kann |

Antwort `201` wie `GET`, `422` mit `errors`, darunter `characters` für Emojis und andere Zeichen, die die Tabelle nicht speichern kann. `409` mit `code: template_error` und `templateErrors` (`field`, `code`, `line`, `message`), wenn der Shop mit diesen Texten keine Mail verschicken könnte.

## `PUT /v1/mail-templates/{id}` – Vorlage ändern

Angemeldet, Recht `mail` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Nur gesendete Felder ändern sich; geprüft werden auch nur sie. `changed` ist Pflicht: `409` mit `code: changed`, wenn jemand anderes inzwischen gespeichert hat, außer mit `force: true`. `template_error` wie beim Anlegen. Eine gespeicherte Vorlage gilt als geändert (`edited`), Updates des Shops lassen sie dann in Ruhe. Ändert sich `name`, übernehmen Cronjobs mit dieser Vorlage den neuen Namen.

## `DELETE /v1/mail-templates/{id}` – eigene Vorlage löschen

Angemeldet, Recht `mail` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. `409` mit `code: not_deletable` bei Vorlagen des Shops, mit `code: in_use`, solange ein Cronjob die Vorlage nutzt. `?force=1` übergeht nur Verwendungen, die das Löschen nicht verhindern (gibt es nur durch Plugins). Übersetzungen, Anhänge und Freitextfelder werden mit gelöscht, Dateien bleiben in der Medienverwaltung. `204`.

## `POST /v1/mail-templates/delete` – mehrere Vorlagen löschen

Angemeldet, Recht `mail` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"ids": [1, 2]}` mit bis zu 100 IDs. Jede Vorlage wird einzeln geprüft. Antwort: `deleted`, `notFound` und `refused` (`id`, `name`, `code`).

## `POST /v1/mail-templates/{id}/duplicate` – Vorlage duplizieren

Angemeldet, Recht `mail` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{}`. Die Kopie ist immer eine eigene Vorlage, auch von einer Vorlage des Shops, mit Texten, Anhängen, Übersetzungen und Freitextfeldern. Antwort `201` wie `GET`.

## `GET /v1/mail-templates/{id}/preview` – Vorschau

Angemeldet, Recht `mail` / `read`. Die gespeicherte Vorlage mit Einstellungen, Theme und Übersetzung des Shops `shopId` (ohne Angabe: Standardshop, auch ein noch nicht aktiver Shop). Antwort: `shopId`, `subject`, `fromMail`, `fromName`, `text`, `html` (`null` ohne HTML), `translatedFields` (Felder, für die die Übersetzung des Shops gilt), `hiddenSettings` (Einstellungen, die durch ihren Namen in eckigen Klammern ersetzt sind) und `error`. Ein Fehler in der Vorlage steht in `error` (Status `200`), die Texte sind dann `null`. `code` ist `syntax`, `blocked` (Funktion oder Tag, das hier nicht erlaubt ist) oder `runtime`.

## `POST /v1/mail-templates/{id}/preview` – Vorschau ungespeicherter Texte

Angemeldet, Recht `mail` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Body: `shopId` und `values` mit den Feldern, die die gespeicherten ersetzen (`fromMail`, `fromName`, `subject`, `content`, `contentHtml`, `isHtml`). Antwort wie `GET`; gespeichert wird nichts.

## `POST /v1/mail-templates/{id}/test-mail` – Testmail

Angemeldet, Recht `mail` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Body: `recipient` (genau eine Adresse, Pflicht), wahlweise `shopId` und `values` wie bei der Vorschau. Verschickt die Mail mit erfundenen Daten, den Anhängen des Shops und `[Test]` vor dem Betreff. Höchstens 20 je Benutzer und Stunde, danach `429` mit `Retry-After`. `409` mit `template_error`, wenn die Mail nicht erstellt werden kann; `502` mit `code: send_failed`, wenn der Mailserver sie ablehnt (Grund im Log des Shops). Antwort: `recipient` und `remaining`. Jede Testmail steht ohne Empfänger im Log des Backends, nicht im Mail-Log.

## `GET /v1/mail-templates/{id}/variables` – Variablen

Angemeldet, Recht `mail` / `read`. Je Variable `path` (`[]` steht für die Einträge einer Liste), `kind` (`value`, `list`, `setting`), `example` (erfunden), `insert` (Text zum Einfügen) und `group`.

## `GET /v1/mail-templates/{id}/attachments` – Anhänge

Angemeldet, Recht `mail` / `read`. Je Anhang `id`, `shopId` und `shop` (`null`: Mails aller Shops) und `medium` (Datei der Medienverwaltung, `null`, wenn es sie nicht mehr gibt).

## `POST /v1/mail-templates/{id}/attachments` – Dateien anhängen

Angemeldet, Recht `mail` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Body: `mediaIds` (1 bis 20) und `shopId` (`null`: alle Shops). Dateien im Papierkorb sind `not_found`; was für denselben Shop schon anhängt, wird ausgelassen. Antwort wie `GET`.

## `PUT /v1/mail-templates/{id}/attachments/{attachmentId}` – Anhang einem Shop zuordnen

Angemeldet, Recht `mail` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"shopId": 2}`, `null` für alle Shops. `422` mit `duplicate`, wenn die Datei dort schon anhängt.

## `POST /v1/mail-templates/{id}/attachments/delete` – Anhänge entfernen

Angemeldet, Recht `mail` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"ids": [1, 2]}`. Die Dateien bleiben in der Medienverwaltung.
