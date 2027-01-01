# Benutzer, Rollen und Rechte

Modul `users-roles` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/users-roles.md`](../admin-api/users-roles.md).

## Bausteine

| Baustein | Aufgabe |
|---|---|
| `Nuevo5\AdminApi\Security\PasswordConfirmation` | bestätigt das eigene Passwort, gilt 300 Sekunden in der Sitzung und nur für denselben Benutzer |
| `Nuevo5\AdminApi\Security\AccessGuard` | Rahmen für jede Änderung an Benutzern, Rollen und Zugangsschlüsseln: Passwort, Transaktion, Schutz des letzten Administrators |
| `Nuevo5\AdminApi\Security\AccessActor` | der angemeldete Benutzer mit seinen Rechten: `assertCovers($roleId)`, `assertAdministrator()` |
| `Nuevo5\Components\Acl\BackendAccess` | dieselben Regeln ohne Admin-API, auch für das klassische Backend und die bisherige REST-API |
| `Nuevo5\Components\Acl\RoleRights` | Rechte aller Rollen mit Vererbung: `allows()`, `covers()`, `isAdministrator()` |

### Passwort für kritische Aktionen verlangen

Andere Module (Plugins einspielen, Themes hochladen) rufen vor der Aktion nur eine Methode auf:

```php
$this->passwordConfirmation->require($context);
```

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

Fehlt die Bestätigung, antwortet die API `403` mit `code: password_required`. Die Oberfläche braucht dafür nichts: `AdminApiClient` öffnet die Abfrage (`components/PasswordPrompt.vue`) und schickt die Anfrage danach einmal erneut. Bricht der Benutzer ab, kommt ein `ApiError` mit `code: password_cancelled`; `problemKey()` hat dafür einen Text. Mit einem Zugangsschlüssel ist die Aktion nicht möglich (`session_required`). Die Methode vor allen Änderungen aufrufen, denn die Anfrage wird wiederholt.

## Regeln

- **Reihenfolge der Sperren:** `BackendAccess::change()` sperrt zuerst alle Zeilen von `s_core_auth_roles`. Zwei gleichzeitige Änderungen an Rechten laufen dadurch nacheinander, und die zweite sieht das Ergebnis der ersten. Danach wird gezählt, wie viele aktive Benutzer mit aktiver Administratorrolle es vorher und nachher gibt; bleibt keiner, wird alles zurückgenommen. Neuer Code, der Benutzer, Rollen oder Regeln schreibt, gehört in diese Methode.
- **Eine Kontosperre** nach falschen Anmeldungen zählt nicht als Verlust eines Administrators, denn sie endet von selbst.
- **Vergleich von Rollen:** Rechte vergleicht `covers()` einschließlich Vererbung. „Ganzer Bereich“ ist mehr als die Summe der heutigen Einzelrechte, weil später Rechte hinzukommen können.
- **Regeln der Rolle:** Der Server ändert nur Regeln, die sich unterscheiden. Regeln ohne Bereich und geerbte Rechte bleiben unberührt.
- **Sitzungen:** Beendet wird eine Sitzung durch Leeren von `s_core_auth.sessionID`; beide Backends vergleichen den Wert bei jeder Anfrage. Geänderte Einzelrechte wirken ohne Abmeldung ab der nächsten Anfrage.
- **Inhalt der Sitzung:** `Nuevo5\Components\Auth\BackendIdentity` hält den angemeldeten Benutzer ohne Anmeldedaten und liest diese Felder bei Zugriff aus `s_core_auth`. `BackendIdentityStorage` entfernt sie auch aus Objekten von Plugins und aus Sitzungen von vor dem Update, dort mit der nächsten Anfrage. Nach einem Rückgang auf eine ältere Version `s_core_sessions_backend` leeren, denn sie kennt die Klasse nicht.
- **Geheimnisse:** Passwort-Parameter tragen `#[SensitiveParameter]`. Antworten und Protokoll enthalten weder Passwörter noch Schlüssel.

## Oberfläche

- Seiten: `/users`, `/users/{id}`, `/roles`, `/roles/{id}`, `/profile` (Konto-Menü oben rechts).
- `privileges.ts` enthält Gruppen und Abhängigkeiten, `i18nPrivileges.ts` die Namen und Erklärungen der Bereiche und Rechte. Ein neuer Bereich des Kerns wird in `AREAS` und in beiden Sprachen eingetragen; ein Test vergleicht beide. Bereiche von Plugins erscheinen unter „Weitere Bereiche und Plugins“ mit dem Namen des Plugins.
- `POWERFUL` kennzeichnet weitreichende Rechte, vor denen die Rückfrage beim Speichern warnt.

## Unterschiede zum klassischen Modul

- Bereiche und Rechte selbst (ACL-Ressourcen) legt man nicht mehr von Hand an oder löscht sie; das tun der Shop und die Plugins bei der Installation.
- Die übergeordnete Rolle wird angezeigt, ist aber nicht änderbar.
- Der API-Schlüssel wird nur beim Anlegen angezeigt. Das klassische Modul zeigt einen gespeicherten als `********`.
- Die Regeln zu Rechteausweitung, letztem Administrator und Sitzungen gelten auch im klassischen Modul und in der bisherigen REST-API (`/api/users`).
- `GET /api/users` und `GET /api/users/{id}` liefern `apiKey`, `sessionId`, `password` und `encoder` nie, auch nicht an Administratoren. Filter und Sortierung nach diesen Feldern beantwortet die REST-API mit Status 400. Setzen lassen sich API-Schlüssel und Passwort; ein beim Anlegen erzeugtes Passwort steht einmal in der Antwort.
