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

namespace Shopware\Tests\Functional\Controllers\Backend;

use Enlight_Components_Test_Controller_TestCase;
use ReflectionMethod;
use Shopware\Models\Shop\Shop;
use Shopware\Models\Shop\Template;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware_Controllers_Backend_FirstRunWizard;

/**
 * Logo and colours of the wizard belong to the theme that the shop uses.
 */
class FirstRunWizardThemeTest extends Enlight_Components_Test_Controller_TestCase
{
    use ContainerTrait;

    public function testThemeOfTheShopIsConfigured(): void
    {
        $responsive = $this->getContainer()->get('models')->getRepository(Template::class)->findOneBy(['template' => 'Responsive']);
        static::assertInstanceOf(Template::class, $responsive);
        $nuevo5 = $this->getContainer()->get('models')->getRepository(Template::class)->findOneBy(['template' => 'Nuevo5']);
        static::assertInstanceOf(Template::class, $nuevo5);

        static::assertSame($nuevo5, $this->themeFor($nuevo5));
        static::assertSame($responsive, $this->themeFor($responsive));

        // A theme without settings of its own takes the ones of the theme it is based on
        $own = new Template();
        $own->setTemplate('N5Own');
        $own->setParent($nuevo5);
        static::assertSame($nuevo5, $this->themeFor($own));
        static::assertSame($responsive, $this->themeFor(null));
    }

    private function themeFor(?Template $theme): Template
    {
        $shop = static::createStub(Shop::class);
        $shop->method('getTemplate')->willReturn($theme);
        $controller = new Shopware_Controllers_Backend_FirstRunWizard();
        $controller->setContainer($this->getContainer());

        return (new ReflectionMethod($controller, 'getConfigurableTheme'))->invoke($controller, $shop);
    }
}
