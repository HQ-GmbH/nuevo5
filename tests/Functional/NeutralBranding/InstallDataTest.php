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
 * The demo data of the test fixture (_sql/demo/latest.sql, loaded after the migrations by "make init") is part of the
 * checked database and is checked like the installed data.
 *
 * Not checked because not visible or kept on purpose: technical names (controllers, classes, config keys, the file
 * name shopware.php) and author and copyright of the default plugins (notice of origin).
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
        's_core_config_mails' => ['fromname', 'subject', 'content', 'contentHTML', 'context'],
        's_core_documents' => ['name'],
        's_core_documents_box' => ['value'],
        's_cms_static' => ['description', 'html'],
        's_cms_support' => ['name', 'text', 'text2', 'email_subject'],
        's_core_widgets' => ['label'],
        's_core_paymentmeans' => ['description', 'additionaldescription'],
        's_premium_dispatch' => ['name', 'description'],
        's_core_shops' => ['name', 'title'],
        's_core_templates' => ['name', 'description'],
        's_articles' => ['name', 'description', 'description_long', 'keywords'],
        's_articles_supplier' => ['name', 'description'],
        's_articles_translations' => ['name', 'description', 'description_long'],
        's_categories' => ['description', 'metakeywords', 'metadescription', 'cmsheadline', 'cmstext'],
        's_blog' => ['title', 'short_description', 'description'],
        's_emotion_element_value' => ['value'],
        's_core_translations' => ['objectdata'],
        's_media' => ['name', 'path'],
        's_user_addresses' => ['company'],
        's_order_billingaddress' => ['company'],
        's_order_shippingaddress' => ['company'],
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
                    if ($this->isVisible((string) $value)) {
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

    private function isVisible(string $value): bool
    {
        $visible = preg_replace(['#https?://[^\s\'"\\\\]+#', '/\bshopware\.php\b/i'], ' ', $value);
        static::assertIsString($visible);

        return preg_match('/\bShopware\b/i', $visible) === 1;
    }
}
