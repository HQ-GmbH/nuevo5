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

namespace Shopware\Tests\Functional\Controllers\Frontend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * A confirmation counts only for what it was made for.
 */
class ConfirmationTest extends Enlight_Components_Test_Controller_TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const HASH = 'n5confirmation0123456789abcdef01';

    #[DataProvider('addresses')]
    public function testOtherConfirmationsStayUnused(string $address, string $type): void
    {
        $data = ['newsletter' => 'n5@example.org', 'subscribeToNewsletter' => 1, 'sVoteSummary' => 'n5', 'sVoteStars' => 10, 'sVoteName' => 'n5', 'sVoteComment' => 'n5', 'name' => 'n5', 'eMail' => 'n5@example.org', 'headline' => 'n5', 'comment' => 'n5', 'points' => 10];
        foreach (['n5Other' => 1, $type => 0] as $stored => $remaining) {
            $connection = $this->getContainer()->get(Connection::class);
            $connection->insert('s_core_optin', ['type' => $stored, 'datum' => date('Y-m-d H:i:s'), 'hash' => self::HASH, 'data' => serialize($data)]);
            $this->reset();
            $this->dispatch($address . self::HASH);
            static::assertSame($remaining, (int) $connection->fetchOne('SELECT COUNT(*) FROM s_core_optin WHERE hash = ?', [self::HASH]), $stored);
            $connection->delete('s_core_optin', ['hash' => self::HASH]);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function addresses(): iterable
    {
        yield 'newsletter' => ['/newsletter/index?sConfirmation=', 'swNewsletter'];
        yield 'review' => ['/detail/rating?sArticle=2&sConfirmation=', 'swProductVote'];
        yield 'blog' => ['/blog/rating?blogArticle=3&sConfirmation=', 'swComment'];
    }

    public function testFormOfACustomerIsFilledFromTheSession(): void
    {
        $session = $this->getContainer()->get('session');
        $this->dispatch('/widgets/blog/form?customerData=1&sArticleId=3');
        static::assertNull($this->View()->getAssign('sFormData'));

        $this->reset();
        $session->offsetSet('sUserId', 1);
        $session->offsetSet('sUserMail', $this->getContainer()->get(Connection::class)->fetchOne('SELECT email FROM s_user WHERE id = 1'));
        try {
            $this->dispatch('/widgets/blog/form?customerData=1&sArticleId=3');
            $data = $this->View()->getAssign('sFormData');
        } finally {
            $session->offsetUnset('sUserId');
            $session->offsetUnset('sUserMail');
        }
        static::assertStringContainsString('@', $data['eMail']);
        static::assertNotSame('', $data['name']);
    }
}
