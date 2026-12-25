# Ereignisse nach dem Speichern

Ein Plugin kann erfahren, welche Bestellungen, Kunden, Artikel und Einstellungen sich geändert haben, gleich ob im Shop, im klassischen oder neuen Backend, über eine API, beim Import oder auf der Konsole. Gemeldet wird erst, was endgültig in der Datenbank steht. Zuhörer laufen nach dem Senden der Antwort: Sie können das Speichern weder verhindern noch aufhalten.

Stand: 25.12.2026, SDK-Version 1.0. Klassen in `Nuevo5\PluginSdk\Event`.

## 1. Zuhörer

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

<!-- plugin-sdk/examples/AcmeSizeAdvisor/ArticleListener.php -->
```php
<?php
// SPDX-License-Identifier: MIT-0

declare(strict_types=1);

namespace AcmeSizeAdvisor;

use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Event\ChangeListener;
use Nuevo5\PluginSdk\Event\ChangeType;
use Nuevo5\PluginSdk\Event\EntityChange;

/**
 * Forgets the table of an article that was deleted, no matter where.
 */
final class ArticleListener implements ChangeListener
{
    public function __construct(private readonly SizeTables $tables)
    {
    }

    public function entities(): array
    {
        return [ChangedEntity::Article];
    }

    public function onChange(EntityChange $change): void
    {
        if ($change->type === ChangeType::Deleted) {
            $this->tables->remove($change->ids);
        }
    }
}
```

`Resources/services.xml`:

<!-- plugin-sdk/examples/AcmeSizeAdvisor/Resources/services.xml -->
```xml
<service id="AcmeSizeAdvisor\ArticleListener" class="AcmeSizeAdvisor\ArticleListener">
    <argument type="service" id="AcmeSizeAdvisor\SizeTables"/>
    <tag name="nuevo5.plugin_sdk.change_listener"/>
</service>
```

Neue Versionen können Arten von Datensätzen, Änderungen und Herkunft ergänzen. Jedes `match` über diese Werte braucht deshalb einen Zweig `default`.

## 2. Inhalt einer Meldung

| Eigenschaft | Bedeutung |
|---|---|
| `entity` | `order`, `customer`, `article`, `variant`, `manufacturer` oder `setting` (Grundeinstellungen und Plugin-Konfiguration) |
| `type` | `created`, `updated` oder `deleted` |
| `ids` | höchstens 100; bei mehr Datensätzen kommen mehrere Meldungen. Bei `setting` die ID der Einstellung (`s_core_config_elements`) |
| `fields` | Namen der geänderten Felder aller Datensätze der Meldung zusammen, **nie Werte**. Leer bei neuen und gelöschten Datensätzen und wenn die Felder nicht bekannt sind |
| `origin` | wer geändert hat, siehe Abschnitt 4 |
| `time` | Zeitpunkt der Zustellung |
| `status` | nur bei Bestellungen mit geändertem Status: alte und neue Status-ID der Bestellung und der Zahlung; dann genau eine ID |

- Was zu einem Datensatz gehört, zählt zu ihm: Adressen, Bankdaten und Freitextfelder zum Kunden, Positionen, Belege und Adressen zur Bestellung, Preise und Bestand (`inStock`) zur Variante, Bilder, Kategorien, Eigenschaften und Übersetzungen zum Artikel. Die Freitextfelder der Hauptvariante gelten auch als Änderung des Artikels.
- Mehrere Änderungen desselben Datensatzes werden **eine** Meldung: angelegt und geändert ergibt angelegt, angelegt und gelöscht ergibt nichts, beim Status zählen der erste alte und der letzte neue Wert. Änderungen verschiedener Herkunft bleiben getrennt.
- Eine Bestellung aus der Kasse kommt einmal als `created`, wenn Positionen, Adressen und Bestand gespeichert sind.
- Lade die Daten selbst. Der Datensatz kann sich inzwischen wieder geändert haben oder gelöscht sein.
- Ab 5.000 Datensätzen in einem Aufruf oder Arbeitsschritt entfallen die Feldnamen.

**Nicht gemeldet** werden abgebrochene Bestellungen (Status -1; wird eine echte daraus, gilt sie als angelegt), Anmeldungen, Fehlversuche und Sperren von Kunden, der Zeitpunkt der letzten Änderung allein, der Bestellverlauf, Zuordnungen, die sich nur durch eine Änderung an einer Kategorie ergeben, was mit einem gelöschten Shop oder Sprachshop wegfällt (Einstellungen, Übersetzungen), und Änderungen am Aufbau eines Freitextfelds.

## 3. Wann Zuhörer laufen

- nach dem Senden der Antwort,
- in Hintergrundläufen nach jedem Arbeitsschritt,
- am Ende eines Konsolenbefehls,
- sonst beim Herunterfahren von PHP, zum Beispiel wenn ein Zahlungs-Plugin den Aufruf mit `exit` beendet oder eine Transaktion offen gelassen hat; die offene Transaktion wird vorher zurückgerollt.

Vorher wird die Sitzung geschlossen und der EntityManager geleert. Halte Zuhörer trotzdem kurz: Ohne PHP-FPM kann der Browser auf sie warten, und auf der Konsole wartet der Befehl. Aufrufe anderer Server gehören in einen Hintergrundlauf. Ab 2 Sekunden steht ein Zuhörer im Log.

Lässt sich ein Zuhörer nicht erzeugen, fehlt nur er. Eine Ausnahme wird mit Plugin und Dienst protokolliert, die übrigen Zuhörer laufen weiter. Nach drei Ausnahmen bekommt der Zuhörer in dieser Zustellung nichts mehr. Eine offen gelassene Transaktion wird zurückgerollt.

**Keine garantierte Zustellung:** Bricht PHP zwischen dem Speichern und der Zustellung hart ab, geht die Meldung verloren. Wer jede Änderung braucht, gleicht zusätzlich regelmäßig ab.

## 4. Herkunft und Schleifen

`origin->kind` ist `user` (Benutzer des Backends, auch in Hintergrundläufen), `token` (Zugangsschlüssel der Admin-API), `plugin`, `shop` oder `console` (Befehl oder Cronjob, auch wenn der Cronjob über seine Adresse gestartet wird); `origin->name` ist der Benutzername, der Name des Schlüssels oder des Plugins, `origin->tokenId` die ID des Schlüssels. Bei Artikelimporten und Massenänderungen im Hintergrund, die ein Schlüssel gestartet hat, fehlt die ID.

Was ein Zuhörer selbst speichert, meldet der Shop den Zuhörern desselben Plugins nicht, anderen schon. Für eigene Änderungen außerhalb eines Zuhörers, etwa in einem Abgleich:

```php
// Dienst Nuevo5\PluginSdk\Event\ChangeOrigin
$changeOrigin->run('AcmeSizeAdvisor', fn () => $articles->update($id, $data));
```

Status und Bestand änderst Du am einfachsten mit den [Diensten des SDK](bestellung-bestand.md); sie setzen die Herkunft selbst.

Reagieren mehrere Plugins aufeinander, endet das nach drei Runden mit einem Eintrag im Log.

## 5. Eigenes SQL melden

Änderungen über Models, Ressourcen und die Admin-API meldet der Shop von selbst. Ändert ein Plugin Tabellen des Kerns mit eigenem SQL, meldet es das:

```php
// Dienst Nuevo5\PluginSdk\Event\ChangeRecorder
$connection->executeStatement('UPDATE s_articles_details SET instock = 0 WHERE id = ?', [$variantId]);
$changeRecorder->record(ChangedEntity::Variant, ChangeType::Updated, [$variantId], ['inStock']);
```

Innerhalb einer Transaktion zählt die Meldung mit deren Abschluss und entfällt beim Zurückrollen. Ohne Transaktion zählt sie sofort. Melde einen neuen Datensatz erst, nachdem du seine ID mit `lastInsertId()` gelesen hast.

**Grenzen:** Der Shop kennt nur Transaktionen über die Datenbankverbindung (`Doctrine\DBAL\Connection`, `Shopware()->Db()`). Transaktionen direkt auf dem PDO-Objekt oder als SQL-Text (`START TRANSACTION`) sieht er nicht, ebenso wenig Transaktionen in Shops, die in der `config.php` eine andere `wrapperClass` eingetragen haben. Änderungen gelten dort sofort, auch wenn sie später zurückgerollt werden. Dasselbe gilt für ein eigenes `onFlush`, das selbst eine Transaktion öffnet.

## 6. Aufwand für den Shop

Ohne Zuhörer sammelt der Shop nichts und führt keine zusätzliche Abfrage aus. Mit Zuhörern merkt er sich IDs und Feldnamen; wo der Kern mit SQL ändert, liest er vorher die betroffenen IDs.

## 7. Einstellungen

Speichert jemand Einstellungen, auch die Deines Plugins, laufen je geändertem Element zwei Ereignisse, im klassischen und im neuen Backend und über die Admin-API (`PUT /v1/plugins/{name}/config`, `PUT /v1/settings/forms/{name}`):

| Ereignis | Art | Inhalt |
|---|---|---|
| `Shopware_Controllers_Backend_Config_Before_Save_Config_Element` | `filter` | Rückgabe: die Werte aller Shops (`Shopware\Models\Config\Value`); `element` |
| `Shopware_Controllers_Backend_Config_After_Save_Config_Element` | `notify` | `element` mit den gespeicherten Werten |

`subject` ist der Controller des klassischen Backends oder der Dienst, der speichert. Nutze ihn nicht. Das klassische Backend meldet jedes Element des Formulars, die Admin-API nur die gesendeten.
