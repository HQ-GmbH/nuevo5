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

namespace Shopware\Tests\Functional\Components\Partner;

use Doctrine\DBAL\Connection;
use Nuevo5\Components\Partner\PartnerAttribution;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\TestReflectionHelper;
use sOrder;

/**
 * Orders and customers of the partner program: only active partners count.
 */
class PartnerAttributionTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private int $active;

    private int $inactive;

    protected function setUp(): void
    {
        $this->active = $this->partner('N5active', true);
        $this->inactive = $this->partner('N5inactive', false);
    }

    protected function tearDown(): void
    {
        $this->getContainer()->get('session')->offsetUnset('sPartner');
        $this->getContainer()->get('config')->offsetSet(PartnerAttribution::SETTING, null);
    }

    public function testOrdersBelongToActivePartnersAndNewslettersOnly(): void
    {
        static::assertSame('N5active', $this->orderCode('N5active'));
        static::assertSame('N5active', $this->orderCode('n5ACTIVE'));
        static::assertNull($this->orderCode('N5inactive'));
        static::assertNull($this->orderCode('N5unknown'));
        static::assertNull($this->orderCode(null));
        static::assertSame('sCampaign7', $this->orderCode('sCampaign7'));
    }

    public function testOrdersOfAssignedCustomers(): void
    {
        static::assertSame('N5active', $this->orderCode(null, $this->active));
        static::assertSame('N5active', $this->orderCode('N5unknown', $this->active));
        static::assertSame('sCampaign7', $this->orderCode('sCampaign7', $this->active));
        static::assertNull($this->orderCode(null, $this->inactive));
    }

    /**
     * @return array<string, array{bool, string, string}>
     */
    public static function registrations(): array
    {
        return [
            'on' => [true, 'N5active', 'N5active'],
            'on, number' => [true, '12', '12'],
            'off' => [false, 'N5active', ''],
            'off, number as before' => [false, '12', '12'],
            'off, starts with a number' => [false, '12abc', ''],
            'off, leading zero' => [false, '012', ''],
            'off, no partner' => [false, '', ''],
        ];
    }

    #[DataProvider('registrations')]
    public function testCodeForTheRegistration(bool $permanent, string $code, string $expected): void
    {
        $this->getContainer()->get('config')->offsetSet(PartnerAttribution::SETTING, $permanent);

        static::assertSame($expected, $this->getContainer()->get(PartnerAttribution::class)->getRegistrationCode($code));
    }

    private function orderCode(?string $sessionCode, int $affiliate = 0): ?string
    {
        $this->getContainer()->get('session')->offsetSet('sPartner', $sessionCode);

        return TestReflectionHelper::getMethod(sOrder::class, 'getPartnerCode')->invoke($this->getContainer()->get('modules')->Order(), $affiliate);
    }

    private function partner(string $code, bool $active): int
    {
        $connection = $this->getContainer()->get(Connection::class);
        $connection->insert('s_emarketing_partner', [
            'idcode' => $code, 'datum' => '2026-01-01', 'company' => 'N5', 'contact' => '', 'street' => '', 'zipcode' => '', 'city' => '', 'phone' => '', 'fax' => '',
            'country' => '', 'email' => '', 'web' => '', 'profil' => '', 'fix' => 0, 'percent' => 10, 'cookielifetime' => 3600, 'active' => (int) $active,
        ]);

        return (int) $connection->lastInsertId();
    }
}
