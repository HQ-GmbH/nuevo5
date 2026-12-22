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

namespace Shopware\Tests\Unit\AdminApi;

use PHPUnit\Framework\TestCase;

/**
 * The Admin API creates all controllers with every request, also at the sign-in. A service that needs the mail settings
 * must therefore only be created when a mail is sent: broken settings would otherwise stop the whole backend.
 */
class MailServicesOnDemandTest extends TestCase
{
    public function testNoServiceCreatesTheMailerAtOnce(): void
    {
        $directory = __DIR__ . '/../../../engine/Shopware/Components/DependencyInjection/';
        $files = array_merge([$directory . 'admin-api.xml'], glob($directory . 'admin-api/*.xml') ?: []);
        static::assertGreaterThan(10, \count($files));
        foreach ($files as $file) {
            static::assertDoesNotMatchRegularExpression(
                '/type="service"\s+id="(?:mail|mailtransport|modules|system|shopware\.mail_transport|templatemail|[^"]*LogEntryMailBuilder(?:Interface)?|Enlight_Components_Mail|Shopware_Components_TemplateMail)"/',
                (string) file_get_contents($file),
                basename($file) . ': use type="service_closure"'
            );
        }
    }
}
