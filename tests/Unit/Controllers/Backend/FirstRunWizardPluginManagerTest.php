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

namespace Shopware\Tests\Unit\Controllers\Backend;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\PluginInstallerBundle\Service\AccountManagerService;
use Shopware\Bundle\PluginInstallerBundle\Struct\LocaleStruct;
use Shopware\Components\DependencyInjection\Container;
use Shopware\Tests\TestReflectionHelper;
use Shopware_Components_Auth;
use Shopware_Controllers_Backend_FirstRunWizardPluginManager;

#[AllowMockObjectsWithoutExpectations]
class FirstRunWizardPluginManagerTest extends TestCase
{
    public function setUp(): void
    {
        Shopware_Controllers_Backend_FirstRunWizardPluginManager::$locales = [];
    }

    public function testGetCurrentLocaleWIthouthContent(): void
    {
        $controller = new Shopware_Controllers_Backend_FirstRunWizardPluginManager();

        $localeStruct = new LocaleStruct();
        $localeStruct->setName('foo_bar');
        $testLocale = 'bar_foo';

        $mock = $this->getMockContainer($localeStruct, $testLocale);

        $controller->setContainer($mock);

        $currentLocaleMethode = TestReflectionHelper::getMethod(\get_class($controller), 'getCurrentLocale');

        static::assertNull($currentLocaleMethode->invoke($controller));
    }

    public function testGetCurrentLocaleWithEnglish(): void
    {
        $controller = new Shopware_Controllers_Backend_FirstRunWizardPluginManager();

        $localeStruct = new LocaleStruct();
        $localeStruct->setName('en_GB');
        $testLocale = 'bar_foo';

        $mock = $this->getMockContainer($localeStruct, $testLocale);

        $controller->setContainer($mock);

        $currentLocaleMethode = TestReflectionHelper::getMethod(\get_class($controller), 'getCurrentLocale');

        static::assertSame('en_GB', $currentLocaleMethode->invoke($controller)->getName());
    }

    public function testGetCurrentLocaleWithSameContent(): void
    {
        $controller = new Shopware_Controllers_Backend_FirstRunWizardPluginManager();

        $localeStruct = new LocaleStruct();
        $localeStruct->setName('de_DE');
        $testLocale = 'de_DE';

        $mock = $this->getMockContainer($localeStruct, $testLocale);

        $controller->setContainer($mock);

        $currentLocaleMethode = TestReflectionHelper::getMethod(\get_class($controller), 'getCurrentLocale');

        static::assertSame('de_DE', $currentLocaleMethode->invoke($controller)->getName());
    }

    private function getMockContainer(LocaleStruct $localeStruct, string $testLocale): Container
    {
        $accountManagerServiceMock = static::createStub(AccountManagerService::class);
        $accountManagerServiceMock->method('getLocales')->willReturn([$localeStruct]);

        $auth = static::createStub(Shopware_Components_Auth::class);
        $auth->method('getIdentity')->willReturn(new class($testLocale) {
            /**
             * @var object
             */
            public $locale;

            public function __construct(string $testLocale)
            {
                $this->locale = new class($testLocale) {
                    /**
                     * @var string
                     */
                    public $locale;

                    public function __construct(string $testLocale)
                    {
                        $this->locale = $testLocale;
                    }

                    public function getLocale(): string
                    {
                        return $this->locale;
                    }
                };
            }
        });

        $mock = $this->createMock(Container::class);
        $mock->method('get')->willReturnOnConsecutiveCalls($accountManagerServiceMock, $auth);

        return $mock;
    }
}
