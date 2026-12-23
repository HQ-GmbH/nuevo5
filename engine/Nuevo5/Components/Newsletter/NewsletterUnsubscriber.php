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

namespace Nuevo5\Components\Newsletter;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Enlight_Event_EventManager;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Internal\ChangeReports;
use Shopware_Components_Config;

/**
 * Takes an address off the newsletter, for the form of the shop and for one click in the mail program.
 */
class NewsletterUnsubscriber
{
    public function __construct(
        private readonly Connection $connection,
        private readonly Enlight_Event_EventManager $events,
        private readonly Shopware_Components_Config $config,
        private readonly ?ChangeReports $changes = null,
    ) {
    }

    /**
     * Removes the address from all recipient groups, with the name and postal address entered there, and from the
     * newsletter of the customer account.
     *
     * @param int|null $groupId further group whose name and postal address are removed, null for the default group
     *
     * @return bool false if the address was not subscribed; plugins are notified in both cases
     */
    public function unsubscribe(string $email, ?int $groupId = null): bool
    {
        $groups = $this->connection->fetchFirstColumn('SELECT DISTINCT groupID FROM s_campaigns_mailaddresses WHERE email = ?', [$email]);
        $groups[] = $groupId ?? (int) $this->config->get('sNEWSLETTERDEFAULTGROUP');
        $removed = (int) $this->connection->delete('s_campaigns_mailaddresses', ['email' => $email]);
        $customerIds = $this->changes?->ids('SELECT id FROM s_user WHERE email = ? AND newsletter <> 0', [$email]) ?? [];
        $customers = (int) $this->connection->update('s_user', ['newsletter' => 0], ['email' => $email]);
        $this->changes?->updated(ChangedEntity::Customer, $customerIds, 'newsletter');
        $this->connection->executeStatement(
            'DELETE FROM s_campaigns_maildata WHERE email = ? AND groupID IN (?)',
            [$email, array_map(intval(...), $groups)],
            [ParameterType::STRING, ArrayParameterType::INTEGER]
        );
        $this->events->notify('Shopware_Modules_Admin_Newsletter_Unsubscribe', ['email' => $email]);

        return $removed > 0 || $customers > 0;
    }
}
