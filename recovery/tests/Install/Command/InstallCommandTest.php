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
 * since 2026-12-14; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Recovery\Tests\Install\Command;

use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;
use Pimple\Container;
use RuntimeException;
use Shopware\Recovery\Common\IOHelper;
use Shopware\Recovery\Install\Command\InstallCommand;
use Shopware\Recovery\Install\Struct\AdminUser;
use Shopware\Recovery\Install\Struct\DatabaseConnectionInformation;
use Shopware\Recovery\Install\Struct\Shop;
use Shopware\Recovery\Tests\Traits\InstallCommandTestTrait;
use Symfony\Component\Console\Question\Question;

#[CoversMethod(\Shopware\Recovery\Install\Command\InstallCommand::class, 'printStartMessage')]
class InstallCommandTest extends TestCase
{
    use InstallCommandTestTrait;

    public function testPrintStartMessage(): void
    {
        $ioHelper = static::createMock(IOHelper::class);
        $container = static::createMock(Container::class);

        $container->expects(static::once())
            ->method('offsetGet')
            ->with('shopware.version');

        $ioHelper->expects(static::exactly(2))
            ->method('cls');

        $ioHelper->expects(static::once())
            ->method('printBanner');

        $ioHelper->expects(static::exactly(2))
            ->method('writeln');

        $ioHelper->expects(static::once())
            ->method('ask')
            ->with(static::callback(static function (Question $question): bool {
                return $question->getDefault() === \PHP_EOL;
            }));

        $executeStartMessage = $this->initializeCommandAndCall($ioHelper, $container, 'printStartMessage');

        $executeStartMessage->call(new InstallCommand());
    }

    public function testExistingShopIsNotOverwrittenWithoutADialog(): void
    {
        $ioHelper = static::createStub(IOHelper::class);
        $ioHelper->method('isInteractive')->willReturn(false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The database "shop" already contains a shop. Nothing was changed.');
        $this->initializeCommandAndCall($ioHelper, static::createStub(Container::class), 'shouldSkipImport', ['shop'])->call(new InstallCommand());
    }

    public function testAllMissingValuesAreNamedAtOnce(): void
    {
        $database = new DatabaseConnectionInformation(['username' => 'user']);
        $shop = new Shop(['name' => 'Shop', 'host' => 'localhost', 'email' => 'shop', 'locale' => 'fr_FR', 'currency' => 'EUR']);
        $admin = new AdminUser(['username' => 'admin', 'name' => 'Admin', 'password' => 'secret', 'email' => 'admin@example.com', 'locale' => 'de_DE']);
        $validate = fn (array $arguments) => $this->initializeCommandAndCall(static::createStub(IOHelper::class), static::createStub(Container::class), 'validate', $arguments)->call(new InstallCommand());

        try {
            $validate([$database, $shop, $admin]);
            static::fail('Values are missing');
        } catch (RuntimeException $e) {
            static::assertSame("Nothing was installed:\n- --db-name is missing\n- --shop-email is not an e-mail address\n- --shop-locale must be one of de_DE, en_GB", $e->getMessage());
        }

        $database->databaseName = 'shop';
        $shop->email = 'shop@localhost';
        $shop->locale = 'en_GB';
        $validate([$database, $shop, $admin]);
        $validate([$database, $shop, null]);
    }
}
