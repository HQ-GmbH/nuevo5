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

namespace Shopware\Tests\Functional\_sql\migrations;

use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;

class Migrations_Migration3001Test extends TestCase
{
    use ContainerTrait;

    /**
     * Migration 3001 linked the online help to the project; Migration 3013 replaced the target with the
     * GitHub Discussions of the project.
     */
    public function testOnlineHelpOpensProjectHelp(): void
    {
        $onclick = $this->getContainer()->get('dbal_connection')
            ->fetchOne("SELECT onclick FROM s_core_menu WHERE `name` = 'Onlinehilfe aufrufen'");

        static::assertSame(
            "window.open('https://github.com/HQ-GmbH/nuevo5/discussions')",
            $onclick
        );
    }

    public function testCoreSnippetsContainNoDeadShopware5DocumentationLinks(): void
    {
        $count = (int) $this->getContainer()->get('dbal_connection')->fetchOne(
            "SELECT COUNT(*) FROM s_core_snippets
             WHERE `namespace` IN ('backend/content_type_manager/main', 'backend/first_run_wizard/main', 'backend/performance/main', 'backend/plugin_manager/exceptions', 'backend/plugin_manager/translation')
             AND (`value` LIKE '%docs.shopware.com/de/shopware-5-de%' OR `value` LIKE '%docs.shopware.com/en/shopware-5-en%' OR `value` LIKE '%developers.shopware.com%')"
        );

        static::assertSame(0, $count);
    }

    public function testAboutFooterNamesShopwareAgAndContributors(): void
    {
        $values = $this->getContainer()->get('dbal_connection')->fetchFirstColumn(
            "SELECT `value` FROM s_core_snippets WHERE `namespace` = 'backend/index/controller/main' AND `name` = 'about/footer'"
        );

        foreach ($values as $value) {
            static::assertStringNotContainsString('All rights reserved', $value);
            static::assertStringNotContainsString('Alle Rechte reserviert', $value);
            static::assertStringContainsString('shopware AG', $value);
            static::assertStringContainsString('HQ GmbH', $value);
        }
    }
}
