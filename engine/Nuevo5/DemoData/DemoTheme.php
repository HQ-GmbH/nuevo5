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

namespace Nuevo5\DemoData;

use Doctrine\DBAL\Connection;
use RuntimeException;
use Shopware\Components\Theme\Installer as ThemeInstaller;

/**
 * Theme of the demo shop: activates the theme "nuevo5" for the default shop and switches on the conversion header
 * with neutral demo texts (theme configuration in German, text blocks in English for a language shop with en_GB).
 *
 * Values the operator has already set are kept. remove() removes only values that still equal the demo values; the
 * theme of the shop stays "nuevo5".
 */
class DemoTheme
{
    public const TEMPLATE = 'Nuevo5';

    /**
     * Theme configuration of the demo shop (element name => value).
     */
    public const CONFIG_VALUES = [
        'n5UspActive' => true,
        'n5Usp1Text' => 'Versand in 1–3 Werktagen',
        'n5Usp1Icon' => 'icon--truck',
        'n5Usp2Text' => 'Sichere Zahlung',
        'n5Usp2Icon' => 'icon--lock',
        'n5Usp3Text' => 'Persönliche Beratung',
        'n5Usp3Icon' => 'icon--service',
    ];

    public const SNIPPET_NAMESPACE = 'themes/nuevo5/frontend/index/nuevo5_usp';

    /**
     * English texts of the conversion header (text blocks of the language shop with locale en_GB).
     */
    public const ENGLISH_SNIPPETS = [
        'UspText1' => 'Shipping in 1–3 working days',
        'UspText2' => 'Secure payment',
        'UspText3' => 'Personal advice',
    ];

    private Connection $connection;

    private ThemeInstaller $themeInstaller;

    public function __construct(Connection $connection, ThemeInstaller $themeInstaller)
    {
        $this->connection = $connection;
        $this->themeInstaller = $themeInstaller;
    }

    /**
     * @return array<string, int> number of changed records per type
     */
    public function install(int $shopId, ?int $englishShopId): array
    {
        $stats = [];
        $templateId = $this->getTemplateId();

        $changed = $this->connection->executeStatement(
            'UPDATE s_core_shops SET template_id = :templateId WHERE id = :shopId AND (template_id IS NULL OR template_id <> :templateId)',
            ['templateId' => $templateId, 'shopId' => $shopId]
        );
        if ($changed > 0) {
            $stats['theme'] = (int) $changed;
        }

        foreach (self::CONFIG_VALUES as $name => $value) {
            $elementId = $this->getElementId($templateId, $name);
            $exists = $this->connection->fetchOne(
                'SELECT 1 FROM s_core_templates_config_values WHERE element_id = :elementId AND shop_id = :shopId',
                ['elementId' => $elementId, 'shopId' => $shopId]
            );
            if ($exists !== false) {
                continue;
            }
            $this->connection->insert('s_core_templates_config_values', [
                'element_id' => $elementId,
                'shop_id' => $shopId,
                'value' => serialize($value),
            ]);
            $stats['theme settings'] = ($stats['theme settings'] ?? 0) + 1;
        }

        if ($englishShopId !== null) {
            $localeId = $this->getEnglishLocaleId();
            foreach (self::ENGLISH_SNIPPETS as $name => $value) {
                // An empty text block (written by the storefront) is filled, an own text is kept.
                $changed = $this->connection->executeStatement(
                    'INSERT INTO s_core_snippets (`namespace`, shopID, localeID, `name`, `value`, created, updated, dirty)
                     VALUES (:namespace, :shopId, :localeId, :name, :value, NOW(), NOW(), 0)
                     ON DUPLICATE KEY UPDATE `value` = IF(`value` = \'\', VALUES(`value`), `value`)',
                    ['namespace' => self::SNIPPET_NAMESPACE, 'shopId' => $englishShopId, 'localeId' => $localeId, 'name' => $name, 'value' => $value]
                );
                if ($changed > 0) {
                    $stats['text blocks'] = ($stats['text blocks'] ?? 0) + 1;
                }
            }
        }

        return $stats;
    }

    /**
     * Removes the demo values of the conversion header that were not changed since. The theme stays active.
     *
     * @return array<string, int> number of removed records per type
     */
    public function remove(): array
    {
        $stats = [];
        $templateId = $this->connection->fetchOne('SELECT id FROM s_core_templates WHERE template = ?', [self::TEMPLATE]);
        if ($templateId !== false) {
            foreach (self::CONFIG_VALUES as $name => $value) {
                $removed = $this->connection->executeStatement(
                    'DELETE v FROM s_core_templates_config_values v
                     INNER JOIN s_core_templates_config_elements e ON e.id = v.element_id
                     WHERE e.template_id = :templateId AND e.name = :name AND v.value = :value',
                    ['templateId' => (int) $templateId, 'name' => $name, 'value' => serialize($value)]
                );
                if ($removed > 0) {
                    $stats['theme settings'] = ($stats['theme settings'] ?? 0) + $removed;
                }
            }
        }

        foreach (self::ENGLISH_SNIPPETS as $name => $value) {
            $removed = $this->connection->executeStatement(
                'DELETE FROM s_core_snippets WHERE `namespace` = :namespace AND `name` = :name AND `value` = :value',
                ['namespace' => self::SNIPPET_NAMESPACE, 'name' => $name, 'value' => $value]
            );
            if ($removed > 0) {
                $stats['text blocks'] = ($stats['text blocks'] ?? 0) + $removed;
            }
        }

        return $stats;
    }

    /**
     * Id of the theme "nuevo5"; registers the themes first if the theme or its configuration is missing.
     */
    private function getTemplateId(): int
    {
        $templateId = $this->fetchTemplateId();
        if ($templateId === null || $this->fetchElementId($templateId, 'n5UspActive') === null) {
            $this->themeInstaller->synchronize();
            $templateId = $this->fetchTemplateId();
        }
        if ($templateId === null) {
            throw new RuntimeException(sprintf('Theme "%s" not found in themes/Frontend.', self::TEMPLATE));
        }

        return $templateId;
    }

    private function fetchTemplateId(): ?int
    {
        $id = $this->connection->fetchOne('SELECT id FROM s_core_templates WHERE template = ?', [self::TEMPLATE]);

        return $id === false ? null : (int) $id;
    }

    private function getElementId(int $templateId, string $name): int
    {
        $id = $this->fetchElementId($templateId, $name);
        if ($id === null) {
            throw new RuntimeException(sprintf('Theme setting "%s" of the theme "%s" not found.', $name, self::TEMPLATE));
        }

        return $id;
    }

    private function fetchElementId(int $templateId, string $name): ?int
    {
        $id = $this->connection->fetchOne(
            'SELECT id FROM s_core_templates_config_elements WHERE template_id = :templateId AND name = :name',
            ['templateId' => $templateId, 'name' => $name]
        );

        return $id === false ? null : (int) $id;
    }

    private function getEnglishLocaleId(): int
    {
        $id = $this->connection->fetchOne('SELECT id FROM s_core_locales WHERE locale = ?', ['en_GB']);
        if ($id === false) {
            throw new RuntimeException('Locale en_GB not found.');
        }

        return (int) $id;
    }
}
