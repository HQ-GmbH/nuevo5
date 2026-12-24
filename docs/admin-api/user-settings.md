# Admin-API: Benutzereinstellungen

Modul `user-settings` der [Admin-API](./README.md). Anmeldung, Rechte und Fehler: [`README.md`](./README.md). Maschinenlesbar: [`openapi/user-settings.yaml`](./openapi/user-settings.yaml). Entscheidungen und Anleitung für eigene Einstellungen: [`../backend/user-settings.md`](../backend/user-settings.md).

Persönliche Einstellungen des angemeldeten Benutzers, z. B. Darstellung, Spalten und gespeicherte Ansichten. Beide Endpunkte wirken immer auf das eigene Konto; ein anderer Benutzer lässt sich nicht angeben. Ein Recht ist nicht nötig. Mit einem Zugangsschlüssel gibt es keine Benutzereinstellungen: `403` mit `code: session_required`.

| Name | Inhalt | Höchstgröße |
|---|---|---|
| `nuevo5.shell` | `theme` (`system`, `light`, `dark`), `menuHints` (Erklärungen im Menü), `favorites` (Einträge unter „Heute“, höchstens 20) | 16 KB |
| `nuevo5.home` | `tiles`: Kacheln der Startseite in eigener Reihenfolge mit `name` und `visible`; leer heißt Standardauswahl ([`dashboard.md`](./dashboard.md)) | 16 KB |
| `nuevo5.lists` | `hidden`: ausgeblendete Spalten je Liste, z. B. `{"/customers": ["email"]}`; `extra`: eingeschaltete Spalten von Plugins je Liste | 32 KB |
| `nuevo5.views` | `lists`: gespeicherte Ansichten je Liste (`id`, `name`, `path`, `query`, `hidden`, `extra`), höchstens 20 je Liste | 64 KB |
| `nuevo5.articles` | `columns`, `attributeColumns`: zusätzliche Spalten der Artikelübersicht | 16 KB |
| `nuevo5.snippets` | `set` (Shop und Sprache), `technical` (technische Namen) | 1 KB |
| `nuevo5.media` | `view` (`grid`, `table`), `limit` (24, 48, 96) | 1 KB |

Listen heißen wie ihr Endpunkt ohne `/v1`; Zahlen im Pfad sind durch `0` ersetzt, z. B. `/content-types/0/entries`.

## `GET /v1/user-settings/{name}` – Einstellung lesen

```json
{"name": "nuevo5.shell", "value": {"theme": "dark", "menuHints": true, "favorites": ["orders"]}, "stored": true}
```

Fehlende Eigenschaften sind mit dem Standard ergänzt. `stored: false` heißt: Es ist nichts gespeichert, oder der gespeicherte Wert ist ungültig; `value` ist dann der Standard. Das Ext-JS-Backend schreibt ungeprüft in dieselbe Tabelle, deshalb prüft der Endpunkt auch beim Lesen. Unbekannter Name: `404`.

## `PUT /v1/user-settings/{name}` – Einstellung speichern

Ersetzt den ganzen Wert, die letzte Änderung gilt. Mit Sitzung und `X-CSRF-Token`.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```json
{"value": {"theme": "dark", "menuHints": true}}
```

Die Antwort sieht aus wie beim Lesen. `422` nennt je Fehler `field` (z. B. `value.theme`) und `code`: `type`, `unknown` (nicht vorgesehen), `required`, `option`, `format`, `length` (Text oder ganzer Wert zu lang), `min`, `max` (auch zu viele Einträge), `duplicate`. Das Speichern steht nicht im Backend-Protokoll, da es nur die eigene Anzeige betrifft.
