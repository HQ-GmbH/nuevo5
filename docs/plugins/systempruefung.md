# Eigene Prüfungen in der Systemprüfung

Ein Plugin kann in „Einstellungen“ > „Systemprüfung“ sagen, was bei ihm Aufmerksamkeit braucht: eine fehlende Einstellung, leere Tabellen, gescheiterte Übertragungen. Die Prüfung läuft nachts und beim Öffnen der Seite und zählt für die Ampel.

Stand: 23.12.2026, SDK-Version 1.0. Klassen in `Nuevo5\PluginSdk\Check`.

## 1. Prüfung

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

<!-- plugin-sdk/examples/AcmeSizeAdvisor/EmptyTablesCheck.php -->
```php
<?php
// SPDX-License-Identifier: MIT-0

declare(strict_types=1);

namespace AcmeSizeAdvisor;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Dashboard\BackendLink;
use Nuevo5\AdminApi\SystemCheck\Severity;
use Nuevo5\PluginSdk\Check\PluginCheck;
use Nuevo5\PluginSdk\Check\PluginCheckFinding;
use Nuevo5\PluginSdk\Check\PluginCheckInfo;

final class EmptyTablesCheck implements PluginCheck
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function key(): string
    {
        return 'acme-size-advisor-empty';
    }

    public function rights(): array
    {
        return [['acme_size_advisor', 'read']];
    }

    public function info(string $language): PluginCheckInfo
    {
        $link = BackendLink::page('ext.acme-size-advisor.tables');

        return $language === 'de'
            ? new PluginCheckInfo('Größentabellen', 'Kunden sehen leere Tabellen nicht.', ['empty' => 'Tabellen ohne Zeilen'], 'Trage Größen ein oder lösche die Tabelle.', $link)
            : new PluginCheckInfo('Size tables', 'Customers do not see empty tables.', ['empty' => 'Tables without rows'], 'Add sizes or delete the table.', $link);
    }

    public function run(): array
    {
        $empty = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM acme_size_table t WHERE NOT EXISTS (SELECT 1 FROM acme_size_row r WHERE r.table_id = t.id)');

        return $empty > 0 ? [new PluginCheckFinding('empty', Severity::Warning, $empty)] : [];
    }
}
```

`Resources/services.xml`:

<!-- plugin-sdk/examples/AcmeSizeAdvisor/Resources/services.xml -->
```xml
<service id="AcmeSizeAdvisor\EmptyTablesCheck" class="AcmeSizeAdvisor\EmptyTablesCheck">
    <argument type="service" id="dbal_connection"/>
    <tag name="nuevo5.plugin_sdk.system_check"/>
</service>
```

## 2. Regeln

- `key()`: Kleinbuchstaben, Ziffern und Bindestriche, höchstens 46 Zeichen, beginnt mit dem Präfix aus `extension.json`. Nie ändern, daran hängen Ergebnisse und Kennzeichnungen.
- `rights()`: Einzelheiten sieht nur, wer **alle** genannten Rechte hat, dazu `systeminfo` / `read`. Andere sehen die Ampel, aber keine Funde.
- Schwere: `Severity::Error` nur, wenn Kunden etwas nicht können, Daten verloren gehen oder Fremde eindringen könnten; `Warning`, wenn es jemand ansehen sollte; `Hint` färbt die Ampel nicht.
- Je Code ein Fund mit einer Anzahl. Die Seite zeigt „Tabellen ohne Zeilen: 3“; der Text muss deshalb zu jeder Zahl passen. Texte erscheinen nie als HTML.
- Funde enthalten nur Code, Schwere und Anzahl. Namen, E-Mail-Adressen und Bestellnummern gehören nicht hinein, auch nicht in den Code: Der Shop speichert das Ergebnis.
- Benutzer mit `systeminfo` / `update` können einen Fund als gewollt kennzeichnen. Das gilt für den Code, auch wenn die Anzahl sich ändert.

## 3. Laufzeit und Fehler

Eine Datenbankabfrage darf höchstens 5 Sekunden dauern, danach bricht die Datenbank sie ab und die Prüfung gilt als fehlgeschlagen. MySQL bricht nur lesende `SELECT` ab; alles andere läuft dort zu Ende. Dauert eine Prüfung unter MySQL insgesamt 5 Sekunden oder länger, gilt sie ebenfalls als fehlgeschlagen. Andere Arbeit in PHP begrenzt der Shop nicht: Halte sie kurz und rufe keine anderen Server auf. Das Ergebnis einer Übertragung merkt sich das Plugin besser selbst, die Prüfung liest es nur.

Scheitert eine Prüfung, steht dort „fehlgeschlagen“, und der Grund im Core-Log. Ein ungültiger oder doppelter Schlüssel lässt nur diese Prüfung weg. `bin/console nuevo5:extension:check` nennt beides vorher.
