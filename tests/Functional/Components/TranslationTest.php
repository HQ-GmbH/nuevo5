<?php

declare(strict_types=1);
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-22; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Components;

use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Translation as TranslationService;

class TranslationTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    public function testTranslateOrdersWithoutDocuments(): void
    {
        $translationService = $this->getTranslationService();

        $orders = require __DIR__ . '/_fixtures/OrdersWithoutDocument.php';
        $result = $translationService->translateOrders($orders, 2);

        static::assertCount(2, $result);
    }

    /**
     * The character set of the table cuts off a text at an emoji. In a row with all records of a type that would lose
     * the translations of the others, too.
     */
    public function testEmojisDoNotDamageStoredTranslations(): void
    {
        $service = $this->getTranslationService();
        $service->write(2, 'n5_test', 5, ['name' => 'Größe €'], true);
        $service->write(2, 'n5_test', 6, ['name' => "Sale \u{1F525} today", 'list' => [["\u{1F4D8} Book"]]], true);
        static::assertSame([5 => ['name' => 'Größe €'], 6 => ['name' => 'Sale  today', 'list' => [[' Book']]]], $service->read(2, 'n5_test'));

        $service->write(2, 'n5_test_single', 7, ['name' => "\u{1F525}Hot"]);
        static::assertSame(['name' => 'Hot'], $service->read(2, 'n5_test_single', 7));
    }

    /**
     * Type and language come from the request.
     */
    public function testDeletingWithAnEmojiDeletesNothing(): void
    {
        $service = $this->getTranslationService();
        $service->write(2, 'n5_test', 7, ['name' => 'a']);
        $service->write(2, 'n5_test', 8, ['name' => 'b']);
        $service->write('2😀', 'n5_test', 7, []);
        $service->write(2, 'n5_test😀', 7, []);
        $service->delete('2😀', 'n5_test', 7);
        $service->delete(null, 'n5_test😀', 7);
        static::assertSame([['name' => 'a'], ['name' => 'b']], [$service->read(2, 'n5_test', 7), $service->read(2, 'n5_test', 8)]);

        $service->write(2, 'n5_test', 7, []);
        static::assertSame([[], ['name' => 'b']], [$service->read(2, 'n5_test', 7), $service->read(2, 'n5_test', 8)]);
        $service->delete(null, 'n5_test', 0);
        static::assertSame([], $service->read(2, 'n5_test', 8));
    }

    private function getTranslationService(): TranslationService
    {
        return $this->getContainer()->get('translation');
    }
}
