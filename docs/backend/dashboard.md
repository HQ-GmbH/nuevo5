# Modul „Startseite und globale Suche“

Modulname `dashboard`. Endpunkte: [`../admin-api/dashboard.md`](../admin-api/dashboard.md), Händleranfragen: [`../admin-api/customers.md`](../admin-api/customers.md). Ersetzt die Widgets des klassischen Backends (`Shopware_Controllers_Backend_Widgets`) und dessen Suche in der Kopfzeile.

## Startseite

- Jede Kachel lädt mit einer eigenen Anfrage. Der Server begrenzt jede Abfrage (`QueryTimeLimit`: `max_statement_time` bzw. `max_execution_time`) auf sechs Sekunden, bei „Zu erledigen“ auf zwei Sekunden je Aufgabe und fünf insgesamt. Eine Kachel mit Fehler zeigt Text und „Erneut versuchen“, die übrigen bleiben nutzbar.
- Rechte sind die der bisherigen Widgets. Rollen müssen nicht angepasst werden.
- Zahlen folgen den Listen: „Zu erledigen“ zählt mit derselben Bedingung, mit der die verlinkte Liste filtert (`OrderController::WITHDRAWAL_PENDING`, `ArticleController::BELOW_STOCK_MIN`, `MerchantRequests::OPEN`).
- Ein Widerruf gilt als offen, solange die Bestellung weder storniert (Status 4) noch gutgeschrieben (Zahlungsstatus 20) ist. Ein eigener Bearbeitungsstand für Widerrufe fehlt in der Datenbank. Widerrufe ohne passende Bestellung zählen nicht mit.
- Der Notizzettel nutzt die Tabelle des Widgets (`s_plugin_widgets_notes`). Vorhandene Notizen erscheinen ohne Übernahme, beide Backends zeigen denselben Text. Emojis lehnt der Server ab (`422`, `characters`), weil die Tabelle sie nicht speichern kann.
- Hat jemand die Kachel „OSS-Lieferschwelle“ ausgeblendet, erscheint ab der Warnstufe trotzdem ein Hinweis über den Kacheln, wenn der DATEV-Export eingeschaltet ist.

### Auswahl und Reihenfolge

Benutzereinstellung `nuevo5.home`. `HomeSettings` enthält Name, Schema, Standard und Größe für die Registrierung im Modul `user-settings`. Gespeichert wird die ganze Liste mit `name` und `visible`:

- Eine Kachel, die in der Liste fehlt (neues Plugin, neues Recht), erscheint an ihrem Standardplatz.
- Eine Kachel, die der Benutzer gerade nicht sehen darf (Plugin aus, Recht entzogen), behält ihren Platz.
- Fehlt der Wert, ist er ungültig oder nicht erreichbar, gilt die Standardauswahl. „Startseite anpassen“ öffnet sich nur, wenn die gespeicherte Auswahl gelesen werden konnte, damit der Standard sie nicht überschreibt.

## Globale Suche

Eigene Komponente mit kleiner Schnittstelle. Die Kopfzeile bindet sie so ein:

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```vue
<script setup lang="ts">
import { ref } from 'vue';
import { GlobalSearch } from '../globalSearch';

const search = ref(false);
const searchRequested = ref(false); // lädt Komponente und Texte erst beim ersten Öffnen
</script>

<template>
  <v-btn @click="searchRequested = true; search = true">Suchen</v-btn>
  <GlobalSearch v-if="searchRequested" v-model:open="search" :entries="navigation" />
</template>
```

- `entries` ist das Hauptmenü, wie es angezeigt wird (`key`, `label`, `route`, `legacyId`, `shortcut`, `children`). Ohne die Angabe nimmt die Suche `buildNavigation()`.
- Seiten und Funktionen findet der Browser sofort. Datensätze und Einstellungen fragt er 250 ms nach der letzten Eingabe ab; Antworten auf ältere Eingaben verwirft er.
- Seiten werden auch unter ihrem Pfad im klassischen Menü gefunden. Weicht er ab, steht er als „bisher: …“ beim Treffer.
- Neue Funktionen kommen in `components/GlobalSearch.vue` (`functions`) dazu, mit Recht und Suchwörtern in `i18n/globalSearch.ts`.
- Der Server sucht nur am Wortanfang, damit Indizes greifen (Migration 3216). Ausnahme sind Artikelnamen, die auch in der Mitte gefunden werden. Vornamen allein findet die Suche nicht; dafür ist die Suche der Kundenliste da.
- Suchtexte stehen nicht im Log, weil sie Namen enthalten können.

## Händleranfragen

`Nuevo5\AdminApi\Customer\MerchantRequests` ersetzt die Aktionen des Widgets „Händler-Freischaltung“. Die Bearbeitung liegt in der Kundenliste (Filter „Händleranfrage offen“). Die E-Mail wird innerhalb der Transaktion verschickt: Lehnt der Mailserver ab, bleibt die Anfrage offen, wie im klassischen Backend. Empfänger ist immer die Adresse des Kundenkontos. Neu ist die Sperre des Kunden während der Bearbeitung: Zwei gleichzeitige Antworten verschicken nicht zwei E-Mails.

## Erweiterungspunkte für Plugins

| Tag | Schnittstelle | Ergebnis |
|---|---|---|
| `nuevo5.admin_api.dashboard_tile` | `Dashboard\DashboardTile` | Kachel mit Zeilen und Link (`TileContent`) |
| `nuevo5.admin_api.dashboard_task` | `Dashboard\DashboardTask` | Zeile in „Zu erledigen“ (`TaskResult`) |
| `nuevo5.admin_api.search_provider` | `GlobalSearch\SearchProvider` | Treffergruppe der Suche (`SearchHit`) |

Regeln:

- Der Name beginnt mit dem Namen des Plugins (`acme-returns`) und bleibt gleich, weil er in den Einstellungen der Benutzer steht.
- Jede Erweiterung nennt ihre Rechte. Der Server prüft sie vor dem Aufruf.
- Texte liefert das Plugin für `de` und `en`. Die Oberfläche zeigt sie immer als Text, nie als HTML, und kennzeichnet sie mit „Plugin“.
- Ein ungültiger oder doppelter Name lässt nur diesen Eintrag weg; der Grund steht im Log.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```php
final class ReturnsTask implements DashboardTask
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function name(): string
    {
        return 'acme-returns';
    }

    public function position(): int
    {
        return 100;
    }

    public function rights(): array
    {
        return [['order', 'read']];
    }

    public function load(AdminApiContext $context, string $language): TaskResult
    {
        return new TaskResult(
            (int) $this->connection->fetchOne('SELECT COUNT(*) FROM acme_returns WHERE done = 0'),
            label: $language === 'de' ? 'Retouren prüfen' : 'Check returns',
            hint: $language === 'de' ? 'Noch nicht bearbeitet' : 'Not processed yet',
            action: $language === 'de' ? 'Retouren öffnen' : 'Open returns',
            link: BackendLink::menu('AcmeReturns')
        );
    }
}
```

```xml
<service id="AcmeReturns\AdminApi\ReturnsTask" class="AcmeReturns\AdminApi\ReturnsTask">
    <argument type="service" id="dbal_connection"/>
    <tag name="nuevo5.admin_api.dashboard_task"/>
</service>
```

Eine Kachel mit Zeilen und Link: `custom/project/HQGmbHEnterpriseSearch/AdminApi/Dashboard/EmptySearchesTile.php`.

## Vergleich mit den klassischen Widgets

| Klassisches Backend | Neues Backend |
|---|---|
| Umsatz heute und gestern | Kachel; Konversionsrate und Besucherdiagramm stehen in den Auswertungen |
| Besucher online | Kachel, in der Standardauswahl ausgeblendet; Kunden ebenfalls nur der letzten drei Minuten |
| Letzte Bestellungen | Kachel mit drei statt 20 Bestellungen, Link zur Liste |
| Notizzettel | Kachel, dieselbe Notiz |
| Händler-Freischaltung | Aufgabe und Bearbeitung in der Kundenliste |
| Bewertungen freischalten | Aufgabe und Kachel, Bearbeitung im Modul Bewertungen |
| Datei hochladen | entfällt, dafür gibt es die Medienverwaltung |
| nuevo5 News | Kachel, in der Standardauswahl ausgeblendet |
| Größe und Spaltenzahl frei wählbar | feste Größen, Reihenfolge und Auswahl je Benutzer |
