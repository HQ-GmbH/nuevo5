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

use Migrations_Migration3182;
use Nuevo5\AdminApi\ImportExport\ImportExportSettings;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;
use Shopware\Tests\Functional\Traits\ContainerTrait;

class Migrations_Migration3182Test extends TestCase
{
    use ContainerTrait;

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../../_sql/migrations/3182-article-import-image-urls.php';
    }

    public function testSettingIsOffAndTranslated(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');
        $element = $connection->fetchAssociative(
            "SELECT e.value, e.type FROM s_core_config_elements e INNER JOIN s_core_config_forms f ON f.id = e.form_id
             WHERE f.name = 'Nuevo5ArticleImportExport' AND e.name = ?",
            [ImportExportSettings::IMAGE_URLS]
        );

        static::assertSame(['value' => serialize(false), 'type' => 'boolean'], $element);
        static::assertSame(1, (int) $connection->fetchOne(
            "SELECT COUNT(*) FROM s_core_config_element_translations t
             INNER JOIN s_core_config_elements e ON e.id = t.element_id
             INNER JOIN s_core_locales l ON l.id = t.locale_id
             WHERE e.name = ? AND l.locale = 'en_GB'",
            [ImportExportSettings::IMAGE_URLS]
        ));
    }

    public function testNameOfTheMigrationIsThatOfTheSettings(): void
    {
        static::assertSame(ImportExportSettings::IMAGE_URLS, (new ReflectionClassConstant(Migrations_Migration3182::class, 'SETTING'))->getValue());
    }
}
