# Module des neuen Backends: Aufbau und Beschreibungen

Jede Aufgabe des neuen Backends ist ein Modul mit eigenen Dateien. Ein neues Modul legt nur eigene Dateien an; gemeinsame Dateien ändert es nicht von Hand. So lassen sich Module gleichzeitig entwickeln, ohne dass sich Pull Requests gegenseitig stören. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md).

## Dateien eines Moduls

`<modul>` ist überall derselbe Name (Kleinbuchstaben, Ziffern, Bindestriche; nicht `plugins`, so heißt die Anleitung für Plugin-Hersteller):

| Datei | Inhalt | Geprüft durch |
|---|---|---|
| `engine/Shopware/Components/DependencyInjection/admin-api/<modul>.xml` | Dienste: Controller mit dem Tag `nuevo5.admin_api.controller`, Hilfsdienste, auch Konsolenbefehle (`console.command`), Cronjobs (`shopware.event_subscriber`) und Läufe (`nuevo5.background_run_handler`) des Moduls | `RoutingTest`: jede Datei ist importiert |
| `engine/Nuevo5/AdminApi/Controller/<Name>Controller.php` | Endpunkte mit `#[AdminRoute]`, Recht und `query` | `RoutingTest`, `RoutePathSegmentsTest`, `QueryParameterDeclarationTest` |
| `tests/Unit/AdminApi/routes/<modul>.php` | Tabelle aller Routen: Name => [Methode und Pfad, Recht] | `RoutingTest`, in beide Richtungen |
| `docs/admin-api/openapi/<modul>.yaml` | OpenAPI-Teil: `tags`, `paths`, `components` nur dieses Moduls | `OpenApiDocumentationTest` |
| `docs/admin-api/<modul>.md` | lesbare Anleitung, erste Zeile `# Admin-API: <Titel>`, je Endpunkt ein Abschnitt ``## `METHODE /v1/pfad` `` | `OpenApiDocumentationTest` |
| `docs/backend/<modul>.md` | Entscheidungen, Vergleich mit dem Ext-JS-Modul | – |
| `changelog.d/<modul>.md` | Einträge für Changelog, Featureliste und Handbuch ([Aufbau](../../changelog.d/README.md)) | `ChangelogFragmentsTest` |

Die Dienstdateien der geplanten Module gibt es schon, leer und in `admin-api.xml` importiert. Für ein Modul, das unten nicht steht, kommen eine Importzeile in `admin-api.xml` und eine Zeile in der Liste unten dazu; die übrigen Dateien finden die Tests und Befehle von selbst. Platzhalter wie `admin-api/*.xml` kann der Lader des Kerns nicht.

Weitere Regeln:

- Kein Endpunkt überschneidet sich mit einem anderen (z. B. `/v1/dinge/schema` und `/v1/dinge/{id}` ohne `requirements` für `id`); `RoutingTest` meldet das. Zwei Platzhalter an derselben Stelle gelten dabei immer als Überschneidung, auch wenn ihre `requirements` einander ausschließen: besser einen festen Pfadabschnitt verwenden, sonst das Paar in `RoutingTest::SEPARATE_ROUTES` eintragen. Die Reihenfolge der Module spielt deshalb keine Rolle.
- Protokoll: Der Handler schreibt jede erfolgreiche Änderung in das Backend-Protokoll, Module tun das nicht selbst. Eine schreibende Route, die nichts ändert, endet auf `.preview`, `.check`, `.analyze` oder `.step`, eine löschende auf `.delete`, `.delete_…` oder `_delete`, `.remove`, `.trash`, `.clear` oder `.revoke`. Der erste Teil des Namens ist der Bereich; er braucht einen Namen in `sysLogs.areas` (`admin-app/src/features/system-info/i18n.ts`, deutsch und englisch). Fehlt etwas davon, meldet es `ChangeLogTest` ([`system-info.md`](./system-info.md)).
- Migrationen: im Branch die nächste freie Nummer, die endgültige vergibt die Projektleitung beim Zusammenführen ([`CONTRIBUTING.md`](../../CONTRIBUTING.md), Abschnitt 4). Nie Nummernbereiche reservieren.
- Ladezeiten:
  - Der Container enthält die Routen des Kerns fertig vorbereitet (`Nuevo5\AdminApi\Routing\CoreRoutesPass`). Eine Anfrage erstellt deshalb nur ihren eigenen Controller. Controller von Plugins und dekorierte Controller des Kerns werden wie bisher erst in der Anfrage gelesen. Ein geänderter Controller baut den Container neu.
  - Listen mit vielen Joins rufen `ListDefinition::apply()` mit `$keysFirst` auf. Ein Join, der höchstens eine Zeile liefert und weder zum Filtern noch zum Sortieren gebraucht wird, kommt erst nach `apply()` dazu (`ListQuery::reads()`); Zählen und Suchen der Seite brauchen ihn nicht.
  - Seiten laden, was sie sicher brauchen, gleichzeitig und nicht nacheinander: `Promise.all` oder `session.api().readAhead(pfad)`, dessen Antwort das nächste `get(pfad)` übernimmt.
  - Messen mit vielen Daten: [`build/performance/`](../../build/performance/README.md).
- Bausteine für mehrere Module (Schemas in `docs/admin-api/openapi/_common.yaml`, gemeinsame Dienste) in einem eigenen kleinen Pull Request vorab ändern.

## OpenAPI und Endpunktliste zusammenführen

`docs/admin-api/openapi.yaml` wird aus `docs/admin-api/openapi/_common.yaml` (Kopf, Schlagwörter der ersten Module, gemeinsame Bausteine) und den Teilen der Module erzeugt und mit eingecheckt. Derselbe Befehl schreibt die Endpunktliste in [`docs/admin-api/README.md`](../admin-api/README.md#endpunkte) aus den Titeln der Seiten `docs/admin-api/<modul>.md`, in der Reihenfolge der Importe. Nur diese beiden Dateien teilen sich die Module, und nur der Befehl ändert sie:

```bash
php tools/admin-api/openapi.php           # schreibt openapi.yaml und die Endpunktliste
php tools/admin-api/openapi.php --check   # nur vergleichen
```

Der Befehl braucht keinen installierten Shop. Er bricht ab, wenn zwei Teile dasselbe Schlagwort (`tags`), denselben Pfad oder Baustein enthalten. Verwenden mehrere Module ein Schlagwort, steht es in `_common.yaml`. Ein veraltetes Ergebnis meldet `OpenApiDocumentationTest`. Nach einem Zusammenführungskonflikt in `openapi.yaml` oder in der Endpunktliste nicht von Hand auflösen, sondern den Befehl ausführen; nach dem Zusammenführen mehrerer Module ebenso.

## So testet ein Modul

| Ebene | Datei | Prüft |
|---|---|---|
| Unit-Test | `tests/Unit/AdminApi/<Name>Test.php` | Eingaben, Berechnungen, Sortierfelder; ohne Datenbank |
| Funktionstest | `tests/Functional/AdminApi/<Name>ApiTest.php` mit dem Trait `AdminApiBehaviour` | Endpunkte mit Datenbank, Rechte, Speichern; jede Antwort gegen die OpenAPI-Beschreibung |
| Oberfläche | `admin-app/tests/<modul>.test.ts` | Hilfsfunktionen ohne Browser |
| Browser | nichts anzulegen | jede Seite aus `module.ts` öffnet sich ohne Fehler, axe-core (WCAG 2.1 A/AA) |

Vorbild: Kunden (`CustomerApiTest.php`, `CustomerLoginApiTest.php`).

### Funktionstest

```php
class SupplierApiTest extends TestCase
{
    use AdminApiBehaviour;

    public function testUpdate(): void
    {
        $id = $this->insertSupplier('Alt');
        $this->signIn();

        $supplier = $this->requestJson(200, 'GET', '/v1/suppliers/' . $id);
        $change = ['changed' => $supplier['changed'], 'name' => 'Neu'];
        $this->requestJson(403, 'PUT', '/v1/suppliers/' . $id, $change, csrf: false);
        static::assertSame('Neu', $this->requestJson(200, 'PUT', '/v1/suppliers/' . $id, $change)['name']);
    }

    public function testPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('suppliers');

        $this->signInWithPrivileges(['supplier' => ['read']]);
        $this->requestJson(200, 'GET', '/v1/suppliers');
    }
}
```

| Methode | Zweck |
|---|---|
| `signIn()` | meldet den Administrator der Demodaten an; die folgenden Anfragen tragen Sitzung und CSRF-Token. Es gibt immer nur eine Anmeldung, die letzte gilt. |
| `signInWithPrivileges(['customer' => ['read']])` | legt Rolle und Benutzer mit genau diesen Rechten an und meldet ihn an; gibt die ID des Benutzers zurück |
| `requestJson(200, 'GET', $pfad, $json)` | sendet, erwartet den Status und gibt die Antwort als Array zurück. `csrf: false` ohne CSRF-Token, `signedIn: false` ohne Sitzung, `server: ['HTTP_AUTHORIZATION' => 'Bearer …']` für Zugangsschlüssel |
| `request(…)` | dasselbe mit dem `Response`, für Kopfzeilen und Dateien |
| `createRequest(…)`, `send($request)` | für Anfragen, die der Test noch ergänzt, z. B. um hochgeladene Dateien |
| `assertRoutesNeedPrivileges('<modul>')` | jeder Endpunkt aus `routes/<modul>.php` antwortet ohne Anmeldung mit 401 und ohne Rechte mit 403. Bei Endpunkten für jeden Angemeldeten (`authenticated`) nur 401: Prüft der Controller das Recht selbst, etwa je Typ, braucht das einen eigenen Test. |

- Der Trait enthält `ContainerTrait` und `DatabaseTransactionBehaviour`; nicht noch einmal einbinden. Nach jedem Test rollt er die Transaktion zurück und setzt Sitzung und ACL zurück. Dateien, die ein Test anlegt, löscht er selbst.
- Eigene Datensätze anlegen und nur diese prüfen, nicht mit festen IDs der Demodaten rechnen.
- Ruft der Test Dienste direkt auf, die Rechte prüfen, nach dem Anlegen von Rollen `$this->getContainer()->reset('acl')` aufrufen; `signIn()` macht das selbst.

### Antworten und OpenAPI

Jede Antwort muss so in `docs/admin-api/openapi.yaml` stehen: Endpunkt, Status, Medientyp und Inhalt, auch Fehlerantworten. Nach Änderungen an `openapi/<modul>.yaml` deshalb `php tools/admin-api/openapi.php` ausführen. Die Meldung nennt die Stelle, z. B. `$.items[0].attributes: array instead of object`. Dieses Beispiel ist der häufigste Fehler: Ein leeres PHP-Array wird in JSON zu `[]`; ein Objekt, das leer sein kann, braucht `(object)`.

- Strenger als JSON Schema: Ein Feld, das nicht beschrieben ist, ist ein Fehler, außer das Schema erlaubt weitere Felder (`additionalProperties`). Bei Fehlerantworten (`application/problem+json`) sind weitere Felder wie `code` erlaubt.
- Von Dateien (CSV, PDF) wird nur der Medientyp geprüft.
- Der Prüfer (`tests/OpenApi/SchemaChecker.php`) kennt nur die Teile von JSON Schema, die unsere Beschreibungen verwenden. Alles andere bricht mit einer Ausnahme ab, statt übergangen zu werden; dann dort ergänzen und in `SchemaCheckerTest` prüfen.
- Beispiele und Testdaten der Oberfläche lassen sich ohne Endpunkt prüfen: `OpenApiDescription::fromFile()->checkComponent('Customer', json_decode($json))`.
- Plugins mit eigener Beschreibung überschreiben `openApiDescription()` und geben `OpenApiDescription::fromFile(<eigene Datei>)` zurück.

### Seiten im Browser

`tests/accessibility/backend-axe.mjs` liest alle Seiten aus `admin-app/src/features/<modul>/module.ts` und öffnet sie als Administrator; ein neues Modul ist ohne Eintrag dabei. Eine Seite schlägt fehl, wenn

- sie nicht lädt, umleitet oder keine sichtbare `h1` hat,
- JavaScript einen Fehler wirft, der Server mit einem Fehler oder gar nicht antwortet,
- ein Vuetify-Baustein nicht registriert ist (leeres `<v-…>`),
- axe-core einen Befund der Schwere „critical“ oder „serious“ meldet (z. B. zu wenig Kontrast). „moderate“ und „minor“ stehen im Bericht und sind trotzdem zu beheben.

Seiten mit ID in der Adresse (`/customers/:id`) öffnet der Test über einen Link, den er auf den anderen Seiten findet. Eine Liste verlinkt ihre Datensätze deshalb mit echten Links (`:to`), nicht nur mit `@click`. Ohne Datensatz in den Demodaten prüft er nur die Anzeige „nicht gefunden“ und vermerkt das im Bericht; ebenso bei nicht eingeschalteten Funktionen (Plugin nicht installiert). Fehlt dabei eine sichtbare Meldung (`role="alert"` oder `"status"`), schlägt die Seite fehl. Dialoge, Reiter, Eingaben und die Bedienung per Tastatur prüft er nicht, das bleibt Handarbeit.

Lokal, mit installiertem Shop samt Demodaten und Chrome:

```bash
make admin-build
npm ci --ignore-scripts --prefix ./tests/accessibility
SW_HOST=localhost:8000 SW_BASE_PATH= bash .github/scripts/accessibility-backend.sh   # Bericht in var/accessibility-report-backend/
```

In der CI läuft er im Job „Barrierefreiheit Storefront und Backend (axe-core)“, der den Shop ohnehin installiert. Seit 23.12.2026 gehört der Job zu „CI-Ergebnis“ und ist damit Voraussetzung für jedes Zusammenführen.

## Module

Alle Module, auch die geplanten, deren Dienstdateien schon leer angelegt und importiert sind. Die Liste nennt absichtlich weder Stand noch Verweise, damit ein Modul sie nicht ändern muss; `OpenApiDocumentationTest` prüft, dass sie zu den Dienstdateien passt. Umgesetzt sind die Module der [Endpunktliste](../admin-api/README.md#endpunkte) und die Module ohne eigene Endpunkte, deren Dienstdatei Dienste enthält. Diagramme: [`charts.md`](./charts.md). Beschreibung eines Moduls: `<modul>.md` in diesem Ordner; fehlt sie, gilt [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md).

| Modul | Inhalt |
|---|---|
| `core` | Pfade, Sitzung, Anfragen, Anmeldung, angemeldeter Benutzer, Menü, Kompatibilitätsmodus |
| `user-settings` | Persönliche Einstellungen der Benutzer (Spalten, Ansichten, Darstellung) |
| `integration-tokens` | Zugangsschlüssel |
| `gpsr` | Artikel mit fehlenden Herstellerangaben |
| `plugin-migration` | Plugin-Migrationstool |
| `attributes` | Freitextfelder: Verwaltung, Feldbeschreibung und Formularteil |
| `customers` | Kunden, Adressen, „Als Kunde einloggen“ |
| `customer-streams` | Customer Streams |
| `articles` | Artikelübersicht und Artikelseite |
| `article-variants` | Konfigurator und Varianten |
| `article-import-export` | Import und Export von Artikeln |
| `article-mass-edit` | Filterbaukasten, Massen- und Zeilenbearbeitung |
| `background-runs` | Hintergrundverarbeitung der Läufe |
| `list-exports` | Export der Listen als CSV und XLSX |
| `orders` | Bestellungen, Dokumente, Status, Stapelverarbeitung |
| `plugin-config` | Plugin-Liste und Plugin-Konfiguration |
| `datev` | DATEV-Export |
| `shared-records` | Datensatzsuche, Übersetzungen und Verwendungsprüfung für alle Module |
| `media` | Medienverwaltung |
| `manufacturers` | Hersteller und Prämienartikel |
| `categories` | Kategoriebaum und Stammdaten |
| `category-articles` | Artikel, Listing und manuelle Sortierung einer Kategorie, Duplizieren |
| `properties` | Eigenschaften |
| `settings` | Grundeinstellungen: Rahmen und allgemeine Formulare |
| `taxes-customer-groups` | Steuern, Kundengruppen, Preisgruppen |
| `countries-currencies` | Länder, Zonen, Währungen, Lokalisierungen, Einheiten, Nummernkreise |
| `shops` | Shops und Sprachshops |
| `shop-pages` | Shopseiten und Seitengruppen |
| `payment-methods` | Zahlungsarten und Risikomanagement |
| `shipping-methods` | Versandarten und Feiertage |
| `search-settings` | Suche, Filter und Sortierungen |
| `document-settings` | PDF-Belege |
| `product-streams` | Product Streams |
| `caches` | Caches, Performance-Einstellungen, Sitemap |
| `maintenance-runs` | Wartungsläufe (SEO, Suche, Topseller, Warmup, Theme) |
| `users-roles` | Benutzer, Rollen, Rechte |
| `snippets` | Textbausteine |
| `plugin-management` | Plugins installieren, aktualisieren, entfernen |
| `shop-themes` | Theme-Manager |
| `forms` | Formulare |
| `system-info` | Systeminfo, Protokolle, Cronjobs |
| `system-check` | Systemprüfung: Ampel, Prüfungen, Warnung bei stehenden Cronjobs |
| `not-found-pages` | Nicht gefundene Seiten und Weiterleitungen |
| `missing-images` | Varianten ohne Bild, Bilder ohne Datei |
| `mail-templates` | E-Mail-Vorlagen |
| `mail-log` | E-Mail-Protokoll |
| `reviews` | Bewertungen |
| `stock-notifications` | Benachrichtigungen bei Verfügbarkeit |
| `blog` | Blog |
| `content-types` | Inhaltstypen: Verwaltung |
| `content-entries` | Inhaltstypen: Datensätze |
| `banners-partners` | Banner und Partnerprogramm |
| `vouchers` | Rabattaktionen und Gutscheine |
| `newsletters` | Newsletter |
| `product-exports` | Produktexporte |
| `reports` | Auswertungen und Übersicht |
| `cancelled-orders` | Abbruch-Analyse, Bankdaten der Bestellung |
| `dashboard` | Startseite, globale Suche |
| `setup-checklist` | Einrichtungs-Checkliste mit Kachel auf der Startseite |
| `migration-report` | Prüfbericht nach dem Umstieg von Shopware 5 |
| `emotions` | Einkaufswelten: Liste, Einstellungen, Templates |
| `emotion-autofill` | Einkaufswelten: freie Flächen mit Artikeln füllen ([Anleitung für Betreiber](./emotion-autofill-guide.md)) |
| `emotion-designer` | Einkaufswelten: Designer |
| `emotion-elements-content` | Einkaufswelten: Text-, Medien- und Plugin-Elemente |
| `emotion-elements-catalog` | Einkaufswelten: Banner, Artikel, Kategorien, Hersteller, Blog |
| `emotion-preview` | Einkaufswelten: Vorschau |
| `emotion-transfer` | Einkaufswelten: Vorlagen, Import, Export |
| `plugin-sdk-ui` | Plugin-SDK: Oberfläche |
| `plugin-sdk-server` | Plugin-SDK: Server |
| `plugin-events` | Plugin-SDK: Ereignisse nach dem Speichern |
| `plugin-list-columns` | Plugin-SDK: Listenspalten von Plugins |
| `webhooks` | Webhooks, ausgehend und eingehend |
| `software-updates` | Updates von nuevo5 aus dem Backend, Update-Hinweis auf der Startseite |
