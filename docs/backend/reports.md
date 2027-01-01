# Auswertungen und Übersicht

Modul `reports` des neuen Backends (22.12.2026). Es übernimmt die klassischen Module „Statistiken / Diagramme“ (`analytics`) und „Übersicht“ (`overview`). Endpunkte: [`../admin-api/reports.md`](../admin-api/reports.md).

## Aufbau

- Alle 22 Berichte des klassischen Moduls und die Unterberichte zu verweisenden Websites sind Dienste mit dem Tag `nuevo5.admin_api.report` (`engine/Nuevo5/AdminApi/Report/`). Ein Bericht liefert Spalten, Zeilen, Summen und die Beschreibung seines Diagramms. Seite, Tabelle, Diagramm und Export entstehen daraus, ohne eigene Oberfläche.
- Texte der Berichte liegen auf dem Server (`Report/Core/ReportTexts.php`), weil der Export und Berichte von Plugins sie dort brauchen.
- Seiten: `reports-overview` („Übersicht“, Bericht `daily`) und `reports` („Statistiken / Diagramme“, Verzeichnis und Berichte mit `?report=…`). Zeitraum, Shops, Sortierung und Seite stehen in der Adresse. Die Schnellübersicht des klassischen Moduls ist mit der Übersicht zusammengelegt.
- Auswertungen der [abgebrochenen Bestellungen](cancelled-orders.md) sind ebenfalls Berichte. Sie stehen nicht im Verzeichnis (`listed: false`), sondern auf der Seite dieses Moduls, die `ReportPanel` mit `embedded` einbettet.
- Rechte getrennt wie bisher: `overview` / `read` öffnet nur die Übersicht, `analytics` / `read` alle Berichte.

## Große Datenmengen

- Vorgabe sind die letzten 30 Tage. Berichte je Tag zeigen höchstens 731 Tage, die übrigen 3.660.
- Jede Abfrage hat eine Zeitgrenze von 20 Sekunden. Danach erklärt die Seite, dass ein kürzerer Zeitraum hilft.
- Die Abfragen vergleichen den Zeitraum direkt mit der Spalte und nutzen so den Index auf der Bestellzeit. Migration 3223 ergänzt Indizes für Suchbegriffe, Artikelaufrufe und verweisende Seiten.
- Gemessen am 22.12.2026 mit MariaDB, 200.000 Bestellungen mit je zwei Positionen in zwei Jahren und zwei gewählten Shops: jeder Bericht unter 4 Sekunden, am längsten „Umsatz nach Kategorie“ mit 3,9 Sekunden. Nicht gemessen: Artikelaufrufe, MySQL und größere Bestände.
- Sehr lange Berichte (verkaufte Artikel, Artikelaufrufe, Suchbegriffe, Seiten einer Website) liest die Datenbank seitenweise.

## Warum Zahlen vom klassischen Modul abweichen

Das klassische Modul bleibt unverändert. Der Vergleich beider Module zeigt Unterschiede, wo das neue anders rechnet:

| Thema | Klassisch | Neu |
|---|---|---|
| Beträge | brutto; Artikelumsätze in Brutto oder Netto, je nachdem, wie die Bestellung gespeichert ist | wählbar brutto oder netto, bei Bestellungen und Artikeln einheitlich umgerechnet |
| Währungsfaktor 0 oder leer | Bestellung ohne Umsatz | zählt mit Faktor 1 |
| Shopauswahl | zusätzliche Spalten, die Gesamtwerte gelten weiter für alle Shops; einige Berichte ignorieren sie | begrenzt jeden Bericht auf die gewählten Shops; ab zwei Shops zusätzlich Spalten je Shop |
| Sprachshops | je nach Bericht einzeln oder beim Hauptshop | immer einzeln |
| Tage, Wochen, Monate, Wochentage und Stunden ohne Bestellung | fehlen | mit 0 |
| Neukunden der Übersicht | ein Kunde mit zwei Bestellungen am Tag der Anmeldung zählt doppelt | zählt einmal |
| Kunden ohne Standardadresse | fehlen in „Neu- und Stammkunden“ | zählen mit, „ohne Anrede“ |
| Gelöschte Kundenkonten | fehlen in „Neu- und Stammkunden“, „Umsatz nach Herkunft“ und „Umsatz nach Kundengruppe“ | zählen als Stammkunden bzw. in der Zeile „ohne Angabe“ |
| Anrede | alles außer „Herr“ zählt als „Frau“ | „andere oder keine Anrede“ getrennt |
| Alter | Tage geteilt durch 365, um den Geburtstag herum ein Jahr zu hoch | nach Kalender; Geburtsjahre vor 1900 zählen nicht |
| Umsatz nach Kategorie | ein Artikel in zwei Unterkategorien zählt in der gemeinsamen Oberkategorie doppelt | zählt je Kategorie einmal |
| Gelöschte Länder, Zahlungsarten, Versandarten, Hersteller und Artikel | mehrere Zeilen ohne Namen oder nicht enthalten | eine Zeile „ohne Angabe“ bzw. „Nicht mehr vorhandene Artikel“ |
| Gelöschte Kundengruppe | Bestellungen fehlen | Zeile mit dem Kürzel der Gruppe |
| Herkunft der Besucher | zählt verschiedene Adressen je Website, nur aus der aktuellen Seite der Liste | zählt Besuche aller Adressen; `www.` wird zusammengefasst, eigene Shops fehlen |
| Umsatz nach Herkunft | nur die Adresse des Standardshops fehlt; `www.` getrennt | Adressen aller eigenen Shops fehlen; `www.` wird zusammengefasst |
| Verkaufte Artikel: Artikelnummer | die einer beliebigen verkauften Variante | die der Hauptvariante |
| Ø Bestellwert und Besucher je Bestellung im gesamten Zeitraum der Übersicht | Durchschnitt der Tageswerte | Gesamtumsatz bzw. alle Besucher geteilt durch alle Bestellungen |
| Quoten ohne Besucher oder Bestellungen | 0 | „–“, weil es nichts zu vergleichen gibt |
| Bestellungen je Besucher über 100 % | wird angezeigt, z. B. 1.200 % | „–“ mit Hinweis, im Diagramm eine Lücke: Dann fehlen Besuche in der Zählung. API und Export liefern den errechneten Wert |
| Seiten und Suchbegriffe einer Website | gesamter Bestand | gewählter Zeitraum |

Stornorechnungen und Gutschriften senken den Umsatz nicht, auch nicht über Teile einer Rechnung: Die Berichte lesen die Bestellungen. Nur der Status „Storniert / Abgelehnt“ nimmt eine Bestellung heraus.

Unverändert: Bestellungen mit Status „Abgebrochen“ (−1) und „Storniert / Abgelehnt“ (4) zählen nicht; Umsatz sind Rechnungsbeträge mit Versandkosten, geteilt durch den Währungsfaktor der Bestellung; Artikelumsätze enthalten keine Versandkosten, Gutscheine und Rabatte.

## Plugins: vorhandene Berichte ändern

Alle Filter-Ereignisse `Shopware_Analytics_*` des klassischen Moduls gelten auch hier, z. B. `Shopware_Analytics_AmountPerMonth`. Wert ist der `QueryBuilder`, `subject` das `Shopware\Models\Analytics\Repository`. Die Aliasse der Tabellen sind gleich geblieben (`orders`, `details`, `articles`, `users`, `visitor` …), Bedingungen wirken also in beiden Modulen.

- Mit `addSelect()` ergänzte Spalten erscheinen am Ende der Tabelle und im Export, mit ihrem Namen aus der Abfrage als Überschrift.
- Gruppierung und vorhandene Spalten nicht ändern. Einige Abfragen fassen mehr zusammen als früher: `AgeOfCustomers`, `OrdersOfCustomers`, `ReferrerRevenue` und `VisitedReferrer` liefern Summen statt einzelner Datensätze.
- `setFirstResult()` und `setMaxResults()` sind nicht nötig; Blättern und Sortieren übernimmt der Bericht.

## Plugins: eigener Bericht

Eine Klasse mit dem Interface `Nuevo5\AdminApi\Report\Report` und ein Eintrag in der `services.xml`:

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```php
final class ReturnsReport implements Report
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function name(): string
    {
        return 'acme-returns';
    }

    public function rights(): array
    {
        return [['analytics', 'read']];
    }

    public function info(string $language): ReportInfo
    {
        return $language === 'de'
            ? new ReportInfo('Retouren', 'Retouren je Grund', 'acme', groupLabel: 'Retouren', shops: false)
            : new ReportInfo('Returns', 'Returns by reason', 'acme', groupLabel: 'Returns', shops: false);
    }

    public function load(ReportQuery $query): ReportResult
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT reason, COUNT(*) AS number FROM acme_returns WHERE created >= :from AND created < :until GROUP BY reason',
            ['from' => $query->from->format('Y-m-d'), 'until' => $query->until->format('Y-m-d')]
        );
        $german = $query->language === 'de';

        return ReportResult::all(
            [
                new ReportColumn('reason', 'text', $german ? 'Grund' : 'Reason'),
                new ReportColumn('number', 'integer', $german ? 'Anzahl' : 'Number'),
            ],
            array_map(static fn (array $row): array => ['reason' => (string) $row['reason'], 'number' => (int) $row['number']], $rows),
            ['number' => array_sum(array_column($rows, 'number'))],
            new ReportChart(ReportChart::SHARES, 'reason', [['label' => $german ? 'Anzahl' : 'Number', 'columns' => ['number']]])
        );
    }
}
```

```xml
<service id="AcmeReturns\ReturnsReport" class="AcmeReturns\ReturnsReport">
    <argument type="service" id="dbal_connection"/>
    <tag name="nuevo5.admin_api.report"/>
</service>
```

- Namen mit dem Präfix aus `extension.json` beginnen, ohne diese Datei mit dem Plugin. Ein Bericht mit einem Fehler in Name oder Rechten fehlt im Verzeichnis und steht im Core-Log; Berichte von nuevo5 lassen sich nicht ersetzen.
- Zahlen als `int` oder `float` übergeben, nicht als Text: Sortierung, Diagramm und Excel brauchen Zahlen.
- Bei sehr vielen Zeilen `ReportResult::page()` verwenden und `offset`, `limit` und `sort` selbst in der Abfrage anwenden.
- `searchable: true` in `ReportInfo` zeigt ein Suchfeld. Der Bericht wendet den Text aus `ReportQuery::$search` selbst an.
- `logged: true` in `ReportInfo` setzen, wenn Zeilen Persönliches enthalten können: Exporte stehen dann im Backend-Protokoll.

Mitgeliefertes Beispiel: „Suche ohne Treffer“ der HQ Enterprise Suche (`HQGmbHEnterpriseSearch\AdminApi\Report\EmptySearchesReport`). Die Statistik der Suche hat je Begriff und Shop nur eine Gesamtzahl und die Zeit der letzten Suche. Der Zeitraum wählt deshalb Begriffe nach ihrer letzten Suche aus, die Anzahl umfasst alle Suchen.

## Grenzen

- Vergleich mit einem früheren Zeitraum gibt es nicht, wie im klassischen Modul.
- Umsatz nach Kategorie und Kundengruppe verwendet die heutige Zuordnung, nicht die zum Zeitpunkt der Bestellung.
- Verweisende Seiten sind nicht nach Shops getrennt gespeichert.
