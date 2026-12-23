# Admin-API: Anmeldung, Benutzer und Menü

Modul `core` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/core.yaml`](./openapi/core.yaml).

## `POST /v1/auth/login` – anmelden

Ohne Anmeldung. Inhalt: `username`, `password`, optional `localeId` (Sprache des Backends). Antwort wie unter „Anmeldung“.

## `POST /v1/auth/logout` – abmelden

Angemeldet, mit `X-CSRF-Token`. Antwort `204` ohne Inhalt; die Sitzung ist für beide Backends beendet.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
curl -b cookies.txt -X POST -H "X-CSRF-Token: $TOKEN" https://shop.example/admin-api/v1/auth/logout
```

## `GET /v1/me` – angemeldeter Benutzer

Angemeldet. Antwort wie bei der Anmeldung: Benutzer, Rolle (`id`, `name`, `admin` für die Administratorrolle mit allen Rechten), Sprache, CSRF-Token und die eingestellten Pfade. `privileges` nennt je ACL-Ressource die erlaubten Rechte, z. B. `{"article": ["read", "save"]}`, ohne erlaubte Rechte `{}`; es dient nur der Anzeige, jeder Endpunkt prüft sein Recht selbst. Mit einem Zugangsschlüssel beschreibt `user` den Schlüssel (`id` 0, `username` `integration:<name>`, Rolle des Schlüssels) und `csrfToken` ist `null`. `extensions` ist die leere Antwort von `GET /v1/extensions`, wenn kein aktives Plugin eine `extension.json` hat; sonst `null`, dann fragt das neue Backend dort nach.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
curl -b cookies.txt https://shop.example/admin-api/v1/me
```

## `GET /v1/menu` – Menü

Angemeldet. Das Hauptmenü des Backends aus der Menüverwaltung, in der Sprache des Benutzers, gefiltert nach den Rechten der Rolle (gleiche Regeln wie das Ext-JS-Menü). Kategorien ohne sichtbare Einträge fehlen.

```json
{"items": [
  {"id": 1, "label": "Artikel", "icon": "ico package_green", "controller": null, "action": null, "shortcut": null,
   "target": "legacy", "hasLegacyHandler": false, "plugin": null, "children": [
     {"id": 2, "label": "Anlegen", "icon": "sprite-inbox--plus", "controller": "Article", "action": "Detail",
      "shortcut": "STRG + ALT + N", "target": "legacy", "hasLegacyHandler": false, "plugin": null, "children": []}
  ]}
], "extensions": "5b1c09e2"}
```

`target` ist vorerst immer `legacy`: Der Eintrag öffnet das Ext-JS-Modul im Kompatibilitätsmodus. Das neue Backend bettet dazu `/backend/?nuevo5Embed=<id>` ein; das Ext-JS-Backend prüft den Eintrag dort mit denselben Regeln wie dieser Endpunkt. Sobald ein Modul im neuen Backend vorhanden ist, kommt ein weiterer Wert hinzu. `hasLegacyHandler` kennzeichnet Einträge, die im Ext-JS-Backend eigenen JavaScript-Code ausführen statt ein Modul zu öffnen. `plugin` ist der technische Name des Plugins, dem der Eintrag gehört. `extensions` ändert sich, sobald ein Plugin ein- oder ausgeschaltet oder aktualisiert wird (gleicher Wert wie `state` bei [`GET /v1/extensions`](./plugin-sdk-server.md)).
