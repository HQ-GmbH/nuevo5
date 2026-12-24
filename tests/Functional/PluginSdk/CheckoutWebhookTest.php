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

namespace Shopware\Tests\Functional\PluginSdk;

use Doctrine\DBAL\Connection;
use Shopware\Tests\Functional\AdminApi\WebhookWorld;
use Shopware\Tests\Functional\Components\CheckoutTest;

/**
 * A receiver gets one "order.created" for an order in the shop, and no "order.updated" before.
 */
class CheckoutWebhookTest extends CheckoutTest
{
    use ChangeListenerTrait;

    public bool $clearBasketOnReset = false;

    protected function tearDown(): void
    {
        WebhookWorld::forget($this->getContainer());
        parent::tearDown();
    }

    public function testAnOrderIsSentOnce(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $number = $this->createProduct();
        $world = new WebhookWorld($this->getContainer(), $connection);
        $webhook = $world->addWebhook(['order.created', 'order.updated', 'order.deleted']);
        $world->switchOn();
        $this->loginFrontendCustomer();
        $this->listen();
        $this->addProduct($number, 2);
        $this->visitConfirm();
        $this->visitFinish();
        $this->changes();

        $order = (int) $connection->fetchOne('SELECT MAX(id) FROM s_order');
        $world->catchUp();
        static::assertSame(1, $world->sendAll($webhook));
        $body = $world->received[0]['body'];
        static::assertSame(['order.created', ['entity' => 'order', 'ids' => [$order], 'fields' => []]], [$body['type'], $body['data']]);
    }
}
