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

namespace Shopware\Recovery\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Shopware\Recovery\Common\HttpClient\Client;
use Shopware\Recovery\Common\Service\Notification;

class NotificationTest extends TestCase
{
    public function testInstallerSendsNoUsageTracking(): void
    {
        $client = $this->createMock(Client::class);
        $client->expects(static::never())->method('post');
        $client->expects(static::never())->method('get');

        $notification = new Notification('https://store.example.invalid', 'unique-id', $client);

        static::assertFalse($notification->doTrackEvent('Installer started'));
        static::assertFalse($notification->doTrackEvent('Installer finished', ['method' => 'installer']));
    }

    public function testInstallerConfigContainsNoShopwareApi(): void
    {
        $config = (string) file_get_contents(__DIR__ . '/../../install/config/production.php');

        static::assertStringNotContainsString('api.shopware.com', $config);
        static::assertStringNotContainsString('tos.urls', $config);
    }
}
