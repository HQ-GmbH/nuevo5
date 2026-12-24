# Spalten und Aktionen in Listen

Ein Plugin kann den Listen der Kunden, Bestellungen und Artikel im neuen Backend Spalten und Aktionen hinzufügen. Für eine Spalte genügt ein Dienst auf dem Server, die Oberfläche zeigt sie von selbst. Aktionen meldet das Skript des Plugins an.

Stand: 24.12.2026, SDK-Version 1.0. Klassen in `Nuevo5\PluginSdk\Listing`.

## 1. Spalte

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

<!-- plugin-sdk/examples/AcmeSizeAdvisor/SizeTableColumn.php -->
```php
<?php
// SPDX-License-Identifier: MIT-0

declare(strict_types=1);

namespace AcmeSizeAdvisor;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\PluginSdk\Listing\ExtraColumn;
use Nuevo5\PluginSdk\Listing\ListColumnProvider;

final class SizeTableColumn implements ListColumnProvider
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function list(): string
    {
        return 'articles';
    }

    public function rights(): array
    {
        return [['acme_size_advisor', 'read']];
    }

    public function columns(string $language): array
    {
        return [new ExtraColumn('table', $language === 'de' ? 'Größentabelle' : 'Size table', ExtraColumn::TYPE_TEXT)];
    }

    public function values(array $ids, array $columns, string $language): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT a.article_id, t.name FROM acme_size_table_article a JOIN acme_size_table t ON t.id = a.table_id WHERE a.article_id IN (:ids)',
            ['ids' => $ids],
            ['ids' => ArrayParameterType::INTEGER]
        );
        $values = [];
        foreach ($rows as $row) {
            $values[(int) $row['article_id']] = ['table' => $row['name']];
        }

        return $values;
    }
}
```

`Resources/services.xml`:

<!-- plugin-sdk/examples/AcmeSizeAdvisor/Resources/services.xml -->
```xml
<service id="AcmeSizeAdvisor\SizeTableColumn" class="AcmeSizeAdvisor\SizeTableColumn">
    <argument type="service" id="dbal_connection"/>
    <tag name="nuevo5.plugin_sdk.list_column"/>
</service>
```

- `list()`: `customers`, `orders` oder `articles`. Ein Dienst gehört zu einer Liste, kann dort aber mehrere Spalten haben.
- `rights()`: Eines der Rechte genügt. Wer keines hat, sieht die Spalte nicht und bekommt ihre Werte auch über die Admin-API nicht.
- `columns()` nennt nur Namen und Bezeichnungen und liest keine Daten.
- `values()` läuft **einmal je Seite** und nur, solange eine der Spalten eingeblendet ist. Lies alles mit **einer** Abfrage für alle IDs, höchstens 500. Fehlende IDs bleiben leer.
- In der Artikelliste hat jede Variante eine Zeile. `$ids` enthält die IDs der **Artikel**, jede einmal; alle Varianten zeigen denselben Wert.

| Typ | Erwarteter Wert | Anzeige |
|---|---|---|
| `text` | Text | als Text, HTML wird nicht ausgeführt |
| `integer`, `decimal` | Zahl, auch als Text aus der Datenbank | in der Schreibweise der Sprache |
| `money` | Zahl | bei Bestellungen in der Währung der Bestellung, sonst mit zwei Nachkommastellen |
| `boolean` | `true`, `false`, `1`, `0` | Ja, Nein |
| `date` | `2026-12-24` | Datum |
| `datetime` | `2026-12-24 14:05:00` | Datum und Uhrzeit |

Der Schlüssel der Spalte ist `ext.<Präfix>.<Name>`, das Präfix steht in `Resources/admin/extension.json`; ohne diese Datei gilt der technische Name des Plugins. Ändere Präfix und Name später nicht: Benutzer haben den Schlüssel in ihrer Spaltenauswahl und in Ansichten gespeichert.

## 2. Was der Benutzer sieht

- Die Spalte steht in der Spaltenauswahl unter „Spalten von Plugins“ und ist **ausgeblendet**, bis er sie einschaltet. Mit `visible: true` als viertem Wert von `ExtraColumn` ist sie eingeblendet, bis er sie ausblendet. Nutze das nur, wenn fast jeder die Spalte braucht.
- Höchstens 10 Spalten von Plugins gleichzeitig je Liste.
- Gespeicherte Ansichten enthalten auch Spalten von Plugins. Ist ein Plugin ausgeschaltet, fehlt seine Spalte; die Auswahl bleibt gespeichert und gilt wieder, sobald es eingeschaltet ist.
- Der Export enthält die eingeblendeten Spalten. Texte, die eine Tabellenkalkulation als Formel lesen würde, schützt der Shop.
- Sortieren und Filtern nach Spalten von Plugins ist nicht möglich.

**Personenbezogene Daten:** Der Export der Kunden und Bestellungen wird protokolliert, der Export der Artikel nicht. Eine Spalte der Artikelliste darf deshalb keine Angaben zu Personen enthalten.

## 3. Fehler und Zeitgrenze

- Eine Ausnahme in `values()` oder ein Wert, der nicht zum Typ passt: Die Zellen dieses Dienstes zeigen „–“, ein Hinweis über der Liste nennt das Plugin, Einzelheiten stehen im Core-Log. Die Liste selbst und die Spalten anderer Dienste bleiben.
- Abfragen werden nach 2 Sekunden je Dienst abgebrochen, nach 4 Sekunden für alle zusammen. Die Grenze gilt nur für die Datenbank. Rufe hier keine anderen Server auf: Hole solche Daten in einem Cronjob und lies sie aus einer eigenen Tabelle.
- Ein **Export bricht ab**, wenn sich eine Spalte nicht lesen lässt, statt leere Zellen zu liefern.
- `bin/console nuevo5:extension:check <Plugin>` meldet unbekannte Listen und Typen sowie ungültige und doppelte Namen.

## 4. Eigene Darstellung einer Zelle

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```js
// SPDX-License-Identifier: MIT-0
sdk.columns.cell('articles', 'table', () => sdk.load('cells/table.js'));
```

Die Komponente bekommt `value` und `recordId`. Sie wird einmal je Spalte geladen und für jede Zeile gezeichnet: Lade darin nichts nach. Bis sie geladen ist und bei einem Fehler beim Laden steht der Wert als Text da. Der Export enthält immer den Wert vom Server. Ein Klick auf einen Link oder Knopf in der Zelle öffnet nicht zusätzlich die Zeile.

## 5. Aktionen

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```js
// SPDX-License-Identifier: MIT-0
sdk.actions.add({
  place: 'selection', on: 'articles', name: 'assign', label: 'assign', max: 200,
  rights: [['acme_size_advisor', 'update']],
  confirm: { title: 'assignTitle', confirmLabel: 'assign' },
  run: async ({ ids }) => {
    const answer = await sdk.api.post(`${sdk.apiBase}/assign`, { ids });
    return { message: { key: 'assigned', values: { count: answer.done } }, failed: answer.failed, reload: true };
  },
});
```

| `place` | Wo | `run` bekommt |
|---|---|---|
| `row` | Menü am Ende jeder Zeile | `{ id }` |
| `selection` | „Weitere Aktionen“ in der Leiste über den ausgewählten Zeilen; Kästchen erscheinen auch, wenn nur ein Plugin Aktionen hat | `{ ids }`, höchstens `max`, ohne Angabe 500 |
| `toolbar` | Menü „Weitere“ über der Liste | `{}` |

- In der Artikelliste sind `id` und `ids` die IDs der Artikel. Sind mehrere Varianten eines Artikels ausgewählt, steht er einmal in `ids`.
- Rückfrage, Sperre während der Ausführung, Meldung und die Liste der Fehlschläge übernimmt das Backend. `failed` ist eine Liste aus `{ id, reason }`, `reload: true` lädt die Liste neu.
- Rechte blenden die Aktion nur aus. Prüfe sie zusätzlich in deiner Route.
- Für mehr als 500 Datensätze startet das Plugin einen Hintergrundlauf.

## 6. Admin-API

`GET /v1/customers/schema`, `/v1/orders/schema` und `/v1/articles/schema` nennen die Spalten unter `extensionColumns`. Die Listen liefern Werte nur auf Wunsch:

```
GET /v1/articles?limit=50&with=ext.acme-size-advisor.table
```

```json
{
  "data": [{"id": 12, "articleId": 4, "ext": {"acme-size-advisor": {"table": "Herrenschuhe"}}}],
  "meta": {"total": 1, "page": 1, "limit": 50, "next": null}
}
```

- `with` enthält höchstens 10 Schlüssel, durch Komma getrennt; sonst antwortet die API mit `400`.
- `meta.missingColumns` nennt Schlüssel, die es nicht gibt oder für die das Recht fehlt. `meta.extensionErrors` nennt Plugins, deren Werte sich nicht lesen ließen. Beide Felder fehlen, wenn es nichts zu nennen gibt.
- Ein Export mit einer solchen Spalte (`POST /v1/list-exports`) antwortet mit `409` und `code: plugin_columns`.
- Ohne `with` fragt der Shop kein Plugin nach Werten.
