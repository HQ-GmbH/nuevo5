# Admin-API: Erweiterungen des Backends

Modul `plugin-sdk-server` der [Admin-API](./README.md). Anmeldung, Rechte und Fehler: [`README.md`](./README.md). Maschinenlesbar: [`openapi/plugin-sdk-server.yaml`](./openapi/plugin-sdk-server.yaml). Eigene Endpunkte, Rechte und Manifest eines Plugins: [`plugins.md`](./plugins.md). Aufbau und Prüfungen: [`../backend/plugin-sdk-server.md`](../backend/plugin-sdk-server.md).

## `GET /v1/extensions` – Erweiterungen

Angemeldet. Aktive Plugins mit `Resources/admin/extension.json`, in der Reihenfolge ihrer Installation.

```json
{
  "enabled": true, "sdk": "1.0", "state": "5b1c09e2",
  "data": [
    {"plugin": "AcmeSizeAdvisor", "label": "Größenberater", "version": "1.2.0", "prefix": "acme-size-advisor",
     "status": "ok", "sdk": ["1.0"],
     "baseUrl": "/custom/plugins/AcmeSizeAdvisor/Resources/admin/",
     "entry": "index.js", "styles": ["style.css"], "hash": "9f3c2a71b0d4e856"}
  ]
}
```

- `enabled`: `false`, wenn der Betreiber die Erweiterungen mit `plugin_extensions` in `config.php` ausgeschaltet hat; `data` ist dann leer.
- `state` ändert sich, sobald ein Plugin ein- oder ausgeschaltet oder aktualisiert wird. `GET /v1/menu` nennt denselben Wert als `extensions`, damit ein offenes Backend es bemerkt.
- `hash` ändert sich mit jeder Datei des Ordners und gehört als `?v=<hash>` an die Adressen von `entry` und `styles`.
- Bei jedem `status` außer `ok` fehlen `baseUrl`, `entry`, `styles` und `hash`. Wer das Recht `pluginmanager` / `read` hat, bekommt dann `message`, den Grund als Satz.

| `status` | Bedeutung |
|---|---|
| `ok` | kann geladen werden |
| `sdk_too_old` | das Plugin braucht eine neuere SDK-Version, als der Shop hat |
| `sdk_too_new` | das Plugin wurde für eine ältere Hauptversion gebaut |
| `invalid_manifest` | `extension.json` ist nicht lesbar oder eine Angabe unzulässig; `prefix` kann `null` und `sdk` leer sein |
| `prefix_taken` | ein früher installiertes aktives Plugin hat dasselbe Präfix |
| `not_public` | die Dateien liegen außerhalb des Shop-Ordners |
| `invalid_files` | eine genannte Datei fehlt, ein Name ist unzulässig, eine Verknüpfung, mehr als 300 Dateien oder mehr als 5 MB |
| `missing_rights` | die Rolle hat keines der genannten Rechte; nur mit `pluginmanager` / `read`, für andere fehlt der Eintrag |
