# Admin-API: E-Mail-Protokoll

Modul `mail-log` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/mail-log.yaml`](./openapi/mail-log.yaml). Entscheidungen und Vergleich mit dem Ext-JS-Modul: [`../backend/mail-log.md`](../backend/mail-log.md).

Rechte wie im Ext-JS-Backend mit der Ressource `maillog`: `read`, `resend` (erneut senden) und `manage` (löschen, Einstellungen). Bestellnummern erscheinen nur mit dem Recht `order` / `read`.

## `GET /v1/mail-log` – Protokollierte E-Mails

Angemeldet, Recht `maillog` / `read`. Liste nach den Regeln unter „Listen“; Suche (`q`) in Betreff, Absender, Empfängern und mit dem Recht `order` / `read` auch in der Bestellnummer. Standard-Sortierung `-sentAt`. Filter unter anderem `recipient`, `template`, `shopId` und `sentAt`. Der Inhalt der E-Mails ist weder Such- noch Filterfeld: Sonst ließen sich geheime Links darin Zeichen für Zeichen erraten. Exportierbar als CSV und XLSX (personenbezogen, wird protokolliert).

## `GET /v1/mail-log/schema` – Spalten der Liste

Angemeldet, Recht `maillog` / `read`. Die Spalte `orderNumber` gibt es nur mit dem Recht `order` / `read`.

## `GET /v1/mail-log/{id}` – E-Mail

Angemeldet, Recht `maillog` / `read`. Felder der Liste und dazu:

| Feld | Bedeutung |
|---|---|
| `html`, `text` | Inhalt zum Anzeigen, `null` ohne diesen Teil. Skripte, Formulare und Ziele von Links fehlen, geheime Teile von Adressen sind durch `•••` ersetzt |
| `links` | Ziele der Links mit `text`, `url` (geheime Teile ersetzt) und `secret` (wirkt wie ein Passwort) |
| `secretLinks` | Die E-Mail lässt sich nur an ihre ursprünglichen Empfänger erneut senden |
| `attachments` | `name`, `source` (`document`: Beleg der Bestellung, `template`: Anhang, den die Vorlage heute hat) und `available` (Datei noch vorhanden) |

`404` bei unbekannter ID.

## `GET /v1/mail-log/{id}/content` – Inhalt mit externen Bildern

Angemeldet, Recht `maillog` / `read`. Dasselbe HTML als eigenes Dokument (`text/html`) für einen Rahmen mit leerem `sandbox`. Seine Content-Security-Policy erlaubt Bilder anderer Server und sonst nichts. Beim Laden erfahren diese Server Zeitpunkt und IP-Adresse, deshalb erst nach Zustimmung des Benutzers öffnen.

## `POST /v1/mail-log/{id}/resend` – Erneut senden

Angemeldet, Recht `maillog` / `resend`; mit Sitzung zusätzlich `X-CSRF-Token`. Body: `recipients`, 1 bis 10 verschiedene E-Mail-Adressen, doppelte zählen einmal; das Feld ist Pflicht, damit niemand versehentlich an alle sendet. Antwort: `recipients`. Das Senden wird, wenn das Protokoll eingeschaltet ist, als neue E-Mail protokolliert.

`409` mit `code`: `secret_links` (persönliche Links, nur ursprüngliche Empfänger möglich) oder `sender_missing` (kein gültiger Absender gespeichert). `422` mit `errors` je Adresse. `502` mit `send_failed`, wenn der Mailserver ablehnt; der Grund steht nur im Protokoll des Shops.

## `POST /v1/mail-log/delete` – Löschen

Angemeldet, Recht `maillog` / `manage`; mit Sitzung zusätzlich `X-CSRF-Token`. Body: `ids`, bis 500. Antwort: `deleted` (Anzahl). Adressen, an die keine andere protokollierte E-Mail ging, werden mit gelöscht. Belege der Bestellung bleiben.

## `GET /v1/mail-log/settings` – Einstellungen

Angemeldet, Recht `maillog` / `manage`. `active` (Protokoll an), `skipped` (Arten, die nicht protokolliert werden), `kinds` (alle Arten), `maximumAgeInDays`, `cleanup` (Cronjob, der alte Einträge löscht: `id`, `active`, `state`, `lastRun`; `null`, wenn er fehlt), `entries`, `oldest` und `changed`.

## `PUT /v1/mail-log/settings` – Einstellungen speichern

Angemeldet, Recht `maillog` / `manage`; mit Sitzung zusätzlich `X-CSRF-Token`. Body: `active`, `skipped`, `maximumAgeInDays` (1 bis 36500), `cleanupActive` (Pflicht, wenn es den Cronjob gibt), `changed`, bei Bedarf `force`. Leert den Konfigurations-Cache. `409` mit `changed`, wenn jemand anderes gespeichert hat, oder mit `running`, wenn der Cronjob gerade läuft.
