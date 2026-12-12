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

class Migrations_Migration3003Test extends TestCase
{
    use ContainerTrait;

    public function testNewsWidgetIsLabelledNuevo5News(): void
    {
        $label = $this->getContainer()->get('dbal_connection')
            ->fetchOne("SELECT label FROM s_core_widgets WHERE `name` = 'swag-shopware-news-widget'");

        static::assertSame('nuevo5 News', $label);
    }

    public function testNewsFetchSettingExistsInBackendFormAndIsEnabled(): void
    {
        $row = $this->getContainer()->get('dbal_connection')->fetchAssociative(
            "SELECT e.value, e.type, f.name AS form FROM s_core_config_elements e
             JOIN s_core_config_forms f ON f.id = e.form_id
             WHERE e.name = 'nuevo5NewsFetch'"
        );

        static::assertIsArray($row);
        static::assertSame('b:1;', $row['value']);
        static::assertSame('boolean', $row['type']);
        static::assertSame('Auth', $row['form']);
    }

    public function testNoShopwareNewsSnippetsRemain(): void
    {
        $count = (int) $this->getContainer()->get('dbal_connection')->fetchOne(
            "SELECT COUNT(*) FROM s_core_snippets
             WHERE ((`namespace` = 'backend/index/view/widgets' AND `name` IN ('news/title', 'news/offline_msg'))
                OR (`namespace` = 'backend/widget/labels' AND `name` = 'swag-shopware-news-widget'))
               AND `value` LIKE '%Shopware%'"
        );

        static::assertSame(0, $count);
    }
}
