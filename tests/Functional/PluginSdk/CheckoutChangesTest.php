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
use Shopware\Tests\Functional\Components\CheckoutTest;

/**
 * An order in the shop is saved in many steps; plugins hear of it once, when it is complete.
 */
class CheckoutChangesTest extends CheckoutTest
{
    use ChangeListenerTrait;

    public bool $clearBasketOnReset = false;

    public function testAnOrderIsReportedOnce(): void
    {
        $number = $this->createProduct();
        $connection = $this->getContainer()->get(Connection::class);
        $variantId = (int) $connection->fetchOne('SELECT id FROM s_articles_details WHERE ordernumber = ?', [$number]);
        $last = (int) $connection->fetchOne('SELECT MAX(id) FROM s_order');
        $this->loginFrontendCustomer();
        $this->listen();
        $this->addProduct($number, 2);
        $this->visitConfirm();
        // The cancelled order was saved
        static::assertGreaterThan($last, (int) $connection->fetchOne("SELECT MAX(id) FROM s_order WHERE ordernumber = '0' AND status = -1"));
        static::assertSame([], $this->heard());

        $this->visitFinish();
        $order = $connection->fetchAssociative('SELECT id, ordernumber, status FROM s_order ORDER BY id DESC LIMIT 1');
        static::assertIsArray($order);
        static::assertNotSame('0', (string) $order['ordernumber']);
        static::assertSame(['order created ' . $order['id'], 'variant updated ' . $variantId . ' inStock'], $this->heard());
    }

    /**
     * Same change as in {@see SavedChangesTest::testStatusOfAnOrder()}, saved by the order list of the classic backend.
     */
    public function testStatusFromTheClassicBackend(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $id = (int) $connection->fetchOne("SELECT id FROM s_order WHERE ordernumber = '20001'");
        $connection->update('s_order', ['status' => 0, 'cleared' => 17], ['id' => $id]);
        $this->getContainer()->get('models')->clear();
        $auth = $this->getContainer()->get('plugins')->Backend()->Auth();
        $auth->setNoAuth();
        $auth->setNoAcl();
        $this->listen();
        try {
            $this->Request()->setMethod('POST');
            $this->Request()->setPost(['orders' => [['id' => $id, 'status' => 1, 'cleared' => 12]]]);
            $this->dispatch('backend/Order/batchProcess');
            static::assertTrue($this->View()->getAssign('success'));
        } finally {
            $auth->setNoAuth(false);
            $auth->setNoAcl(false);
        }
        static::assertSame(['order updated ' . $id . ' orderStatus,paymentStatus [0,1,17,12]'], $this->heard());
    }
}
