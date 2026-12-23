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
| `path` | relativ zur Version; für Plugins `/plugins/<plugin-name-klein-mit-bindestrichen>/…`, damit sich Plugins und Kern nicht überschneiden |
| `name` | eindeutig, `plugin.<plugin_name>.<endpunkt>` (nur `a-z`, `0-9`, `_`, `.`) |
| `acl` | Pflicht: `public`, `authenticated` oder `ressource:recht` |
| `methods` | HTTP-Methoden, z. B. `['GET']` |
| `version` | Standard `1` |
| `query` | Query-Parameter, die der Endpunkt liest, z. B. `['q', 'limit', 'page', 'sort', 'filter']`; Standard keine. Bei Array-Parametern zählt der Wurzelname (`filter` erlaubt `filter[active]=1`). Nicht genannte Parameter ergeben `400` mit `unknownParameters` und `allowedParameters` |

Seit 21.12.2026 gilt die Regel zu `query` auch für Plugin-Endpunkte: Ein Endpunkt, der zum Beispiel `$request->query->get('q')` liest, muss `query: ['q']` angeben, sonst kommt `q` nie an. Listen mit `ListDefinition::parse()` brauchen `['filter', 'limit', 'page', 'q', 'sort']`. `bin/console nuevo5:admin-api:routes` zeigt die Parameter je Route in der Spalte „Query“.

Doppelte Namen oder doppelte Kombinationen aus Methode und Pfad brechen das Laden der Routen mit einer Fehlermeldung ab. Eine Route ohne `acl` gibt es nicht; `public` nur, wenn der Endpunkt wirklich ohne Anmeldung nutzbar sein soll.

Die ACL-Ressource legt das Plugin bei der Installation an, wie bisher für Ext-JS-Module (z. B. über `Shopware()->Acl()->createResource()` in der Plugin-Klasse). Eine Ressource, die es nicht gibt, ist nie erlaubt.

## 3. Registrieren

In `Resources/services.xml` des Plugins:

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```xml
<service id="AcmeExample\AdminApi\NoteController" class="AcmeExample\AdminApi\NoteController">
    <tag name="nuevo5.admin_api.controller"/>
</service>
```

Plugins melden mit weiteren Tags eigene Datensätze an, die dann Auswahlfelder, Übersetzungsdialog und Löschprüfung des neuen Backends kennen: `nuevo5.admin_api.entity_type`, `nuevo5.admin_api.translation_type` und `nuevo5.admin_api.usage_provider`. Beschreibung mit Beispielen: [`../backend/shared-records.md`](../backend/shared-records.md). Für Kacheln und Aufgaben der Startseite und für Treffer der globalen Suche: `nuevo5.admin_api.dashboard_tile`, `nuevo5.admin_api.dashboard_task` und `nuevo5.admin_api.search_provider`, siehe [`../backend/dashboard.md`](../backend/dashboard.md). Für eigene Berichte: `nuevo5.admin_api.report`, siehe [`../backend/reports.md`](../backend/reports.md).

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
