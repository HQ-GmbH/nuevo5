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

namespace Shopware\Tests\Functional\NeutralBranding;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;

/**
 * The installed data (installation data plus all migrations) shows no "Shopware" in texts that users see: menu,
 * settings, plugin names, mail templates, documents, shop pages, payment and shipping methods, snippets. The raw
 * installation data (_sql/install/latest.sql) still contains upstream values that migrations 3000 to 3013 replace
 * during the installation; this test checks the result.
 *
 * Not checked because not visible or kept on purpose: technical names (controllers, classes, config keys, the file
 * name shopware.php), author and copyright of the default plugins (notice of origin), the sample data of the mail
 * templates (context) and the demo data of the test fixture (_sql/demo/latest.sql, loaded after the migrations by
 * "make init"; the neutral demo data of the project is installed by nuevo5:demodata:install).
 */
class InstallDataTest extends TestCase
{
    use ContainerTrait;

    /**
     * Table => visible text columns.
     */
    private const VISIBLE_COLUMNS = [
        's_core_menu' => ['name'],
        's_core_config_forms' => ['label', 'description'],
        's_core_config_form_translations' => ['label', 'description'],
        's_core_config_elements' => ['label', 'description'],
        's_core_config_element_translations' => ['label', 'description'],
        's_core_plugins' => ['label', 'description'],
        's_core_config_mails' => ['fromname', 'subject', 'content', 'contentHTML'],
        's_core_documents' => ['name'],
        's_core_documents_box' => ['value'],
        's_cms_static' => ['description', 'html'],
        's_cms_support' => ['name', 'text', 'text2', 'email_subject'],
        's_core_widgets' => ['label'],
        's_core_paymentmeans' => ['description', 'additionaldescription'],
        's_premium_dispatch' => ['name', 'description'],
        's_core_shops' => ['name', 'title'],
        's_core_templates' => ['name', 'description'],
    ];

    /**
     * Snippets that keep "Shopware" on purpose: namespace => [name => reason].
     */
    private const SNIPPETS_KEPT = [
        'backend/index/controller/main' => [
            'about/footer' => 'copyright notice of shopware AG in the "About" dialog (notice of origin, required by licence)',
        ],
        'themes/bare/backend/config' => ['author' => 'author of the theme Bare (origin of the theme)'],
        'themes/responsive/backend/config' => ['author' => 'author of the theme Responsive (origin of the theme)'],
    ];

    public function testInstalledTextsShowNoShopware(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);
        $found = [];

        foreach (self::VISIBLE_COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                $values = $connection->fetchFirstColumn(sprintf(
                    "SELECT `%s` FROM `%s` WHERE `%s` LIKE '%%shopware%%'",
                    $column,
                    $table,
                    $column
                ));
                foreach ($values as $value) {
                    if ($this->isVisible((string) $value) && !$this->isDemoFixtureValue((string) $value)) {
                        $found[] = sprintf('%s.%s: %s', $table, $column, mb_substr((string) $value, 0, 80));
                    }
                }
            }
        }

        $snippets = $connection->fetchAllAssociative(
            "SELECT `namespace`, `name`, `value` FROM s_core_snippets WHERE `value` LIKE '%shopware%' AND (dirty = 0 OR dirty IS NULL)"
        );
        foreach ($snippets as $snippet) {
            if (isset(self::SNIPPETS_KEPT[$snippet['namespace']][$snippet['name']]) || !$this->isVisible((string) $snippet['value'])) {
                continue;
            }
            $found[] = sprintf('s_core_snippets %s %s', $snippet['namespace'], $snippet['name']);
        }

        static::assertSame([], array_values(array_unique($found)), 'Visible "Shopware" in the installed data. Replace it by a migration or add it with a reason.');
    }

    /**
     * Values loaded from the demo data of the test fixture: their first line occurs unchanged in the dump.
     */
    private function isDemoFixtureValue(string $value): bool
    {
        $file = __DIR__ . '/../../../_sql/demo/latest.sql';
        if (!is_file($file)) {
            return false;
        }
        $fixture = file_get_contents($file);
        static::assertIsString($fixture);
        $start = mb_substr(trim((string) strtok($value, "\r\n")), 0, 60);

        return $start !== '' && strpos($fixture, $start) !== false;
    }

    private function isVisible(string $value): bool
    {
        $visible = preg_replace(['#https?://[^\s\'"\\\\]+#', '/\bshopware\.php\b/i'], ' ', $value);
        static::assertIsString($visible);

        return preg_match('/\bShopware\b/i', $visible) === 1;
    }
}
