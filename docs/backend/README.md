# Module des neuen Backends: Aufbau und Beschreibungen

Jede Aufgabe des neuen Backends ist ein Modul mit eigenen Dateien. Ein neues Modul legt nur eigene Dateien an; gemeinsame Dateien ändert es nicht. So lassen sich Module gleichzeitig entwickeln, ohne dass sich Pull Requests gegenseitig stören. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md).

## Dateien eines Moduls

`<modul>` ist überall derselbe Name (Kleinbuchstaben, Ziffern, Bindestriche; nicht `plugins`, so heißt die Anleitung für Plugin-Hersteller):

| Datei | Inhalt | Geprüft durch |
|---|---|---|
| `engine/Shopware/Components/DependencyInjection/admin-api/<modul>.xml` | Dienste: Controller mit dem Tag `nuevo5.admin_api.controller`, Hilfsdienste, auch Konsolenbefehle (`console.command`), Cronjobs (`shopware.event_subscriber`) und Läufe (`nuevo5.background_run_handler`) des Moduls | `RoutingTest`: jede Datei ist importiert |
| `engine/Nuevo5/AdminApi/Controller/<Name>Controller.php` | Endpunkte mit `#[AdminRoute]`, Recht und `query` | `RoutingTest`, `RoutePathSegmentsTest`, `QueryParameterDeclarationTest` |
| `tests/Unit/AdminApi/routes/<modul>.php` | Tabelle aller Routen: Name => [Methode und Pfad, Recht] | `RoutingTest`, in beide Richtungen |
| `docs/admin-api/openapi/<modul>.yaml` | OpenAPI-Teil: `tags`, `paths`, `components` nur dieses Moduls | `OpenApiDocumentationTest` |
| `docs/admin-api/<modul>.md` | lesbare Anleitung, je Endpunkt ein Abschnitt ``## `METHODE /v1/pfad` `` | `OpenApiDocumentationTest` |
| `docs/backend/<modul>.md` | Entscheidungen, Vergleich mit dem Ext-JS-Modul | – |
| `changelog.d/<modul>.md` | Einträge für Changelog, Featureliste und Handbuch ([Aufbau](../../changelog.d/README.md)) | `ChangelogFragmentsTest` |

Die Dienstdateien der geplanten Module gibt es schon, leer und in `admin-api.xml` importiert. Für ein Modul, das unten nicht steht, kommt eine Importzeile in `admin-api.xml` dazu; die übrigen Dateien finden die Tests und Befehle von selbst. Platzhalter wie `admin-api/*.xml` kann der Lader des Kerns nicht.

Weitere Regeln:

- Kein Endpunkt überschneidet sich mit einem anderen (z. B. `/v1/dinge/schema` und `/v1/dinge/{id}` ohne `requirements` für `id`); `RoutingTest` meldet das. Die Reihenfolge der Module spielt deshalb keine Rolle.
- Migrationen: im Branch die nächste freie Nummer, die endgültige vergibt die Projektleitung beim Zusammenführen ([`CONTRIBUTING.md`](../../CONTRIBUTING.md), Abschnitt 4). Nie Nummernbereiche reservieren.
- Bausteine für mehrere Module (Schemas in `docs/admin-api/openapi/_common.yaml`, gemeinsame Dienste) in einem eigenen kleinen Pull Request vorab ändern.

## OpenAPI zusammenführen

`docs/admin-api/openapi.yaml` wird aus `docs/admin-api/openapi/_common.yaml` (Kopf, Schlagwörter der ersten Module, gemeinsame Bausteine) und den Teilen der Module erzeugt und mit eingecheckt:

```bash
php tools/admin-api/openapi.php           # schreibt openapi.yaml
php tools/admin-api/openapi.php --check   # nur vergleichen
```

Der Befehl braucht keinen installierten Shop. Er bricht ab, wenn zwei Teile denselben Pfad oder Baustein enthalten. Ein veraltetes Ergebnis meldet `OpenApiDocumentationTest`. Nach einem Zusammenführungskonflikt in `openapi.yaml` nicht von Hand auflösen, sondern den Befehl ausführen; nach dem Zusammenführen mehrerer Module ebenso.

## Vorhandene Module

| Modul | Inhalt | Beschreibung | Endpunkte |
|---|---|---|---|
| `core` | Pfade, Sitzung, Anfragen, Anmeldung, angemeldeter Benutzer, Menü, Kompatibilitätsmodus | – | [core.md](../admin-api/core.md) |
| `integration-tokens` | Zugangsschlüssel und Rollenauswahl | – | [integration-tokens.md](../admin-api/integration-tokens.md) |
| `gpsr` | Artikel mit fehlenden Herstellerangaben | – | [gpsr.md](../admin-api/gpsr.md) |
| `plugin-migration` | Plugin-Migrationstool | [plugin-migration.md](./plugin-migration.md) | [plugin-migration.md](../admin-api/plugin-migration.md) |
| `attributes` | Feldbeschreibung und Formularteil der Freitextfelder | – | [attributes.md](../admin-api/attributes.md) |
| `customers` | Kunden, Adressen, „Als Kunde einloggen“ | [customers.md](./customers.md) | [customers.md](../admin-api/customers.md) |
| `customer-streams` | Customer Streams | [customer-streams.md](./customer-streams.md) | [customer-streams.md](../admin-api/customer-streams.md) |
| `articles` | Artikelübersicht und Artikelseite | [articles.md](./articles.md) | [articles.md](../admin-api/articles.md) |
| `article-variants` | Konfigurator und Varianten | [article-variants.md](./article-variants.md) | [article-variants.md](../admin-api/article-variants.md) |
| `article-import-export` | Import und Export von Artikeln | [article-import-export.md](./article-import-export.md) | [article-import-export.md](../admin-api/article-import-export.md) |
| `article-mass-edit` | Filterbaukasten, Massen- und Zeilenbearbeitung | [article-mass-edit.md](./article-mass-edit.md) | [article-mass-edit.md](../admin-api/article-mass-edit.md) |
| `background-runs` | Hintergrundverarbeitung der Läufe | [background-runs.md](./background-runs.md) | [background-runs.md](../admin-api/background-runs.md) |
| `orders` | Bestellungen, Dokumente, Status, Stapelverarbeitung | [orders.md](./orders.md) | [orders.md](../admin-api/orders.md) |
| `plugin-config` | Plugin-Liste und Plugin-Konfiguration | – | [plugin-config.md](../admin-api/plugin-config.md) |
| `datev` | DATEV-Export | [datev.md](./datev.md) | [datev.md](../admin-api/datev.md) |

Ohne eigene Beschreibung gilt [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md).

## Geplante Module

Leer angelegt und importiert:

| Modul | Inhalt |
|---|---|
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
| `attribute-management` | Freitextfeld-Verwaltung |
| `snippets` | Textbausteine |
| `plugin-management` | Plugins installieren, aktualisieren, entfernen |
| `shop-themes` | Theme-Manager |
| `forms` | Formulare |
| `system-info` | Systeminfo, Protokolle, Cronjobs |
| `mail-templates` | E-Mail-Vorlagen |
| `mail-log-reviews` | E-Mail-Protokoll, Bewertungen, Benachrichtigungen |
| `blog` | Blog |
| `content-types` | Inhaltstypen: Verwaltung |
| `content-type-entries` | Inhaltstypen: Datensätze |
| `banners-partners` | Banner und Partnerprogramm |
| `vouchers` | Gutscheine |
| `newsletters` | Newsletter |
| `product-exports` | Produktexporte |
| `reports` | Auswertungen und Übersicht |
| `cancelled-orders` | Abbruch-Analyse, Bankdaten der Bestellung |
| `dashboard` | Startseite, globale Suche |
| `setup-checklist` | Einrichtungs-Checkliste, Update-Hinweis |
| `emotions` | Einkaufswelten: Liste, Einstellungen, Templates |
| `emotion-designer` | Einkaufswelten: Designer |
| `emotion-elements-content` | Einkaufswelten: Text-, Medien- und Plugin-Elemente |
| `emotion-elements-catalog` | Einkaufswelten: Banner, Artikel, Kategorien, Hersteller, Blog |
| `emotion-preview` | Einkaufswelten: Vorschau |
| `emotion-transfer` | Einkaufswelten: Vorlagen, Import, Export |
| `plugin-sdk-ui` | Plugin-SDK: Oberfläche |
| `plugin-sdk-server` | Plugin-SDK: Server |
