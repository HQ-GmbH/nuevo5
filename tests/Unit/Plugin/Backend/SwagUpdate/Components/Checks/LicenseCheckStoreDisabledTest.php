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

namespace Shopware\Tests\Unit\Plugin\Backend\SwagUpdate\Components\Checks;

use Doctrine\DBAL\Connection;
use Enlight_Components_Snippet_Namespace;
use PHPUnit\Framework\TestCase;
use ShopwarePlugins\SwagUpdate\Components\Checks\LicenseCheck;
use ShopwarePlugins\SwagUpdate\Components\Validation;

/**
 * Finding B4 of the store concept: the license check of the update wizard ignored "store.enabled" and built its URL
 * from the empty endpoint. With the store disabled it is now skipped without reading licenses or sending a request.
 */
class LicenseCheckStoreDisabledTest extends TestCase
{
    private const REQUIREMENT = [
        'type' => LicenseCheck::CHECK_TYPE,
        'value' => ['licenseKeys' => ['SwagCommercial']],
        'level' => Validation::REQUIREMENT_CRITICAL,
    ];

    public function testCheckIsSkippedWhenStoreIsDisabled(): void
    {
        $result = $this->createCheck('https://store.example.invalid', false)->check(self::REQUIREMENT);

        static::assertSame([
            'type' => LicenseCheck::CHECK_TYPE,
            'errorLevel' => Validation::REQUIREMENT_VALID,
            'message' => 'skipped',
        ], $result);
    }

    public function testCheckIsSkippedWithoutEndpoint(): void
    {
        $result = $this->createCheck('', true)->check(self::REQUIREMENT);

        static::assertIsArray($result);
        static::assertSame(Validation::REQUIREMENT_VALID, $result['errorLevel']);
        static::assertSame('skipped', $result['message']);
    }

    private function createCheck(string $endpoint, bool $storeEnabled): LicenseCheck
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(static::never())->method('createQueryBuilder');

        $namespace = $this->getMockBuilder(Enlight_Components_Snippet_Namespace::class)
            ->disableOriginalConstructor()
            ->getMock();
        $namespace->method('get')->willReturnCallback(static function (string $name): string {
            return $name === 'controller/check_license_skipped' ? 'skipped' : 'unexpected snippet ' . $name;
        });

        return new LicenseCheck($connection, $endpoint, '5.7.20', $namespace, $storeEnabled);
    }
}
