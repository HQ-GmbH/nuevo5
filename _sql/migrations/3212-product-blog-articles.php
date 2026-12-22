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

use Shopware\Components\Migrations\AbstractMigration;

/**
 * Blog articles on the product page (docs/backend/blog.md):
 *
 * - Settings in the form "Blog", per shop. Switched off, so that existing shops stay as they are.
 * - Index for looking up the blog articles of a product; until now the shop only read the products of a blog article.
 */
class Migrations_Migration3212 extends AbstractMigration
{
    /**
     * Name => default value, type, options, German and English label and description
     */
    private const SETTINGS = [
        'nuevo5ProductBlogActive' => [false, 'boolean', null, ['Blogartikel auf der Artikelseite anzeigen', 'Zeigt unter dem Artikel die Blogartikel, denen er zugeordnet ist.'], ['Show blog articles on the product page', 'Shows the blog articles the product is assigned to below the product.']],
        'nuevo5ProductBlogLimit' => [3, 'number', null, ['Höchstens so viele Blogartikel', '1 bis 12.'], ['Largest number of blog articles', '1 to 12.']],
        'nuevo5ProductBlogSorting' => [
            'newest',
            'select',
            ['editable' => false, 'store' => [['newest', 'Neueste zuerst'], ['oldest', 'Älteste zuerst'], ['popular', 'Meistgelesene zuerst']]],
            ['Reihenfolge der Blogartikel', null],
            ['Order of the blog articles', null],
        ],
    ];

    public function up($modus)
    {
        $this->addSql('ALTER TABLE `s_blog_assigned_articles` ADD INDEX `nuevo5_blog_article` (`article_id`)');
        $this->addSql("SET @formId = (SELECT id FROM s_core_config_forms WHERE name = 'Blog' ORDER BY id LIMIT 1)");
        $position = 10;
        foreach (self::SETTINGS as $name => [$value, $type, $options, [$label, $description], [$englishLabel, $englishDescription]]) {
            $this->addSql(sprintf(
                <<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
SELECT @formId, %1$s, %2$s, %3$s, %4$s, %5$s, 0, %6$d, 1, %7$s
FROM DUAL WHERE @formId IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `s_core_config_elements` e WHERE e.`name` = %1$s)
SQL,
                $this->connection->quote($name),
                $this->connection->quote(serialize($value)),
                $this->connection->quote($label),
                $description !== null ? $this->connection->quote($description) : 'NULL',
                $this->connection->quote($type),
                $position++,
                $options !== null ? $this->connection->quote(serialize($options)) : 'NULL'
            ));
            $this->addSql(sprintf(
                <<<'SQL'
INSERT INTO `s_core_config_element_translations` (`element_id`, `locale_id`, `label`, `description`)
SELECT e.`id`, 2, %2$s, %3$s FROM `s_core_config_elements` e
WHERE e.`name` = %1$s AND NOT EXISTS (SELECT 1 FROM `s_core_config_element_translations` t WHERE t.`element_id` = e.`id` AND t.`locale_id` = 2)
SQL,
                $this->connection->quote($name),
                $this->connection->quote($englishLabel),
                $englishDescription !== null ? $this->connection->quote($englishDescription) : 'NULL'
            ));
        }
    }
}
