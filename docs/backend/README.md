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
- Migrationen: im Branch die nächste freie Nummer, die endgültige vergibt die Projektleitung beim Zusammenführen ([`CONTRIBUTING.md`](../../CONTRIBUTING.md), Abschnitt 4). Nie Nummernbereiche reservieren.
- Bausteine für mehrere Module (Schemas in `docs/admin-api/openapi/_common.yaml`, gemeinsame Dienste) in einem eigenen kleinen Pull Request vorab ändern.

## OpenAPI und Endpunktliste zusammenführen

`docs/admin-api/openapi.yaml` wird aus `docs/admin-api/openapi/_common.yaml` (Kopf, Schlagwörter der ersten Module, gemeinsame Bausteine) und den Teilen der Module erzeugt und mit eingecheckt. Derselbe Befehl schreibt die Endpunktliste in [`docs/admin-api/README.md`](../admin-api/README.md#endpunkte) aus den Titeln der Seiten `docs/admin-api/<modul>.md`, in der Reihenfolge der Importe. Nur diese beiden Dateien teilen sich die Module, und nur der Befehl ändert sie:

```bash
php tools/admin-api/openapi.php           # schreibt openapi.yaml und die Endpunktliste
php tools/admin-api/openapi.php --check   # nur vergleichen
```

Der Befehl braucht keinen installierten Shop. Er bricht ab, wenn zwei Teile dasselbe Schlagwort (`tags`), denselben Pfad oder Baustein enthalten. Verwenden mehrere Module ein Schlagwort, steht es in `_common.yaml`. Ein veraltetes Ergebnis meldet `OpenApiDocumentationTest`. Nach einem Zusammenführungskonflikt in `openapi.yaml` oder in der Endpunktliste nicht von Hand auflösen, sondern den Befehl ausführen; nach dem Zusammenführen mehrerer Module ebenso.

## Module

Alle Module, auch die geplanten, deren Dienstdateien schon leer angelegt und importiert sind. Die Liste nennt absichtlich weder Stand noch Verweise, damit ein Modul sie nicht ändern muss; `OpenApiDocumentationTest` prüft, dass sie zu den Dienstdateien passt. Umgesetzt sind die Module der [Endpunktliste](../admin-api/README.md#endpunkte) und die Module ohne eigene Endpunkte, deren Dienstdatei Dienste enthält. Diagramme: [`charts.md`](./charts.md). Beschreibung eines Moduls: `<modul>.md` in diesem Ordner; fehlt sie, gilt [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md).

| Modul | Inhalt |
|---|---|
| `core` | Pfade, Sitzung, Anfragen, Anmeldung, angemeldeter Benutzer, Menü, Kompatibilitätsmodus |
| `integration-tokens` | Zugangsschlüssel und Rollenauswahl |
| `gpsr` | Artikel mit fehlenden Herstellerangaben |
| `plugin-migration` | Plugin-Migrationstool |
| `attributes` | Feldbeschreibung und Formularteil der Freitextfelder |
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
