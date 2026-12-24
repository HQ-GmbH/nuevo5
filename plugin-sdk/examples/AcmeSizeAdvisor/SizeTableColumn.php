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
