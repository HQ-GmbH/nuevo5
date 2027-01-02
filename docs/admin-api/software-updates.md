# Admin-API: Updates

Modul `software-updates` der [Admin-API](./README.md). Anmeldung, Rechte und Fehler: [`README.md`](./README.md). Maschinenlesbar mit allen Feldern: [`openapi/software-updates.yaml`](./openapi/software-updates.yaml).

Ändernde Aufrufe brauchen mit Sitzung zusätzlich `X-CSRF-Token`. Mit einem Zugangsschlüssel lassen sich Updates weder einschalten noch starten, weil beides das Passwort verlangt.

Gemeinsame Codes bei 409: `blocked` (in diesem Shop nicht möglich, Gründe in `blockers`), `disabled` (ausgeschaltet), `no_update`, `other_version` (inzwischen gibt es eine andere), `busy`.

## `GET /v1/software-updates` – Zustand

Recht `swagupdate` / `read`. Fragt keinen anderen Server. `repository` nennt das Repository auf GitHub, aus dessen Releases die Updates kommen. `update` ist das Update aus der letzten Suche oder `null`, `history` nennt die über das Backend gestarteten Updates.

## `PUT /v1/software-updates/settings` – ein- und ausschalten

Recht `swagupdate` / `update`; beim Einschalten von Updates oder Vorabversionen zusätzlich das bestätigte Passwort (403, `password_required`). Rumpf: `enabled`, `dailySearch`, `preReleases`, `changed`, `force`. `preReleases` bietet auch Betas und Release Candidates an. Ändert sich dadurch `usesPreReleases`, verfällt das bisher gefundene Update.

## `POST /v1/software-updates/search` – nach Updates suchen

Recht `swagupdate` / `update`. Antwortet mit dem Zustand. Ein Fehlschlag ist kein Fehler der Anfrage, sondern steht in `searchResult`: `unreachable`, `limited` (GitHub nimmt von dieser IP-Adresse vorerst keine Anfragen mehr an), `invalid`; sonst `current` oder `available`. Auch dann kann `update` gesetzt sein, mit dem Fund der vorigen Suche. Innerhalb von fünf Minuten, nach `unreachable` innerhalb einer Minute, nach `limited` innerhalb einer Stunde, kommt das letzte Ergebnis ohne neue Anfrage zurück.

## `POST /v1/software-updates/check` – Voraussetzungen prüfen

Recht `swagupdate` / `read`. Ändert nichts. Nach dem Herunterladen prüft der Aufruf auch die Schreibrechte für jede Datei des Pakets.

## `POST /v1/software-updates/download` – herunterladen

Recht `swagupdate` / `update`. Rumpf `{"version": "1.2.0"}`. Ein Schritt dauert wenige Sekunden; so oft aufrufen, bis `complete` gesetzt ist. Codes: `package` (Größe oder Prüfsumme falsch, wurde gelöscht), `not_writable`; 502 mit `unreachable` oder `limited`.

## `POST /v1/software-updates/unpack` – entpacken

Recht `swagupdate` / `update`. Rumpf und Wiederholung wie beim Herunterladen. Schreibt nur nach `files/update`.

## `POST /v1/software-updates/start` – Updater starten

Recht `swagupdate` / `update` und bestätigtes Passwort. Danach zeigt der Shop die Wartungsseite.

```json
{"version": "1.2.0", "backupDone": true, "restoreKnown": true, "acceptWarnings": false}
```

- Der Server prüft die Voraussetzungen noch einmal: `checks_failed` bei Fehlern, `warnings` bei nicht bestätigten Hinweisen, jeweils mit `updateChecks`.
- `accessCode` als Formularfeld per POST an `path` senden (unter dem Grundpfad des Shops). Der Code kommt nur einmal und gehört nicht in eine Adresse.

## `DELETE /v1/software-updates/package` – Paket löschen

Recht `swagupdate` / `update`. Löscht Paket und entpackte Dateien. 409 mit `running`, solange der Updater arbeitet.
