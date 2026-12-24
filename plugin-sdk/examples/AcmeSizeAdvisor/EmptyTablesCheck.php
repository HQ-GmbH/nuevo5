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
