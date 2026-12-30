# Admin-API: Benutzer, Rollen und Rechte

Modul `users-roles` der [Admin-API](./README.md). Anmeldung, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/users-roles.yaml`](./openapi/users-roles.yaml). Aufbau und Regeln im Code: [`../backend/users-roles.md`](../backend/users-roles.md).

## Gemeinsame Regeln

- **Lesen** geht mit Sitzung oder Zugangsschlüssel und dem Recht `usermanager` / `read`. **Ändern** geht nur mit Sitzung, `X-CSRF-Token` und bestätigtem Passwort.
- **Passwort bestätigen:** Ohne Bestätigung antwortet jede ändernde Anfrage `403` mit `code: password_required`. Dann `POST /v1/auth/confirm-password` senden und die Anfrage wiederholen. Die Bestätigung gilt fünf Minuten in dieser Sitzung.
- **Nicht mehr Rechte als man selbst:** Einen Benutzer oder eine Rolle ändert nur, wer alle Rechte der betroffenen Rolle hat, auch geerbte. Das gilt ebenso für eine Rolle, die zugewiesen oder kopiert wird (`403`, `code: role_exceeds`). „Alle Rechte“ (`admin`) vergeben und entziehen nur Administratoren (`administrators_only`).
- **Ein Administrator bleibt:** Mindestens ein aktiver Benutzer mit aktiver Administratorrolle muss übrig bleiben (`409`, `code: last_admin`). Gleichzeitige Änderungen warten aufeinander.
- **Sitzungen enden** nach einem neuen Passwort, Benutzernamen, Status oder einer neuen Rolle des Benutzers sowie nach neuem Namen, Status oder „alle Rechte“ einer Rolle. `signedOut: true` in der Antwort weist darauf hin.
- Passwort-Hash, API-Schlüssel und Sitzungskennung liefert die API nie; ein neuer API-Schlüssel steht einmal in der Antwort.
- `changed` und `force` schützen wie bei den anderen Modulen vor dem Überschreiben fremder Änderungen (`409`, `code: changed`).

## `POST /v1/auth/confirm-password` – Passwort bestätigen

Für jeden angemeldeten Benutzer, nicht mit Zugangsschlüssel. Inhalt `{"password": "…"}`, Antwort `{"validSeconds": 300}` und die Cookies der erneuerten Sitzung. Ein falsches Passwort (`422`, Feld `password`, `wrong`) zählt wie eine fehlgeschlagene Anmeldung und sperrt das Konto nach mehreren Versuchen.

## `GET /v1/users` – Benutzer

Recht `usermanager` / `read`. Liste nach dem Listen-Schema: `id`, `username`, `name`, `email`, `active`, `roleId`, `role`, `locale`, `lastLogin`, `locked` (nach falschen Anmeldungen gesperrt), `apiAccess`, `administrator` (Rolle hat alle Rechte), `editable` (der Aufrufer darf den Benutzer ändern), `self`. Suche in Benutzername, Name und E-Mail-Adresse.

## `GET /v1/users/schema` – Spalten der Benutzerliste

Recht `usermanager` / `read`.

## `GET /v1/users/form-options` – Auswahl für das Benutzerformular

Recht `usermanager` / `read`. `roles` (mit `assignable`: darf zugewiesen werden), `locales` (Sprachen aus der Grundeinstellung `backendLocales`), `minPasswordLength` und die Freitextfelder von `s_core_auth_attributes`.

## `GET /v1/users/{id}` – Benutzer lesen

Recht `usermanager` / `read`. Zusätzlich zur Liste: `localeId`, `extendedEditor`, `disabledCache`, `attributes`, `lockedUntil`, `failedLogins`, `activeTokens` (gültige Zugangsschlüssel, die der Benutzer angelegt hat) und `changed`.

## `POST /v1/users` – Benutzer anlegen

Recht `usermanager` / `create`. Pflicht: `username` (eindeutig), `name`, `email`, `roleId`, `localeId`, `password` (8 bis 255 Zeichen). Antwort `201`.

## `PUT /v1/users/{id}` – Benutzer ändern

Recht `usermanager` / `update`. Nur gesendete Felder ändern sich; `password` leer oder weggelassen behält das bisherige. Das eigene Konto kann nicht deaktiviert werden (`409`, `own_account`). Wer Passwort, Rolle oder Benutzernamen des eigenen Kontos ändert, muss sich neu anmelden; das eigene Passwort ändert man deshalb besser mit `POST /v1/profile/password`.

## `POST /v1/users/{id}/unlock` – Benutzer entsperren

Recht `usermanager` / `update`. Beendet die Sperre nach falschen Anmeldungen. Antwort `204`.

## `POST /v1/users/{id}/api-key` – API-Schlüssel anlegen

Recht `usermanager` / `update`. Zugang zur bisherigen REST-API (`/api`) mit den Rechten der Rolle, Anmeldung mit Basic (Benutzername und API-Schlüssel) über HTTPS; Digest nur, wenn es in den Einstellungen erlaubt ist. Ersetzt einen vorhandenen Schlüssel sofort. Antwort `201` mit `apiKey` (nur dieses eine Mal). Für die Admin-API sind [Zugangsschlüssel](./integration-tokens.md) gedacht.

## `DELETE /v1/users/{id}/api-key` – API-Zugang beenden

Recht `usermanager` / `update`. Antwort `204`.

## `DELETE /v1/users/{id}` – Benutzer löschen

Recht `usermanager` / `delete`. Das eigene Konto kann nicht gelöscht werden (`409`, `own_account`). Blogartikel bleiben, verlieren aber ihren Autor; darauf weist `409` mit `code: in_use` hin, mit `?force=1` wird trotzdem gelöscht. Einstellungen der Startseite werden mitgelöscht. Vom Benutzer angelegte Zugangsschlüssel bleiben gültig und müssen bei Bedarf widerrufen werden. Zwischengespeicherte Blogseiten mit dem Namen werden erneuert.

## `POST /v1/users/delete` – mehrere Benutzer löschen

Recht `usermanager` / `delete`. `{"ids": [1, 2], "force": false}`, höchstens 100. Antwort `{"deleted": [...], "failed": [{"id": 2, "code": "own_account"}]}`; Gründe: `not_found`, `own_account`, `role_exceeds`, `last_admin`, `in_use` (dann auch `forceable`, `suggestion` und `usages` wie beim Löschen eines Benutzers).

## `GET /v1/roles` – Rollen

Recht `usermanager` / `read`. `items`, nach Name sortiert: `id`, `name`, `description`, `enabled`, `admin` (alle Rechte), `administrator` (auch durch Vererbung), `source`, `parent`, `users` und `tokens` (Anzahl), `protected` (Rolle der Installation), `editable`, `own`, `changed`.

## `GET /v1/roles/{id}` – Rolle lesen

Recht `usermanager` / `read`. Wie ein Eintrag der Liste.

## `POST /v1/roles` – Rolle anlegen

Recht `usermanager` / `create`. `name` (eindeutig), `description`, `enabled` (Vorgabe `true`), `admin` (Vorgabe `false`) und `copyFrom`: Rolle, deren Rechte kopiert werden, auch die geerbten. Ohne `copyFrom` hat die Rolle keine Rechte. Antwort `201`.

## `PUT /v1/roles/{id}` – Rolle ändern

Recht `usermanager` / `update`. Bei `local_admins` sind Name, Status und „alle Rechte“ fest (`409`, `protected_role`). Die eigene Rolle kann nicht deaktiviert werden (`409`, `own_role`).

## `DELETE /v1/roles/{id}` – Rolle löschen

Recht `usermanager` / `delete`. `409` mit `code: in_use`, solange Benutzer, gültige Zugangsschlüssel oder erbende Rollen sie verwenden.

## `GET /v1/roles/{id}/privileges` – Rechte einer Rolle

Recht `usermanager` / `read`. `resources` enthält jeden Bereich mit `granted` (der ganze Bereich, auch später hinzukommende Rechte), `inherited`, `grantable` (der Aufrufer darf es vergeben), dem Namen des Plugins und den einzelnen Rechten in `privileges`; dort nennt `requires` die Rechte, die ein Recht braucht. `label` ist die Bezeichnung aus der `acl.xml` des Plugins in der Sprache des Benutzers, sonst `null`. `otherRules` zählt Regeln ohne Bereich, die nur erhalten bleiben.

## `PUT /v1/roles/{id}/privileges` – Rechte setzen

Recht `usermanager` / `update`. `resources` (ganze Bereiche) und `privileges` (einzelne Rechte) als vollständige Listen von IDs. Benötigte Rechte ergänzt der Server und nennt sie in `added`. Neue Rechte muss der Aufrufer selbst haben (`403`, `code: privilege_exceeds`, Liste in `privileges`). Rollen mit allen Rechten antworten `409`, `administrator_role`. Die Änderung gilt ab der nächsten Anfrage der Benutzer, ihre Sitzungen bleiben.

## `GET /v1/profile` – eigenes Profil

Für jeden angemeldeten Benutzer, nicht mit Zugangsschlüssel. Benutzername, Name, E-Mail-Adresse, Rolle, Sprache und die möglichen Sprachen.

## `PUT /v1/profile` – eigene Sprache ändern

Für jeden angemeldeten Benutzer. `{"localeId": 2}`; gilt sofort in beiden Backends. Hier ist keine Passwortbestätigung nötig.

## `POST /v1/profile/password` – eigenes Passwort ändern

Für jeden angemeldeten Benutzer. `{"currentPassword": "…", "newPassword": "…"}`, Antwort `204` mit den Cookies der erneuerten Sitzung. Andere Sitzungen des Benutzers enden.
