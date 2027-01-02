<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2027 HQ GmbH and contributors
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

namespace Shopware\Tests\Functional\Components\Form;

use Doctrine\DBAL\Connection;
use Nuevo5\Components\Form\ConfirmationLinks;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

class ConfirmationLinksTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const DATA = ['name' => 'n5 😀', 'list' => ['🎉' => 'ä']];

    public function testLinkIsOnlyUsedUpTogetherWithTheSavedForm(): void
    {
        $links = $this->getContainer()->get(ConfirmationLinks::class);
        $connection = $this->getContainer()->get(Connection::class);
        $save = static fn (): int => (int) $connection->insert('s_core_optin', ['datum' => date('Y-m-d H:i:s'), 'hash' => 'n5saved', 'data' => '', 'type' => 'n5']);
        $saved = static fn (): bool => $connection->fetchOne('SELECT 1 FROM s_core_optin WHERE hash = ?', ['n5saved']) !== false;
        $hash = $links->create('n5', self::DATA);

        static::assertNull($links->find('n5Other', $hash));
        static::assertNull($links->find('n5', [$hash]));
        static::assertFalse($links->redeem('n5Other', $hash, $save));
        static::assertFalse($links->redeem('n5', $hash, static fn (): bool => $save() !== 1));
        try {
            $links->redeem('n5', $hash, static function () use ($save): void {
                $save();
                throw new RuntimeException('not saved');
            });
            static::fail('The error is missing.');
        } catch (RuntimeException $exception) {
            static::assertSame('not saved', $exception->getMessage());
        }
        static::assertFalse($saved());
        static::assertSame(self::DATA, $links->find('n5', $hash)['data'] ?? null);

        static::assertTrue($links->redeem('n5', $hash, $save));
        static::assertTrue($saved());
        static::assertNull($links->find('n5', $hash));
        static::assertFalse($links->redeem('n5', $hash, static fn () => static::fail('The link was used already.')));
    }
}
