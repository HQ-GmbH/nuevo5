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

class Migrations_Migration3121Test extends TestCase
{
    use ContainerTrait;

    public function testRetentionSettingAndCronJobExist(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');

        $element = $connection->fetchAssociative(
            "SELECT e.value, e.type, e.scope FROM s_core_config_elements e INNER JOIN s_core_config_forms f ON f.id = e.form_id
             WHERE e.name = 'nuevo5MassEditRetentionDays' AND f.name = 'MultiEdit'"
        );
        static::assertIsArray($element);
        static::assertSame('i:90;', $element['value']);
        static::assertSame('number', $element['type']);
        static::assertSame(0, (int) $element['scope']);

        static::assertSame(1, (int) $connection->fetchOne(
            "SELECT COUNT(*) FROM s_core_config_element_translations t
             INNER JOIN s_core_config_elements e ON e.id = t.element_id
             INNER JOIN s_core_locales l ON l.id = t.locale_id
             WHERE e.name = 'nuevo5MassEditRetentionDays' AND l.locale = 'en_GB'"
        ));

        $cron = $connection->fetchAssociative("SELECT `interval`, active, disable_on_error FROM s_crontab WHERE action = 'Nuevo5MassEditCleanup'");
        static::assertIsArray($cron);
        static::assertSame(86400, (int) $cron['interval']);
        static::assertSame(1, (int) $cron['active']);
        static::assertSame(0, (int) $cron['disable_on_error']);
    }
}
