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

namespace Nuevo5\Components\Partner;

use Doctrine\DBAL\Connection;
use Shopware_Components_Config;

/**
 * Which partner of the partner program an order or a new customer belongs to. Only active partners count.
 */
final class PartnerAttribution
{
    /**
     * Basic setting (migration 3355): new customers who came with the link of a partner belong to that partner for good
     */
    public const SETTING = 'nuevo5PartnerPermanent';

    /**
     * Attribute of the shop that carries the value "code" from the registration to RegisterService
     */
    public const SHOP_ATTRIBUTE = 'nuevo5_partner';

    /**
     * Codes of links in newsletters. They are no partners, but orders store them as well.
     */
    public const CAMPAIGN_PREFIX = 'sCampaign';

    public function __construct(
        private readonly Connection $connection,
        private readonly Shopware_Components_Config $config,
    ) {
    }

    /**
     * @return array{idcode: string, cookielifetime: string|int|null}|null
     */
    public function findActive(string $code): ?array
    {
        if ($code === '') {
            return null;
        }
        /** @var array{idcode: string, cookielifetime: string|int|null}|false $partner */
        $partner = $this->connection->fetchAssociative(
            'SELECT idcode, cookielifetime FROM s_emarketing_partner WHERE active = 1 AND idcode = ? ORDER BY id LIMIT 1',
            [$code]
        );

        return $partner ?: null;
    }

    /**
     * Code an order stores for the code of the session: a newsletter or an active partner.
     */
    public function getOrderCode(string $code): ?string
    {
        return str_starts_with($code, self::CAMPAIGN_PREFIX) ? $code : ($this->findActive($code)['idcode'] ?? null);
    }

    /**
     * Code of the partner a new customer will belong to, empty for none; RegisterService looks up the partner.
     *
     * Without the setting only codes that are whole numbers count: The shop always converted the code to a number, so
     * customers of these partners have belonged to them for good all along.
     */
    public function getRegistrationCode(string $code): string
    {
        return $this->config->get(self::SETTING) || (string) (int) $code === $code ? $code : '';
    }
}
