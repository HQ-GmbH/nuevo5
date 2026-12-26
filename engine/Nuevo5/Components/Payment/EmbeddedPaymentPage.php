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

namespace Nuevo5\Components\Payment;

use Doctrine\DBAL\Connection;

/**
 * Address of the page a payment method shows in a frame at the end of the order process (column "embediframe").
 *
 * The page gets "sCoreId", "sAGB" and "__basket_signature" as in Shopware 5. Scripts of older payment modules that run
 * without the shop find the order with "sCoreId". It is meant for pages of the shop, pages of other hosts do not get it.
 */
final class EmbeddedPaymentPage
{
    /**
     * @param list<string> $shopHosts host names of the shops, with or without a port
     */
    public static function address(string $page, string $sessionId, string $basketSignature, array $shopHosts): string
    {
        $page = (string) preg_replace('#^[./]+#', '', $page);
        $session = self::isPageOfShop($page, $shopHosts) ? 'sCoreId=' . $sessionId . '&' : '';

        return $page . '?' . $session . 'sAGB=1&__basket_signature=' . $basketSignature;
    }

    /**
     * Hosts of all shops: a payment module may answer under the address of the main shop only.
     *
     * @return list<string>
     */
    public static function shopHosts(Connection $connection): array
    {
        $hosts = [];
        foreach ($connection->fetchAllNumeric('SELECT host, hosts FROM s_core_shops') as [$host, $aliases]) {
            array_push($hosts, (string) $host, ...(preg_split('/\s+/', (string) $aliases) ?: []));
        }

        return array_values(array_unique(array_filter($hosts, static fn (string $host): bool => $host !== '')));
    }

    /**
     * @param list<string> $shopHosts
     */
    private static function isPageOfShop(string $page, array $shopHosts): bool
    {
        // Browsers read a backslash as a slash and leave out line breaks and tabs
        if (preg_match('#[\\\\\t\r\n]#', $page) === 1) {
            return false;
        }
        if (preg_match('#^\s*[a-z][a-z0-9+.-]*:#i', $page) !== 1) {
            return true;
        }
        $host = parse_url(trim($page), PHP_URL_HOST);

        return \is_string($host) && \in_array(self::withoutPort($host), array_map(self::withoutPort(...), $shopHosts), true);
    }

    private static function withoutPort(string $host): string
    {
        return strtolower((string) preg_replace('/:\d+$/D', '', $host));
    }
}
