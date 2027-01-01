# Admin-API: eigene Endpunkte in Plugins

Plugins können der Admin-API eigene Endpunkte hinzufügen. Sie laufen mit derselben Anmeldung, demselben CSRF-Schutz, derselben Rechteprüfung und demselben Fehlerformat wie die Endpunkte des Kerns ([`README.md`](./README.md)).

Stand: 17.12.2026, Schritt C1a. Die Schnittstelle (`Nuevo5\AdminApi\Attribute\AdminRoute`, `AdminApiContext`, Tag `nuevo5.admin_api.controller`) ist Teil von `v1` und bleibt innerhalb von `v1` kompatibel.

## 1. Controller schreiben

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```php
<?php
// SPDX-License-Identifier: MIT-0

namespace AcmeExample\AdminApi;

use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

final class NoteController
{
    #[AdminRoute(path: '/plugins/acme-example/notes/{id}', methods: ['GET'], name: 'plugin.acme_example.note', acl: 'acme_example:read')]
    public function note(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        if ($id < 1) {
            throw ProblemException::notFound();
        }

        return ['id' => $id, 'text' => 'Hallo'];
    }

    #[AdminRoute(path: '/plugins/acme-example/notes', methods: ['POST'], name: 'plugin.acme_example.note_create', acl: 'acme_example:create')]
    public function create(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $text = JsonBody::string($body, 'text', 1000);

        return ['created' => true, 'text' => $text];
    }
}
```

- Die Methode bekommt die Anfrage (`Symfony\Component\HttpFoundation\Request`) und den `AdminApiContext` und gibt ein Array (wird als JSON gesendet) oder eine `Response` zurück.
- Platzhalter im Pfad wie `{id}` stehen in `$request->attributes`.
- Query-Parameter, die der Endpunkt liest, im Attribut unter `query` aufzählen (siehe Abschnitt 2); alle anderen beantwortet die API mit `400`, bevor die Methode aufgerufen wird.
- Fehler als `ProblemException` werfen. Andere Ausnahmen werden geloggt und als `500` ohne Einzelheiten beantwortet.
- `$context->getIdentity()` ist der angemeldete Benutzer, `$context->isAllowed('ressource', 'recht')` prüft weitere Rechte im Code.

## 2. Pfad, Name und Rechte

| Angabe | Regel |
|---|---|
| `path` | relativ zur Version; für Plugins `/plugins/<präfix>/…` mit dem Präfix aus `extension.json` (Abschnitt 6) |
| `name` | eindeutig, `plugin.<präfix_mit_unterstrichen>.<endpunkt>` (nur `a-z`, `0-9`, `_`, `.`) |
| `acl` | Pflicht: `public`, `authenticated` oder `ressource:recht` |
| `methods` | HTTP-Methoden, z. B. `['GET']` |
| `version` | Standard `1` |
| `query` | Query-Parameter, die der Endpunkt liest, z. B. `['q', 'limit', 'page', 'sort', 'filter']`; Standard keine. Bei Array-Parametern zählt der Wurzelname (`filter` erlaubt `filter[active]=1`). Nicht genannte Parameter ergeben `400` mit `unknownParameters` und `allowedParameters` |

Seit 21.12.2026 gilt die Regel zu `query` auch für Plugin-Endpunkte: Ein Endpunkt, der zum Beispiel `$request->query->get('q')` liest, muss `query: ['q']` angeben, sonst kommt `q` nie an. Schickt jemand `q[]=x`, antwortet die API mit `422`, wenn der Endpunkt mit `$request->query->get()` oder `getInt()` liest. Listen liest `$request->query->all()['name'] ?? []`. Listen mit `ListDefinition::parse()` brauchen `['filter', 'limit', 'page', 'q', 'sort']`. `bin/console nuevo5:admin-api:routes` zeigt die Parameter je Route in der Spalte „Query“.

Seit 23.12.2026 prüft der Shop diese Regeln. Hat das Plugin eine `extension.json`, lässt er eine Route weg, wenn Pfad oder Name nicht mit dem eigenen Präfix beginnt. Für alle Plugins entfällt sie, wenn der Name schon vergeben ist oder wenn eine frühere Route dieselben Anfragen beantwortet; das Core-Log nennt Plugin, Route und Grund. Alle anderen Routen funktionieren weiter. Ein Plugin ohne `extension.json` behält Routen außerhalb von `/plugins/<präfix>/`; der Prüfbefehl nennt sie als Hinweis. Beim Einschalten und Aktualisieren des Plugins führt ein solcher Fehler zur Ablehnung. Eine Route ohne `acl` gibt es nicht; `public` nur, wenn der Endpunkt wirklich ohne Anmeldung nutzbar sein soll.

Die Rechte nennt das Plugin in `Resources/acl.xml` (Abschnitt 7) oder legt sie wie bisher bei der Installation an, z. B. über `Shopware()->Acl()->createResource()` in der Plugin-Klasse. Ein Recht, das es nicht gibt, ist nie erlaubt; antwortet eine Route deshalb mit `403`, steht es im Core-Log.

## 3. Registrieren

In `Resources/services.xml` des Plugins:

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```xml
<service id="AcmeExample\AdminApi\NoteController" class="AcmeExample\AdminApi\NoteController">
    <tag name="nuevo5.admin_api.controller"/>
</service>
```

Dienste mit einem Tag des SDK immer einzeln eintragen, nicht über `<prototype>` oder `<instanceof>`: Dabei lädt der Shop die Klassen schon beim Lesen der Datei, und eine neue Hauptversion des SDK könnte ihn mit einem veralteten Plugin ganz anhalten.

Plugins melden mit weiteren Tags eigene Datensätze an, die dann Auswahlfelder, Übersetzungsdialog und Löschprüfung des neuen Backends kennen: `nuevo5.admin_api.entity_type`, `nuevo5.admin_api.translation_type` und `nuevo5.admin_api.usage_provider`. Beschreibung mit Beispielen: [`../backend/shared-records.md`](../backend/shared-records.md). Für Kacheln und Aufgaben der Startseite und für Treffer der globalen Suche: `nuevo5.admin_api.dashboard_tile`, `nuevo5.admin_api.dashboard_task` und `nuevo5.admin_api.search_provider`, siehe [`../backend/dashboard.md`](../backend/dashboard.md). Für eigene Berichte: `nuevo5.admin_api.report`, siehe [`../backend/reports.md`](../backend/reports.md). Für Elemente der Einkaufswelten: `nuevo5.admin_api.emotion_element`, siehe [`../plugins/einkaufswelt-elemente.md`](../plugins/einkaufswelt-elemente.md). Für die Systemprüfung: `nuevo5.plugin_sdk.system_check`, siehe [`../plugins/systempruefung.md`](../plugins/systempruefung.md). Für verschlüsselte Werte in eigenen Tabellen: `nuevo5.plugin_sdk.secret_store`, siehe [`../plugins/geheimnisse.md`](../plugins/geheimnisse.md).

Danach den Cache leeren. Prüfen:

```bash
bin/console nuevo5:admin-api:routes
```

## 4. Dokumentieren

Jedes Plugin beschreibt seine Endpunkte selbst, am besten als OpenAPI-Datei im Plugin. Die Dateien des Kerns (`docs/admin-api/openapi.yaml` und `docs/admin-api/openapi/`) enthalten nur Endpunkte des Kerns.

## 5. Sicherheit

- Schreibende Endpunkte (`POST`, `PUT`, `PATCH`, `DELETE`) sind automatisch durch den CSRF-Token geschützt; dafür muss nichts getan werden.
- Keine Passwörter, Tokens oder vollständigen Personendaten loggen.
- Eingaben immer prüfen (`JsonBody::string()` oder eigene Prüfung). SQL nur mit Parametern.

## 6. Manifest `Resources/admin/extension.json`

Nennt die SDK-Version, für die das Plugin gebaut ist, und das Präfix. Nötig für Erweiterungen des neuen Backends und empfohlen für jedes Plugin, das einen Dienst mit SDK-Tag anmeldet: Nur mit der Versionsangabe kann der Shop ein veraltetes Plugin geordnet weglassen.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```json
{
  "sdk": "1.0",
  "prefix": "acme-size-advisor",
  "entry": "index.js",
  "styles": ["style.css"],
  "rights": [["acme_size_advisor", "read"]]
}
```

| Feld | Regel |
|---|---|
| `sdk` | Pflicht. Kleinste passende Version, bei mehreren Hauptversionen eine Liste: `["1.2", "2.0"]` |
| `prefix` | Pflicht. Herstellername und Name des Plugins mit Bindestrich, z. B. `acme-size-advisor`: Kleinbuchstaben und Ziffern, mindestens ein Bindestrich, mit einem Buchstaben am Anfang, höchstens 32 Zeichen. Nie mehr ändern: Adressen und Routennamen hängen daran |
| `entry` | JavaScript-Modul der Erweiterung; ohne Oberfläche weglassen |
| `styles` | CSS-Dateien |
| `rights` | Die Erweiterung lädt nur, wer mindestens eines dieser Rechte hat; ohne Angabe jeder angemeldete Benutzer |
| `encryptSettings` | `true`: Der Shop speichert geheime Einstellungen des Plugins verschlüsselt; Vorgabe `false` ([Voraussetzungen](../plugins/sicherheit.md#verschlüsselt-speichern)) |
| `credentialRights` | Eines dieser Rechte braucht, wer geheime Einstellungen des Plugins ändert; ohne Angabe genügt `config` / `update` ([Beschreibung](../plugins/sicherheit.md#eigenes-recht-für-zugangsdaten)) |
| `credentialSettings` | Weitere Einstellungen, die dasselbe Recht brauchen; nur mit `credentialRights` |
| `storesSecrets` | `true`: Das Plugin hat verschlüsselte Werte in eigenen Tabellen und meldet sie mit einem Dienst an; Vorgabe `false` ([Anleitung](../plugins/geheimnisse.md)) |
| `replacedSettings` | Welche Seite ein Element der `config.xml` ersetzt, das nur das klassische Backend zeigt, z. B. `{"btnTest": "setup"}` ([Beschreibung](../plugins/oberflaeche.md#knöpfe-der-configxml-ersetzen)) |

Unbekannte Felder schreibt der Shop ins Core-Log, der Prüfbefehl meldet sie als Fehler. Dateinamen im Ordner: Kleinbuchstaben, Ziffern, `.`, `_` und `-`; Endungen `js`, `css`, `json`, `svg`, `png`, `webp`, `jpg` und `woff2`; keine Ordner `engine`, `files`, `templates`, `themes`, `web` oder `media`, denn die sperrt der Webserver. Höchstens 300 Dateien und 5 MB. **Der Ordner ist öffentlich abrufbar:** keine Schlüssel und keine Daten hineinlegen.

## 7. Rechte `Resources/acl.xml`

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```xml
<?xml version="1.0" encoding="utf-8"?>
<acl>
    <resource name="acme_size_advisor">
        <label lang="de">Größenberater</label>
        <label lang="en">Size advisor</label>
        <privilege name="read"/>
        <privilege name="update" requires="read"/>
    </resource>
</acl>
```

- Der Shop legt die Rechte vor `install()` und `update()` an, entfernt nach einem gelungenen Update, was nicht mehr in der Datei steht, und beim Deinstallieren mit Löschen der Daten alles. Ist die Datei vorhanden, muss sie deshalb **alle** Rechte des Plugins nennen, auch früher im Code angelegte. `createResource()` darf das Plugin dann nicht mehr aufrufen: Der Name ist schon vergeben, die Installation bräche ab.
- Namen: Kleinbuchstaben, Ziffern und Unterstriche, mit einem Buchstaben am Anfang. Die Ressource beginnt mit dem Präfix in Unterstrichform. Gehört sie schon dem Shop oder einem anderen Plugin, lehnt der Shop die Installation ab.
- `requires` nennt ein Recht derselben Ressource, das dazugehört.
- `label` erscheint bei den Rechten der Rollen. `read`, `create`, `update` und `delete` haben schon Texte.

## 8. Prüfen

```bash
bin/console nuevo5:extension:check AcmeSizeAdvisor
```

Prüft Manifest, Dateien, Dienste, Rechte und Routen; der Rückgabewert ist bei Fehlern 1. Einzelheiten: [`../backend/plugin-sdk-server.md`](../backend/plugin-sdk-server.md).

## 9. Weiter

- [Anleitung für Hersteller](../plugins/README.md): vom kleinsten Plugin bis zu Oberfläche, Ereignissen und [Webhooks](../plugins/webhooks.md).
- [Beispiel „Größenberater“](../../plugin-sdk/examples/README.md) mit Endpunkten, Rechten und Oberfläche.
- [Versionen](../plugins/version.md) und [Abbild der Schnittstelle](../../plugin-sdk/api/README.md): was zugesagt ist und wie Änderungen auffallen.
