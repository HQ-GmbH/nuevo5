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
