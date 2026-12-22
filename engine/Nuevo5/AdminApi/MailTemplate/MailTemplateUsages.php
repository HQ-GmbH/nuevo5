<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
 *
 * SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
 *
 * Licensed under the GNU Affero General Public License, version 3, with the
 * nuevo5 plugin exception; see
 * LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt and license.txt.
 * This program is distributed WITHOUT ANY WARRANTY; see license.txt.
 *
 * "Shopware" is a registered trademark of shopware AG. This project is
 * not an official product of shopware AG.
 */
declare(strict_types=1);

namespace Nuevo5\AdminApi\MailTemplate;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Usage\Usage;
use Nuevo5\AdminApi\Usage\UsageProvider;

/**
 * Cron jobs that send a mail with the template (s_crontab.inform_template, by name).
 */
final class MailTemplateUsages implements UsageProvider
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function recordType(): string
    {
        return 'mail-template';
    }

    public function usages(array $ids): array
    {
        $jobs = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT m.id, c.id AS job FROM s_core_config_mails m INNER JOIN s_crontab c ON c.inform_template = m.name WHERE m.id IN (?) ORDER BY c.id',
            [$ids],
            [ArrayParameterType::INTEGER]
        ) as $row) {
            $jobs[(int) $row['id']][] = (int) $row['job'];
        }

        return array_map(
            static fn (array $found): array => [new Usage('cron-job', \count($found), Usage::EFFECT_BLOCKS, \array_slice($found, 0, Usage::MAX_EXAMPLES), null, Usage::SUGGEST_REASSIGN)],
            $jobs
        );
    }
}
