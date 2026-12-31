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

use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware\Recovery\Install\Service\AdminService;
use Shopware\Recovery\Install\Service\ExampleValues;
use Shopware\Recovery\Install\Service\RequiredFields;
use Shopware\Recovery\Install\Struct\AdminUser;
use Shopware\Recovery\Install\Struct\Shop;

/**
 * The installer suggests no names, addresses and passwords and does not go on without them.
 */
class RequiredFieldsTest extends TestCase
{
    private const FIELDS = ['c_config_shopName', 'c_config_mail', 'c_config_admin_name', 'c_config_admin_username', 'c_config_admin_email', 'c_config_admin_password'];

    public function testNamesWhatIsMissing(): void
    {
        $shop = new Shop(['name' => ' ', 'host' => 'localhost', 'locale' => 'de_DE']);
        static::assertSame(['name', 'email'], RequiredFields::missingForShop($shop));
        $admin = new AdminUser(['username' => '0', 'password' => '', 'name' => 'Erika', 'email' => 'erika@example.org', 'locale' => 'de_DE']);
        static::assertSame(['password'], RequiredFields::missingForAdmin($admin));
        $admin->password = 'n5-secret';
        static::assertSame([], RequiredFields::missingForAdmin($admin));
    }

    public function testAnIncompleteAdministratorChangesNothing(): void
    {
        $connection = $this->createMock(PDO::class);
        $connection->expects(static::never())->method('query');
        $connection->expects(static::never())->method('prepare');
        $this->expectException(RuntimeException::class);
        (new AdminService($connection))->createAdmin(new AdminUser(['username' => 'erika', 'locale' => 'de_DE']));
    }

    public function testThePageStartsEmptyAndKeepsWhatWasEntered(): void
    {
        $selected = ['c_config_shop_language' => 'de_DE', 'c_config_shop_currency' => 'EUR'];
        foreach (self::FIELDS as $field) {
            static::assertMatchesRegularExpression('/<input[^>]*value=""\s+name="' . $field . '"[^>]*required="required"/', $this->page($selected), $field);
            static::assertMatchesRegularExpression('/value="n5 value"\s+name="' . $field . '"/', $this->page([$field => 'n5 value'] + $selected), $field);
        }
    }

    /**
     * Without JavaScript the choice stays hidden and the page works as before.
     */
    public function testThePageOffersExamplesForEverythingButThePassword(): void
    {
        $page = $this->page(['c_config_shop_language' => 'de_DE', 'c_config_shop_currency' => 'EUR']);
        static::assertSame(1, preg_match('/<div[^>]*id="example-values"\s+data-values="([^"]*)" hidden>/', $page, $match));
        $values = json_decode(html_entity_decode($match[1]), true);
        static::assertSame(ExampleValues::forPage(), $values);
        static::assertEqualsCanonicalizing(array_diff(self::FIELDS, ['c_config_admin_password']), array_keys($values));
        foreach (['c_config_mail', 'c_config_admin_email'] as $field) {
            static::assertStringEndsWith('@example.com', $values[$field]);
        }
    }

    /**
     * @param array<string, string> $parameters
     */
    private function page(array $parameters): string
    {
        $app = new class() {
            public function render(string $template): void
            {
            }
        };
        $t = new class() {
            public function t(string $key): string
            {
                return $key;
            }
        };
        $menuHelper = new class() {
            public function getCurrentUrl(): string
            {
                return '/configuration/';
            }

            public function getPreviousUrl(): string
            {
                return '/database-import/';
            }
        };
        $error = false;
        ob_start();
        try {
            require __DIR__ . '/../../install/templates/configuration.php';
        } finally {
            $page = (string) ob_get_clean();
        }

        return $page;
    }
}
