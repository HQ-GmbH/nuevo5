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

namespace Nuevo5\AdminApi\Newsletter;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Usage\Usage;
use Nuevo5\AdminApi\Usage\UsageProvider;
use Nuevo5\Components\Newsletter\NewsletterRecipients;
use Shopware_Components_Config;

/**
 * What stands against deleting a group of newsletter recipients: its recipients, newsletters that are not sent yet and
 * the basic setting for new subscriptions.
 */
final class RecipientGroupUsages implements UsageProvider
{
    public const TYPE = 'newsletter-group';

    public function __construct(private readonly Connection $connection, private readonly Shopware_Components_Config $config)
    {
    }

    public function recordType(): string
    {
        return self::TYPE;
    }

    public function usages(array $ids): array
    {
        $usages = [];
        foreach ($this->connection->fetchAllAssociative('SELECT groupID, COUNT(*) AS number FROM s_campaigns_mailaddresses WHERE groupID IN (?) GROUP BY groupID', [$ids], [ArrayParameterType::INTEGER]) as $row) {
            $usages[(int) $row['groupID']][] = new Usage('newsletter-recipient', (int) $row['number'], Usage::EFFECT_BLOCKS, suggestion: Usage::SUGGEST_REASSIGN);
        }
        $newsletters = [];
        foreach ($this->connection->fetchFirstColumn('SELECT `groups` FROM s_campaigns_mailings WHERE status IN (0, 1)') as $groups) {
            foreach (array_intersect($ids, NewsletterRecipients::decode($groups)['recipientGroups']) as $id) {
                $newsletters[$id] = ($newsletters[$id] ?? 0) + 1;
            }
        }
        foreach ($newsletters as $id => $number) {
            $usages[$id][] = new Usage('newsletter', $number, Usage::EFFECT_BLOCKS, suggestion: Usage::SUGGEST_REASSIGN);
        }
        $default = (int) $this->config->get('sNEWSLETTERDEFAULTGROUP');
        if (\in_array($default, $ids, true)) {
            $usages[$default][] = new Usage('setting', 1, Usage::EFFECT_BLOCKS);
        }

        return $usages;
    }
}
