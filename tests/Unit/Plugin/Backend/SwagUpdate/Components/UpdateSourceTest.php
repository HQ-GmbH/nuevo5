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

namespace Shopware\Tests\Unit\Plugin\Backend\SwagUpdate\Components;

use PHPUnit\Framework\TestCase;
use ShopwarePlugins\SwagUpdate\Components\UpdateCheck;
use Zend_Http_Client;

/**
 * The backend update must not fetch or offer upstream (shopware AG) packages,
 * because installing them would overwrite the changes of this project.
 */
class UpdateSourceTest extends TestCase
{
    private const UPSTREAM_UPDATE_SOURCES = [
        'shopware-release-cache',
        'github.com/shopware5/shopware/releases',
        'update-api.shopware.com',
    ];

    public function testDisabledUpdateCheckSendsNoRequestAndOffersNoUpdate(): void
    {
        $client = $this->getMockBuilder(Zend_Http_Client::class)->disableOriginalConstructor()->getMock();
        $client->expects(static::never())->method('request');

        $updateCheck = new UpdateCheck($client, false, false, false);

        static::assertNull($updateCheck->checkUpdate('5.7.20'));
    }

    public function testUpdateCheckIsDisabledByDefault(): void
    {
        $config = (string) file_get_contents(__DIR__ . '/../../../../../../engine/Shopware/Configs/Default.php');

        static::assertMatchesRegularExpression("/'update' => \\[\\s*(\\/\\/[^\\n]*\\s*)*'enabled' => false,\\s*'url' => null,/", $config);
    }

    /**
     * @dataProvider coreFileProvider
     */
    public function testCoreContainsNoUpstreamUpdateSource(string $file): void
    {
        $content = (string) file_get_contents(__DIR__ . '/../../../../../../' . $file);

        foreach (self::UPSTREAM_UPDATE_SOURCES as $source) {
            static::assertStringNotContainsString($source, $content, sprintf('%s must not reference the upstream update source "%s"', $file, $source));
        }
    }

    /**
     * @return iterable<array{string}>
     */
    public function coreFileProvider(): iterable
    {
        yield ['engine/Shopware/Configs/Default.php'];
        yield ['engine/Shopware/Components/DependencyInjection/services.xml'];
        yield ['engine/Shopware/Plugins/Default/Backend/SwagUpdate/Components/UpdateCheck.php'];
    }
}
