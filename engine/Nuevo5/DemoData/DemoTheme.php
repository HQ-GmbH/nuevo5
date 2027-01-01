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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use RuntimeException;
use Shopware\Components\Theme\Installer as ThemeInstaller;

/**
 * Theme of the demo shop: activates the theme "nuevo5" for the default shop and switches on the conversion header
 * with neutral demo texts (theme configuration in German, text blocks in English for a language shop with en_GB).
 *
 * Values the operator has already set are kept. Every value it creates is noted, so that DemoDataRemoval can tell them
 * from those of the operator; the theme of the shop stays "nuevo5" afterwards.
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

    /**
     * Beginning of the names of all settings of the conversion header
     */
    public const CONFIG_PREFIX = 'n5Usp';

    public const SNIPPET_NAMESPACE = 'themes/nuevo5/frontend/index/nuevo5_usp';

    /**
     * Text block for screen readers, the only one that is delivered with a text
     */
    public const SNIPPET_LABEL = 'UspListLabel';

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

    private DemoDataRecords $records;

    public function __construct(Connection $connection, ThemeInstaller $themeInstaller, DemoDataRecords $records)
    {
        $this->connection = $connection;
        $this->themeInstaller = $themeInstaller;
        $this->records = $records;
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
            $this->records->create(DemoDataStructure::THEME_VALUE, function () use ($elementId, $shopId, $value): int {
                $this->connection->insert('s_core_templates_config_values', ['element_id' => $elementId, 'shop_id' => $shopId, 'value' => serialize($value)]);

                return (int) $this->connection->lastInsertId();
            });
            $stats['theme settings'] = ($stats['theme settings'] ?? 0) + 1;
        }

        if ($englishShopId !== null) {
            $localeId = $this->getEnglishLocaleId();
            foreach (self::ENGLISH_SNIPPETS as $name => $value) {
                $key = ['namespace' => self::SNIPPET_NAMESPACE, 'shop' => $englishShopId, 'locale' => $localeId, 'name' => $name];
                // An empty text block that the storefront has written is replaced, one of the operator stays
                $this->connection->executeStatement(
                    "DELETE FROM s_core_snippets WHERE `namespace` = :namespace AND shopID = :shop AND localeID = :locale AND `name` = :name AND `value` = '' AND dirty = 0",
                    $key
                );
                if ($this->connection->fetchOne('SELECT 1 FROM s_core_snippets WHERE `namespace` = :namespace AND shopID = :shop AND localeID = :locale AND `name` = :name', $key) !== false) {
                    continue;
                }
                $this->records->create(DemoDataStructure::SNIPPET, function () use ($key, $value): int {
                    $this->connection->executeStatement(
                        'INSERT INTO s_core_snippets (`namespace`, shopID, localeID, `name`, `value`, created, updated, dirty) VALUES (:namespace, :shop, :locale, :name, :value, NOW(), NOW(), 0)',
                        $key + ['value' => $value]
                    );

                    return (int) $this->connection->lastInsertId();
                });
                $stats['text blocks'] = ($stats['text blocks'] ?? 0) + 1;
            }
        }

        return $stats;
    }

    /**
     * Whether the shop has the theme and a value for the conversion header, whoever entered it.
     */
    public function isInstalled(int $shopId): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM s_core_shops s
             INNER JOIN s_core_templates t ON t.id = s.template_id AND t.template = ?
             INNER JOIN s_core_templates_config_elements e ON e.template_id = t.id AND e.name IN (?)
             INNER JOIN s_core_templates_config_values v ON v.element_id = e.id AND v.shop_id = s.id
             WHERE s.id = ? LIMIT 1',
            [self::TEMPLATE, array_keys(self::CONFIG_VALUES), $shopId],
            [ParameterType::STRING, ArrayParameterType::STRING, ParameterType::INTEGER]
        ) !== false;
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
