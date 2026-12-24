# Admin-API: Systemprüfung

Modul `system-check` der [Admin-API](./README.md). Anmeldung, Rechte und Fehler: [`README.md`](./README.md). Maschinenlesbar mit allen Feldern: [`openapi/system-check.yaml`](./openapi/system-check.yaml). Regeln der Prüfungen, Dienste und Messwerte: [`../backend/system-check.md`](../backend/system-check.md).

## `GET /v1/system-checks` – Ampel und alle Ergebnisse

Angemeldet, Recht `systeminfo` / `read`. Liefert gespeicherte Ergebnisse; nur Einträge mit `live: true` (Cronjobs, Wartungsmodus) wertet der Aufruf selbst aus.

- `status` der Ampel: `error`, sobald eine Prüfung einen Fehler hat; `warning` bei einer Warnung; `unchecked`, solange etwas nie geprüft wurde; sonst `ok`. Hinweise (`hint`) und nicht Prüfbares (`unknown`) färben sie nicht.
- `stale`: Die nächtliche Prüfung ist seit mehr als zwei Tagen ausgeblieben.
- `checks[]`: `group` (`server`, `security`, `data`, `cron`, `plugins`), `status` (`null` = nie geprüft), `count` offene Funde, `acknowledged` als gewollt gekennzeichnete, `details[]` mit `code`, `severity`, `count`, `params`. Bei `requirements` nennt `params` den Namen der Anforderung (`name`), ihre Art (`group`), den Soll- und den Istwert (`required`, `found`).
- `restricted: true`: Dem Benutzer fehlt ein Recht der Prüfung, `details` ist leer. Ohne `systeminfo` / `security` fasst ein einziger Eintrag `security` alle Sicherheitsprüfungen zusammen.
- `plugin`: Texte einer Prüfung, die ein Plugin mitbringt, in der Sprache des Benutzers: `name`, `label`, `title`, `description`, `advice`, `findings` (Text je `code`) und `link`. `null` bei Prüfungen des Kerns.
- `onDemand: true`: dauert Sekunden; läuft hier nur einzeln auf Wunsch.
- `nightly: true`: läuft auch nachts als Cronjob. Fehlt das, liest die Prüfung Werte, die nur der Webserver kennt. Ist sie zugleich `onDemand`, zählt sie für die Ampel erst, wenn sie einmal lief.

## `GET /v1/system-checks/summary` – Kurzfassung für die Startseite

Angemeldet, Recht `systeminfo` / `read`. Ampel ohne Einzelprüfungen, dazu `cron`, `closed` (ein Shop ist im Wartungsmodus) und `top` mit den höchstens drei wichtigsten Prüfungen.

## `POST /v1/system-checks/check` – prüfen

Angemeldet, Recht `systeminfo` / `read` und die Rechte jeder genannten Prüfung; mit Sitzung zusätzlich `X-CSRF-Token`. Rumpf `{"keys": ["opcache"]}`. `data` sind die neuen Einträge, `busy` die Schlüssel, die gerade ein anderer Vorgang prüft. Eine Prüfung, die selbst scheitert, hat `status: unknown` und den Code `check_failed`.

## `GET /v1/system-checks/results/{key}/findings` – Funde

Angemeldet, Recht `systeminfo` / `read` und die Rechte der Prüfung. Sofort neu ermittelt, höchstens 200; `total` ist die volle Zahl. `record` nennt Art und Nummer des Datensatzes, `label` seinen Namen.

## `GET /v1/system-checks/results/{key}/acknowledgements` – als gewollt gekennzeichnet

Rechte wie bei den Funden.

## `POST /v1/system-checks/results/{key}/acknowledgements` – als gewollt kennzeichnen

Angemeldet, Recht `systeminfo` / `update` und die Rechte der Prüfung; mit Sitzung zusätzlich `X-CSRF-Token`.

```json
{"findings": [{"entityId": 12, "reason": "no_shop"}], "comment": "Musterartikel", "expiresOn": "2027-03-31"}
```

- Nur Funde, die es gerade gibt (`not_found`) und die sich kennzeichnen lassen (`not_acknowledgeable`).
- `expiresOn` ist der letzte Tag. Bei Sicherheitsprüfungen ist er Pflicht, höchstens 180 Tage voraus.

## `POST /v1/system-checks/results/{key}/acknowledgements/delete` – Kennzeichnung aufheben

Rechte wie beim Kennzeichnen. Rumpf: `entityId`, `reason`.

## `GET /v1/system-checks/heartbeat` – für Überwachungsdienste

Recht `systeminfo` / `heartbeat`, gedacht für einen Zugangsschlüssel mit einer Rolle, die sonst nichts darf. 200 mit `{"status": "ok"}` oder 503 mit `"code": "cron_late"` und `problems` (nur Arten, keine Namen). Als gewollt gekennzeichnete Probleme zählen nicht mit, sonst bliebe ein absichtlich ausgeschalteter Cronjob ein Dauerfehler. Überwachungsdienste sollten erst nach zwei Fehlversuchen melden.

## `GET /v1/system-checks/cron-alert` – E-Mail-Warnung lesen

Angemeldet, Recht `config` / `read`. `copied: true`: Die Domain des Hauptshops ist eine andere als beim Einschalten, die Warnung ruht. `command` ist die Zeile für die Crontab, `suggestion` die Adresse des Shops.

## `PUT /v1/system-checks/cron-alert` – E-Mail-Warnung ändern

Angemeldet, Recht `config` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Beim Einschalten, bei geänderten Empfängern und nach einem Domainwechsel geht zuerst eine Bestätigung hinaus; lehnt der Mailserver sie ab, wird nichts gespeichert (502, `send_failed`). Weitere Codes: `no_host` (422), `rate_limit` (429), `changed` (409).

## `POST /v1/system-checks/cron-alert/test` – Testmail

Angemeldet, Recht `config` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Geht nur an die gespeicherten Empfänger.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*
