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

namespace Shopware\Tests\Functional\Controllers\Backend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Failed logins in the classic backend: what is counted and when an account is locked.
 */
class LoginTest extends Enlight_Components_Test_Controller_TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const STATES = 'SELECT id, failedlogins, lockeduntil FROM s_core_auth ORDER BY id';

    public function testEmojiIsAnsweredLikeAnUnknownUser(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $before = $connection->fetchAllAssociative(self::STATES);
        $unknown = $this->login('n5-nobody');
        static::assertFalse($unknown['success']);
        foreach (['x😀', '😀', 'demo😀'] as $username) {
            static::assertSame($unknown, $this->login($username), $username);
        }
        static::assertSame($before, $connection->fetchAllAssociative(self::STATES));
    }

    public function testAccountIsLockedFromTheFifthFailureOn(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $connection->insert('s_core_auth', [
            'roleID' => 1, 'username' => 'n5-login', 'password' => 'n5', 'encoder' => 'bcrypt', 'localeID' => 1, 'name' => 'n5', 'email' => 'n5@example.org',
            'active' => 1, 'failedlogins' => 0, 'lastlogin' => '2026-01-01 00:00:00',
        ]);
        $id = (int) $connection->lastInsertId();
        $others = $connection->fetchAllAssociative('SELECT id, failedlogins, lockeduntil FROM s_core_auth WHERE id <> ? ORDER BY id', [$id]);

        foreach ([null, null, null, null, 120, 150] as $index => $seconds) {
            static::assertFalse($this->login('N5-LOGIN')['success']);
            $row = $connection->fetchAssociative('SELECT failedlogins, TIMESTAMPDIFF(SECOND, ?, lockeduntil) AS seconds FROM s_core_auth WHERE id = ?', [date('Y-m-d H:i:s'), $id]);
            static::assertIsArray($row);
            static::assertSame($index + 1, (int) $row['failedlogins']);
            $seconds === null ? static::assertNull($row['seconds']) : static::assertEqualsWithDelta($seconds, (int) $row['seconds'], 20);
        }
        static::assertSame($others, $connection->fetchAllAssociative('SELECT id, failedlogins, lockeduntil FROM s_core_auth WHERE id <> ? ORDER BY id', [$id]));
    }

    /**
     * @return array<string, mixed>
     */
    private function login(string $username): array
    {
        $this->Template()->clearAllAssign();
        $this->reset();
        $this->Request()->setMethod('POST');
        $this->Request()->setPost(['username' => $username, 'password' => 'n5-wrong']);
        $this->dispatch('/backend/Login/login');

        return $this->View()->getAssign();
    }
}
