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

namespace Shopware\Tests\Functional\Controllers\Frontend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Failed logins of customers: what is counted, when an account is locked and what the visitor is told.
 */
class LoginTest extends Enlight_Components_Test_Controller_TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const EMAIL = 'n5-login@example.org';

    private const SUM = 'SELECT SUM(failedlogins) FROM s_user';

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    protected function tearDown(): void
    {
        $this->getContainer()->get('modules')->Admin()->scopedRegistration = false;
        $this->Template()->clearAllAssign();
        parent::tearDown();
    }

    public function testEmojiIsAnsweredLikeAnUnknownAddress(): void
    {
        $this->account(0);
        $before = $this->connection->fetchOne(self::SUM);
        $unknown = $this->login('n5-nobody@example.org');
        static::assertCount(1, $unknown);
        foreach (['a😀@example.org', '😀', self::EMAIL . '😀'] as $email) {
            static::assertSame($unknown, $this->login($email), $email);
        }
        static::assertSame($before, $this->connection->fetchOne(self::SUM));
    }

    public function testAccountIsLockedFromTheFifthFailureOn(): void
    {
        $id = $this->account(0);
        $unknown = $this->login('n5-nobody@example.org');
        foreach ([null, null, null, null, 180, 210] as $index => $seconds) {
            // The message tells about the attempts before
            $message = $this->login(strtoupper(self::EMAIL));
            $index < 5 ? static::assertSame($unknown, $message) : static::assertNotSame($unknown, $message);
            $this->assertState($id, $index + 1, $seconds);
        }
    }

    /**
     * The same address in several shops, and orders as a guest.
     */
    public function testAllAccountsOfAnAddressAreCounted(): void
    {
        $first = $this->account(0);
        $other = $this->account(4, shopId: 2);
        $guest = $this->account(3, mode: 1);
        $inactive = $this->account(1, active: 0);

        $this->login(self::EMAIL);
        $this->assertState($first, 1, null);
        $this->assertState($other, 5, 180);
        $this->assertState($guest, 3, null);
        $this->assertState($inactive, 2, null);

        $admin = $this->getContainer()->get('modules')->Admin();
        $admin->scopedRegistration = true;
        static::assertEquals(1, $admin->subshopId);
        $this->getContainer()->get('front')->ensureRequest()->setPost(['email' => self::EMAIL, 'password' => 'n5-wrong']);
        $admin->sLogin();
        $this->assertState($first, 2, null);
        $this->assertState($other, 5, 180);
    }

    /**
     * The wish list of the visitor belongs to the customer after the login, whatever the cookie contains.
     */
    public function testWishListIsTakenOver(): void
    {
        $id = 1;
        $this->connection->update('s_user', ['email' => self::EMAIL, 'password' => md5('n5-right'), 'encoder' => 'md5'], ['id' => $id]);
        $note = ['articlename' => 'N5', 'articleID' => 178, 'ordernumber' => 'SW10178', 'datum' => '2026-12-23'];
        $this->connection->insert('s_order_notes', $note + ['sUniqueID' => 'n5-notes', 'userID' => 0]);
        $own = $this->connection->lastInsertId();
        $this->connection->insert('s_order_notes', $note + ['sUniqueID' => 'n5-other', 'userID' => 0]);
        $other = $this->connection->lastInsertId();
        $owner = fn ($noteId): array => (array) $this->connection->fetchNumeric('SELECT userID, sUniqueID FROM s_order_notes WHERE id = ?', [$noteId]);

        $session = $this->getContainer()->get('session');
        foreach (['n5-notes😀' => [0, 'n5-notes'], 'n5-notes' => [$id, null]] as $cookie => $expected) {
            $this->reset();
            $this->Request()->setMethod('POST');
            $this->Request()->setPost(['email' => self::EMAIL, 'password' => 'n5-right']);
            $this->Request()->setCookie('sUniqueID', $cookie);
            $this->getContainer()->get('front')->setRequest($this->Request());
            $this->getContainer()->get('modules')->Admin()->sLogin();
            static::assertEquals($id, $session->get('sUserId'), $cookie);
            static::assertEquals($expected, $owner($own), $cookie);
            static::assertEquals([0, 'n5-other'], $owner($other), $cookie);
            $session->remove('sUserId');
        }
    }

    /**
     * @return list<string>
     */
    private function login(string $email): array
    {
        $this->Template()->clearAllAssign();
        $this->reset();
        $this->Request()->setMethod('POST');
        $this->Request()->setPost(['email' => $email, 'password' => 'n5-wrong']);
        $this->dispatch('/account/login');
        static::assertSame(200, $this->Response()->getHttpResponseCode());
        $messages = $this->View()->getAssign('sErrorMessages');
        static::assertIsArray($messages);

        return array_values($messages);
    }

    private function assertState(int $id, int $failures, ?int $seconds): void
    {
        $row = $this->connection->fetchAssociative('SELECT failedlogins, TIMESTAMPDIFF(SECOND, NOW(), lockeduntil) AS seconds FROM s_user WHERE id = ?', [$id]);
        static::assertIsArray($row);
        static::assertSame($failures, (int) $row['failedlogins']);
        $seconds === null ? static::assertNull($row['seconds']) : static::assertEqualsWithDelta($seconds, (int) $row['seconds'], 20);
    }

    private function account(int $failures, int $shopId = 1, int $mode = 0, int $active = 1): int
    {
        $this->connection->insert('s_user', [
            'password' => 'n5', 'encoder' => 'bcrypt', 'email' => self::EMAIL, 'active' => $active, 'accountmode' => $mode, 'confirmationkey' => '',
            'customergroup' => 'EK', 'paymentpreset' => 0, 'language' => '1', 'subshopID' => $shopId, 'referer' => '', 'internalcomment' => '',
            'failedlogins' => $failures, 'firstlogin' => '2026-01-01', 'lastlogin' => '2026-01-01 00:00:00',
        ]);

        return (int) $this->connection->lastInsertId();
    }
}
