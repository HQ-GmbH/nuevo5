# Admin-API: Webhooks

Modul `webhooks` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/webhooks.yaml`](./openapi/webhooks.yaml). Verhalten und Betrieb: [`../backend/webhooks.md`](../backend/webhooks.md). Seite im Backend: Einstellungen → Alle Einstellungen → Webhooks. Aufbau der Nachrichten und Prüfung der Signatur: [`../plugins/webhooks.md`](../plugins/webhooks.md).

Rechte: Ressource `webhooks` mit `read`, `create`, `update` und `delete`. Zugangsschlüssel dürfen nur lesen; jede Änderung verlangt eine Sitzung (`403`), alle ändernden Routen dazu `X-CSRF-Token`. „Passwort bestätigen“ heißt `POST /v1/auth/confirm-password`, sonst `403` mit `code: password_required`.

## `GET /v1/webhooks` – Webhooks auflisten

Recht `read`. Liste mit Name, Host der Adresse (der Rest kann einen Schlüssel enthalten), Ereignissen, Zustand und Zahl der wartenden Nachrichten (`open`).

- `active: false` mit `disabledReason`: vom Shop abgeschaltet. `failing` – fünf Tage lang nichts angenommen, `gone` – der Empfänger hat mit `410` geantwortet.
- `pausedUntil`: Der Empfänger war nicht erreichbar, bis dahin sendet der Shop nichts.

## `GET /v1/webhooks/schema` – Spalten der Webhooks

Recht `read`. Listenschema zum Sortieren, Filtern und Suchen.

## `GET /v1/webhooks/event-types` – Ereignisse

Recht `read`. Alle Typen, die ein Webhook abonnieren kann, mit Bezeichnung in der Sprache des Benutzers.

## `GET /v1/webhooks/settings` – Schalter lesen

Recht `read`. `enabled`: ob der Shop Webhooks sendet, Vorgabe aus. `allowed: false`: in der `config.php` verboten.

## `PUT /v1/webhooks/settings` – Webhooks ein- oder ausschalten

Recht `update`. Inhalt: `enabled`, `changed` aus der letzten Antwort (oder `null` mit `force: true`). Einschalten: Passwort bestätigen. `409` mit `code: changed` oder `blocked` (in der `config.php` verboten).

## `GET /v1/webhooks/{id}` – Webhook lesen

Recht `read`. Zusätzlich die ganze Adresse (`url`), das Ende des alten Geheimnisses (`previousSecretUntil`) und `changed` zum Speichern. Das Geheimnis gibt keine Route zurück.

## `POST /v1/webhooks` – Webhook anlegen

Recht `create`, Passwort bestätigen (geprüft erst, wenn die Felder gültig sind, sonst `422`). Inhalt:

| Feld | Bedeutung |
|---|---|
| `name` | 1 bis 100 Zeichen |
| `url` | `https`, Port 443 oder über 1023, aus dem Internet erreichbar. Fehlercodes: `invalid`, `https`, `port`, `host` (nicht auflösbar oder internes Netz) |
| `events` | mindestens ein Typ aus `/v1/webhooks/event-types` |
| `ignoreTokenId` | Änderungen mit diesem Zugangsschlüssel nicht melden, oder `null` |
| `active` | `true` oder `false` |

Antwort `201` mit `id` und `secret`. **Das Geheimnis steht nur in dieser Antwort.** Höchstens 50 Webhooks (`409`, `code: limit`).

## `PUT /v1/webhooks/{id}` – Webhook ändern

Recht `update`. Alle Felder wie beim Anlegen, dazu `changed`, oder `null` mit `force: true` (`409`, `code: changed`). Eine neue Adresse verlangt das bestätigte Passwort. Einschalten und eine neue Adresse löschen Fehlerzähler und Pause.

## `DELETE /v1/webhooks/{id}` – Webhook löschen

Recht `delete`. Löscht auch wartende Nachrichten und das Protokoll. Antwort `204`.

## `POST /v1/webhooks/{id}/secret` – Geheimnis wechseln

Recht `update`, Passwort bestätigen. Antwort mit `secret`, nur dieses eine Mal, und `previousSecretUntil`: 24 Stunden lang trägt jede Nachricht eine Signatur mit dem neuen und eine mit dem alten Geheimnis.

## `POST /v1/webhooks/{id}/test` – Testnachricht senden

Recht `update`. Sendet sofort `webhook.test`, auch wenn der Webhook aus ist. Antwort: `delivered`, `status`, `durationMs`, `error`. Ein Fehlschlag zählt nicht als Ausfall. `409` mit `code: off`, solange der Shop keine Webhooks sendet.

## `GET /v1/webhook-deliveries` – Protokoll

Recht `read`. Eine Zeile je Änderung und Webhook; Zeilen mit gleicher `messageId` gingen als eine Nachricht hinaus. `status`: `open`, `done` oder `failed`.

| `error` | Bedeutung |
|---|---|
| `host` | Name nicht auflösbar oder internes Netz |
| `connection`, `timeout`, `tls` | nicht erreichbar, keine Antwort in 10 Sekunden, Zertifikat ungültig |
| `redirect` | Umleitung; der Shop folgt ihr nicht |
| `status` | andere Antwort als 200 bis 299, siehe `responseStatus` |
| `interrupted` | PHP wurde beim letzten Versuch beendet |
| `disabled` | Webhook vor dem Senden abgeschaltet |

## `GET /v1/webhook-deliveries/schema` – Spalten des Protokolls

Recht `read`. Listenschema zum Sortieren, Filtern und Suchen.

## `POST /v1/webhook-deliveries/resend` – Erneut senden

Recht `update`. Inhalt: `ids`, höchstens 500. Zeilen derselben Nachricht kommen mit, die `webhook-id` bleibt gleich. Übergangen werden wartende Nachrichten, Testnachrichten und Webhooks, die aus sind. Antwort: `count`, die Zahl der Zeilen, die wieder warten.
