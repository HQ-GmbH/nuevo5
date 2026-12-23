# Datensatzsuche, Übersetzungen, Verwendung und gemeinsame Dienste

Modul `shared-records` des neuen Backends und Dienste, die mehrere Module brauchen. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/shared-records.md`](../admin-api/shared-records.md), dazu [Medien](../admin-api/media.md), [Kategorien](../admin-api/categories.md) und [Shops](../admin-api/shops.md). Umgesetzt am 21.12.2026.

Module und Plugins ergänzen eigene Typen über Dienst-Tags und ändern dafür keine gemeinsame Datei:

| Tag | Interface | Zweck |
|---|---|---|
| `nuevo5.admin_api.entity_type` | `Nuevo5\AdminApi\Entity\EntityType` | Datensätze suchen und auflösen |
| `nuevo5.admin_api.entity_type_provider` | `Nuevo5\AdminApi\Entity\EntityTypeProvider` | mehrere Typen, auch solche, deren Zahl erst zur Laufzeit feststeht |
| `nuevo5.admin_api.translation_type` | `Nuevo5\AdminApi\Translation\TranslationType` | übersetzbare Felder |
| `nuevo5.admin_api.translation_type_provider` | `Nuevo5\AdminApi\Translation\TranslationTypeProvider` | wie oben für mehrere Typen |
| `nuevo5.admin_api.usage_provider` | `Nuevo5\AdminApi\Usage\UsageProvider` | Verwendung eines Datensatzes melden; mit dem Attribut `record-type`, siehe unten |
| `nuevo5.admin_api.usage_provider_source` | `Nuevo5\AdminApi\Usage\UsageProviderSource` | wie oben für Typen, die erst zur Laufzeit feststehen |

## Rechte

- Die Routen verlangen nur eine Anmeldung; der Controller prüft das Recht des Typs (`RegisteredRights`), bevor er etwas liest. Ein Typ nennt eine Liste von Paaren aus Ressource und Recht, eines genügt. Eine leere Liste ist ein Fehler im Code und bricht beim Laden ab. Nur Entitätstypen dürfen mit `null` ausdrücklich für jeden angemeldeten Benutzer offen sein; das gilt für Katalog- und Stammdaten, die viele Formulare zur Auswahl anbieten, und nur für die Anzeigefelder.
- Die Rechte der Kerntypen kommen aus `Nuevo5\Components\Acl\EntityAccess`, das auch das klassische Backend nutzt. Medien sind strenger (`mediamanager:read`), Filter und Sortierungen erlauben zusätzlich `category:read`.
- `PrivilegeList` liefert die Rechte des Benutzers für `GET /v1/me`. Sie dienen nur der Anzeige.

## Eigener Entitätstyp

Für eine Tabelle genügt `TableEntityType`; Spalten und Verknüpfungen stehen fest im Konstruktor, Werte aus der Anfrage werden nur gebunden. Namen von Typen aus Plugins beginnen mit dem Namen des Plugins, z. B. `acme-example-recipe`. Bei einem doppelten Namen fehlt der Typ des späteren Plugins, das Core-Log nennt beide Klassen; Kerntypen lassen sich nicht ersetzen. `GET /v1/entities` nennt als `plugin` den ersten Teil des Klassennamens, bei `TableEntityType` den der Klasse, die den Typ liefert; deshalb solche Typen über einen `EntityTypeProvider` anmelden.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```php
final class RecipeTypes implements EntityTypeProvider
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function types(): iterable
    {
        yield new TableEntityType(
            $this->connection,
            'acme-example-recipe',
            [['acme_example', 'read']],
            's_plugin_acme_recipes r',
            'r.id',
            'r.name',
            active: 'r.active',
            search: ['r.name'],
        );
    }
}
```

```xml
<service id="acme_example.admin_api.recipe_types" class="AcmeExample\AdminApi\RecipeTypes">
    <argument type="service" id="dbal_connection"/>
    <tag name="nuevo5.admin_api.entity_type_provider"/>
</service>
```

## Übersetzungen

- Gespeichert wird in `s_core_translations`, im Format des klassischen Backends. Je Typ entweder eine Zeile je Datensatz oder ein gemeinsamer Datensatz je Shop für alle IDs (`config_payment`, `config_dispatch`, `config_countries` und weitere).
- `TranslationStore` liest vor dem Schreiben den gespeicherten Stand mit gesperrter Zeile, ändert nur die gesendeten Felder der eigenen ID und schreibt alles andere unverändert zurück. Das klassische Backend überschreibt den gemeinsamen Datensatz beim gleichzeitigen Speichern. Lässt sich der gemeinsame Datensatz nicht lesen, wird nicht gespeichert (`409`, `unreadable`), damit keine fremden Übersetzungen verloren gehen.
- Die gemeinsamen Datensätze sperrt und liest der Dienst mit eigenem SQL, weil `Shopware_Components_Translation` weder sperren noch eine ID ohne Eintrag lesen kann. Die Umrechnung der Schlüssel und das Speichern der Einzelzeilen bleiben bei der Komponente.
- Objekttypen mit eigenem Editor (Artikel, Varianten, Elemente der Einkaufswelten, Textbausteine) und Freitextfeld-Tabellen kann ein eigener Typ nicht belegen.
- `saved()` des Typs frischt nach dem Speichern die betroffenen Seiten auf.

## Verwendung vor dem Löschen

`UsageCheck::assertDeletable($type, $id, $force, $context)` in der Transaktion aufrufen, die löscht. Die Methode wirft `409` mit `in_use`, sobald es eine Verwendung gibt; `$force` erlaubt nur Verwendungen, die entfernt oder zurückgesetzt werden, nie `blocks`. Mit `$context` nennt die Antwort Beispiele, soweit der Benutzer den Typ lesen darf. Mehrere Anbieter für denselben Typ werden zusammengeführt: Ein Plugin meldet so, dass es z. B. einen Hersteller verwendet.

Medien prüft der Dienst über die Fundstellen des Aufräumdienstes, einschließlich der von Plugins gemeldeten. Nicht abgeschlossene Bestellungen (Status −1) zählen nicht.

Plugins nennen die Art der Datensätze auch am Tag:

```xml
<service id="acme.usages" class="AcmeSizeAdvisor\Usage\ManufacturerUsage">
    <tag name="nuevo5.admin_api.usage_provider" record-type="manufacturer"/>
</service>
```

Ist das Plugin fehlerhaft oder passt seine SDK-Version nicht, lassen sich dann nur Hersteller nicht löschen, bis es aktualisiert oder ausgeschaltet ist. Ohne das Attribut kann das alle Arten treffen. Wer Verwendungen auf anderem Weg ermittelt, ruft vor dem Löschen `UsageCheck::assertComplete($type, $context)` auf.

## Gleichzeitige Änderungen

`ChangeGuard::check($stored, $body)` prüft `changed` und `force`. Tabellen ohne Änderungszeit nehmen `ChangeGuard::fingerprint()` über die bearbeitbaren Spalten samt Zuordnungen, ohne Zähler, automatisch gepflegte Werte und Passwörter. Prüfen und Schreiben gehören in eine Transaktion mit gesperrtem Datensatz.

## Formulare

- Neue Feldtypen `media` und `entity`: `ConfigFieldMapper::media()` und `entity()` bauen die Beschreibung, `FieldValidator` prüft die Form, `RecordFieldChecker` prüft, ob der Datensatz existiert und der Benutzer ihn auswählen darf. Ein unveränderter gespeicherter Wert bleibt gültig.
- Abhängige Felder: `visibleWhen` und `requiredWhen` mit `eq`, `ne`, `in`, `notEmpty`; alle Bedingungen müssen zutreffen. `FieldCondition` wertet sie auf dem Server aus, `assertValid()` gehört in den Unit-Test des Formulars. Für ausgeblendete Felder verlangt der Server nichts.
- Listen: `ListColumn` kennt `date`, `decimal` und `options` für Spalten mit fester Werteliste.

## HTTP-Cache und SEO-Adressen

`Nuevo5\AdminApi\Cache\ContentRefresh` nach dem Commit aufrufen, statt den ganzen Cache zu leeren: `article()`, `category()`, `emotion()`, `shopPage()`, `form()` für einzelne Seiten, `productStream()` für Slider und Listen, die die Artikel eines Product Streams selbst nachladen, `articles()` (über 100 Artikel der ganze HTTP-Cache), `everything()` nach Änderungen, die alle Seiten betreffen, und `seo($kind, $id, $shopId)` für eine einzelne SEO-Adresse (`manufacturer`, `category`, `blog-article`, `shop-page`, `form`, `emotion`, `content-type-<name>`). Mit einer Shop-ID auch für die Shops, die auf diesen Shop zurückfallen. Ein Fehler beim Auffrischen macht das Speichern nicht rückgängig, er steht im Log.

`seo('category', …)` schreibt nur die Kategorie selbst. Nach dem Umbenennen oder Verschieben einer Kategorie mit Unterkategorien müssen deren Adressen ebenfalls neu geschrieben werden.

## Fortschritt von Läufen

Ein `BackgroundRunHandler`, der zusätzlich `Nuevo5\AdminApi\Runs\RunProgressProvider` umsetzt, ist unter `GET /v1/background-runs/{type}/{id}` abrufbar: `runRights()` nennt die Rechte, `runProgress()` den Stand. Personendaten und Namen von Benutzern gehören nicht hinein.
