# Modul „Startseite und globale Suche“

Modulname `dashboard`. Endpunkte: [`../admin-api/dashboard.md`](../admin-api/dashboard.md), Händleranfragen: [`../admin-api/customers.md`](../admin-api/customers.md). Ersetzt die Widgets des klassischen Backends (`Shopware_Controllers_Backend_Widgets`) und dessen Suche in der Kopfzeile.

## Startseite

- Jede Kachel lädt mit einer eigenen Anfrage. Der Server begrenzt jede Abfrage (`QueryTimeLimit`: `max_statement_time` bzw. `max_execution_time`) auf sechs Sekunden, bei „Zu erledigen“ auf zwei Sekunden je Aufgabe und fünf insgesamt. Eine Kachel mit Fehler zeigt Text und „Erneut versuchen“, die übrigen bleiben nutzbar.
- Rechte sind die der bisherigen Widgets. Rollen müssen nicht angepasst werden.
- Zahlen folgen den Listen: „Zu erledigen“ zählt mit derselben Bedingung, mit der die verlinkte Liste filtert (`OrderController::WITHDRAWAL_PENDING`, `ArticleController::BELOW_STOCK_MIN`, `MerchantRequests::OPEN`).
- Ein Widerruf gilt als offen, solange er nicht als bearbeitet markiert ist (`s_nuevo5_withdrawal.processed_at`, `OrderController::WITHDRAWAL_OPEN`) und die Bestellung weder storniert (Status 4) noch gutgeschrieben (Zahlungsstatus 20) ist. Widerrufe ohne Bestellung sind eine eigene Aufgabe (`unassigned-withdrawals`): gezählt werden die nicht bearbeiteten, der Link öffnet ihre Liste mit der Ansicht „Offen“.
- Der Notizzettel nutzt die Tabelle des Widgets (`s_plugin_widgets_notes`). Vorhandene Notizen erscheinen ohne Übernahme, beide Backends zeigen denselben Text. Emojis lehnt der Server ab (`422`, `characters`), weil die Tabelle sie nicht speichern kann.
- Hat jemand die Kachel „OSS-Lieferschwelle“ ausgeblendet, erscheint ab der Warnstufe trotzdem ein Hinweis über den Kacheln, wenn der DATEV-Export eingeschaltet ist.
- Findet die [Systemprüfung](system-check.md) Fehler, stehen Cronjobs still oder ist der Shop geschlossen, steht das über den Kacheln, mit Link zur Systemprüfung (`SystemCheckHint.vue`, Recht `systeminfo`/`read`). Die Texte lädt der Hinweis erst bei Bedarf.
- Die Kachel „Einrichtung“ gibt es nur, solange in der [Checkliste](setup-checklist.md) etwas offen ist (`ConditionalTile`). Diese Abfrage begrenzt der Server auf eine Sekunde; dauert sie länger, fehlt die Kachel.
- Die Kachel „Gefragt und ausverkauft“ zeigt die fünf Artikel, auf die die meisten Menschen warten: offene Anmeldungen aus den [Benachrichtigungen bei Verfügbarkeit](stock-notifications.md), nur aktive Artikel ohne ausreichenden Bestand, wie der Zustand „wartet auf Bestand“ der Liste. Adressen enthält die Antwort nicht. Zu sehen ist sie erst, wenn jemand sie unter „Startseite anpassen“ einschaltet. Das Zählen braucht nur den Index aus Migration 3370.
- „Bewertungen freischalten“ öffnet die Ansicht „Noch nicht freigeschaltet“ (`/reviews?view=waiting`).

### Auswahl und Reihenfolge

Benutzereinstellung `nuevo5.home`. `HomeSettings` meldet sie mit Schema und Standard beim Endpunkt für [Benutzereinstellungen](user-settings.md) an. Gespeichert wird die ganze Liste mit `name` und `visible`:

- Eine Kachel, die in der Liste fehlt (neues Plugin, neues Recht), erscheint an ihrem Standardplatz.
- Eine Kachel, die der Benutzer gerade nicht sehen darf (Plugin aus, Recht entzogen), behält ihren Platz.
- Fehlt der Wert, ist er ungültig oder nicht erreichbar, gilt die Standardauswahl. „Startseite anpassen“ öffnet sich nur, wenn die gespeicherte Auswahl gelesen werden konnte, damit der Standard sie nicht überschreibt.

## Globale Suche

Das Suchfeld gehört zum [Rahmen](shell.md#suche) (`components/shell/SearchDialog.vue`). Seiten und Funktionen findet der Browser selbst. Bestellungen, Artikel, Kunden, Einstellungen und Treffer von Plugins liefert `GET /v1/search`; `admin-app/src/searchRecords.ts` macht daraus Einträge, `ShellLayout.vue` meldet die Quelle an.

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

- Eine Kachel mit `Dashboard\ConditionalTile` erscheint nur, wenn `isNeeded()` es sagt; sie wird bei jedem Aufruf der Startseite gefragt.
- Der Name beginnt mit dem Präfix aus `extension.json` oder ist das Präfix selbst; Kacheln und Aufgaben mit anderen Namen fehlen dann. Ohne `extension.json` genügt der Name des Plugins (`acme-returns`). Er bleibt gleich, weil er in den Einstellungen der Benutzer steht.
- Jede Erweiterung nennt ihre Rechte. Der Server prüft sie vor dem Aufruf.
- Texte liefert das Plugin für `de` und `en`. Die Oberfläche zeigt sie immer als Text, nie als HTML, und kennzeichnet sie mit „Plugin“.
- Eine eigene Darstellung der Kachel in Vue ist möglich: [`../plugins/kacheln.md`](../plugins/kacheln.md). Scheitert sie, zeigt `DashboardTile.vue` die Zeilen.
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
| Neue Kunden | „Neue Kundenkonten“: alle Anmeldungen des Tages, wie die gleichnamige Spalte der Übersicht. „Neukunden“ der Auswertungen sind davon nur die, die am selben Tag bestellt haben |
| Besucher online | Kachel, in der Standardauswahl ausgeblendet; Kunden ebenfalls nur der letzten drei Minuten |
| Letzte Bestellungen | Kachel mit drei statt 20 Bestellungen, Link zur Liste; am Handy ohne Shop |
| Notizzettel | Kachel, dieselbe Notiz |
| Händler-Freischaltung | Aufgabe und Bearbeitung in der Kundenliste |
| Bewertungen freischalten | Aufgabe und Kachel, Bearbeitung im Modul Bewertungen |
| Datei hochladen | entfällt, dafür gibt es die Medienverwaltung |
| nuevo5 News | Kachel, in der Standardauswahl ausgeblendet |
| Größe und Spaltenzahl frei wählbar | feste Größen, Reihenfolge und Auswahl je Benutzer |
