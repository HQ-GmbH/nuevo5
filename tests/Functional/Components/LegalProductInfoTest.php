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

namespace Shopware\Tests\Functional\Components;

use Doctrine\DBAL\Connection;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Legal product information (phase R2, R4, R8): configuration, attributes and snippets.
 */
class LegalProductInfoTest extends TestCase
{
    private const SWITCHES = [
        'nuevo5GuaranteeNoticeActive',
        'nuevo5GuaranteeLabelActive',
        'nuevo5GpsrActive',
    ];

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = Shopware()->Container()->get(Connection::class);
    }

    /**
     * @return Generator<string, array{string}>
     */
    public static function switchProvider(): Generator
    {
        foreach (self::SWITCHES as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('switchProvider')]
    public function testSwitchesAreOffByDefault(string $name): void
    {
        $value = $this->connection->fetchOne('SELECT `value` FROM s_core_config_elements WHERE `name` = :name', ['name' => $name]);

        static::assertSame('b:0;', $value);
    }

    public function testReviewAuthenticityNoticeIsOffByDefault(): void
    {
        $value = $this->connection->fetchOne('SELECT `value` FROM s_core_config_elements WHERE `name` = :name', ['name' => 'nuevo5ReviewAuthenticityMode']);

        static::assertSame('s:4:"none";', $value);
    }

    public function testAttributesExistInConfigurationAndSchema(): void
    {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT table_name, column_name FROM s_attribute_configuration WHERE column_name LIKE 'nuevo5\\_gpsr\\_%' OR column_name LIKE 'nuevo5\\_guarantee\\_%'"
        );
        static::assertCount(11, $rows);

        foreach ($rows as $row) {
            $columns = $this->connection->createSchemaManager()->listTableColumns($row['table_name']);
            static::assertArrayHasKey($row['column_name'], $columns, $row['table_name'] . '.' . $row['column_name']);
        }
    }

    public function testSnippetKeysMatchBetweenLanguages(): void
    {
        $file = __DIR__ . '/../../../snippets/frontend/detail/legal_info.ini';
        $sections = parse_ini_file($file, true, INI_SCANNER_RAW);

        static::assertIsArray($sections);
        static::assertSame(array_keys($sections['de_DE']), array_keys($sections['en_GB']));
        static::assertNotEmpty($sections['de_DE']);
    }

    public function testTemplatesUseOnlyDefinedSnippets(): void
    {
        $root = __DIR__ . '/../../../themes/Frontend/Bare/frontend/';
        $sections = parse_ini_file(__DIR__ . '/../../../snippets/frontend/detail/legal_info.ini', true, INI_SCANNER_RAW);
        static::assertIsArray($sections);

        $files = [
            'detail/legal_info.tpl',
            'detail/comment/authenticity.tpl',
            '_includes/guarantee_notice.tpl',
            '_includes/guarantee_label.tpl',
            'checkout/legal_info.tpl',
        ];

        foreach ($files as $file) {
            $content = file_get_contents($root . $file);
            static::assertIsString($content);
            preg_match_all('/\{s name="([A-Za-z0-9_]+)"/', $content, $matches);
            foreach ($matches[1] as $name) {
                static::assertArrayHasKey($name, $sections['de_DE'], $file . ': ' . $name);
            }
        }
    }
}
