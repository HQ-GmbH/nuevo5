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

namespace Nuevo5\AdminApi\PluginConfig;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\TaggedCache;
use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Shopware\Components\CacheManager;
use Shopware\Components\Plugin\Configuration\ReaderInterface;
use Shopware\Components\Plugin\Configuration\WriterInterface;
use Zend_Cache_Core;

/**
 * Configuration of installed plugins (config.xml) for the Admin API (C2a).
 *
 * Reads the form like the Ext JS backend (Shopware_Controllers_Backend_Config::getFormAction) and writes through
 * the configuration writer of Shopware, which keeps the inheritance between shops: a value equal to the inherited
 * one, or null, removes the value of the shop.
 */
class PluginConfigService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ReaderInterface $reader,
        private readonly WriterInterface $writer,
        private readonly Zend_Cache_Core $cache,
    ) {
    }

    /**
     * Installed plugins with a configuration form that has at least one element.
     *
     * @return list<array{name: string, label: string, active: bool}>
     */
    public function listConfigurable(string $language): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT p.name, p.label, p.translations, p.active
               FROM s_core_plugins p
               JOIN s_core_config_forms f ON f.plugin_id = p.id
              WHERE p.installation_date IS NOT NULL
                AND EXISTS (SELECT 1 FROM s_core_config_elements e WHERE e.form_id = f.id)'
        );
        $plugins = [];
        foreach ($rows as $row) {
            $plugins[] = [
                'name' => (string) $row['name'],
                'label' => self::pluginLabel((string) $row['label'], $row['translations'], $language),
                'active' => (int) $row['active'] === 1,
            ];
        }
        usort($plugins, static fn (array $a, array $b): int => strnatcasecmp($a['label'], $b['label']));

        return $plugins;
    }

    /**
     * @return array{id: int, name: string, label: string, formId: int, description: string|null}|null
     */
    public function findPlugin(string $name, string $language): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT p.id, p.name, p.label, p.translations, f.id AS form_id, f.description
               FROM s_core_plugins p
               JOIN s_core_config_forms f ON f.plugin_id = p.id
              WHERE p.name = ? AND p.installation_date IS NOT NULL',
            [$name]
        );
        if ($row === false) {
            return null;
        }
        $description = self::translation($row['translations'], $language, 'description') ?? (\is_string($row['description']) ? $row['description'] : null);

        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'label' => self::pluginLabel((string) $row['label'], $row['translations'], $language),
            'formId' => (int) $row['form_id'],
            'description' => ConfigFieldMapper::plainText($description),
        ];
    }

    /**
     * All shops, the default shop first, then main shops with their language shops.
     *
     * @return list<array{id: int, name: string, default: bool, mainId: int|null}>
     */
    public function shops(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT s.id, s.name, s.`default`, s.main_id
               FROM s_core_shops s
              ORDER BY s.`default` DESC, COALESCE(s.main_id, s.id), s.main_id IS NOT NULL, s.position, s.id'
        );

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'default' => (int) $row['default'] === 1,
            'mainId' => $row['main_id'] !== null ? (int) $row['main_id'] : null,
        ], $rows);
    }

    /**
     * Locale of the texts if there are none in the language of the user. The settings of the core are written in German,
     * only their English texts are translations: German users must not get those.
     */
    public static function fallbackLocale(string $language): string
    {
        return str_starts_with($language, 'de') ? 'de_DE' : 'en_GB';
    }

    /**
     * Elements of the form with label and description in the language of the user (else of fallbackLocale(), then the
     * values of the element itself), in the order of the form.
     *
     * @return list<array{name: string, type: string, label: string, description: string, required: bool, scope: int, value: mixed, options: array<string, mixed>}>
     */
    public function elements(int $formId, string $language): array
    {
        $fallback = self::fallbackLocale($language);
        $localeIds = $this->connection->fetchAllKeyValue(
            'SELECT locale, id FROM s_core_locales WHERE locale IN (:locales)',
            ['locales' => array_values(array_unique([$language, $fallback]))],
            ['locales' => ArrayParameterType::STRING]
        );
        $userLocaleId = isset($localeIds[$language]) ? (int) $localeIds[$language] : 0;
        $fallbackLocaleId = isset($localeIds[$fallback]) ? (int) $localeIds[$fallback] : 0;

        $rows = $this->connection->fetchAllAssociative(
            'SELECT e.id, e.name, e.type, e.label, e.description, e.required, e.scope, e.value, e.options,
                    tu.label AS user_label, tu.description AS user_description,
                    tf.label AS fallback_label, tf.description AS fallback_description
               FROM s_core_config_elements e
               LEFT JOIN s_core_config_element_translations tu ON tu.element_id = e.id AND tu.locale_id = :user
               LEFT JOIN s_core_config_element_translations tf ON tf.element_id = e.id AND tf.locale_id = :fallback
              WHERE e.form_id = :form
              ORDER BY e.position, e.id',
            ['user' => $userLocaleId, 'fallback' => $fallbackLocaleId, 'form' => $formId]
        );

        $elements = [];
        foreach ($rows as $row) {
            $options = self::unserialize($row['options']);
            $elements[] = [
                'name' => (string) $row['name'],
                'type' => (string) $row['type'],
                'label' => self::firstText($row['user_label'], $row['fallback_label'], $row['label']),
                'description' => self::firstText($row['user_description'], $row['fallback_description'], $row['description']),
                'required' => (int) $row['required'] === 1,
                'scope' => (int) $row['scope'],
                'value' => self::unserialize($row['value']),
                'options' => \is_array($options) ? $options : [],
            ];
        }

        return $elements;
    }

    /**
     * Values in effect for the shop, with inheritance (Shopware's configuration reader without cache).
     *
     * @return array<string, mixed>
     */
    public function effectiveValues(string $pluginName, int $shopId): array
    {
        return $this->reader->getByPluginName($pluginName, $shopId);
    }

    /**
     * Names of the elements that have a value of their own in this shop.
     *
     * @return list<string>
     */
    public function ownValueNames(int $formId, int $shopId): array
    {
        return array_map('strval', $this->connection->fetchFirstColumn(
            'SELECT e.name FROM s_core_config_values v JOIN s_core_config_elements e ON e.id = v.element_id WHERE e.form_id = ? AND v.shop_id = ?',
            [$formId, $shopId]
        ));
    }

    /**
     * Writes the values for one shop; null removes the shop's own value. Clears the cached configuration of the
     * plugin, like the Ext JS backend does when a value changes (Shopware\Components\CacheSubscriber).
     *
     * @param array<string, mixed> $values
     */
    public function write(string $pluginName, int $shopId, array $values): void
    {
        $this->connection->transactional(function () use ($pluginName, $shopId, $values): void {
            $this->writer->setByPluginName($pluginName, $values, $shopId);
        });
        TaggedCache::clean($this->cache, [CacheManager::ITEM_TAG_PLUGIN_CONFIG . strtolower($pluginName)]);
    }

    /**
     * Label of a plugin in the language of the user (s_core_plugins.translations), else its label.
     */
    public static function pluginLabel(string $label, mixed $translations, string $language): string
    {
        return self::translation($translations, $language, 'label') ?? $label;
    }

    /**
     * Translation from s_core_plugins.translations (JSON, keyed by two letters, e.g. {"de": {"label": "…"}}),
     * with "en" as fallback, like Shopware_Controllers_Backend_Config::getFormAction.
     */
    private static function translation(mixed $translations, string $language, string $key): ?string
    {
        if (!\is_string($translations) || $translations === '') {
            return null;
        }
        $data = json_decode($translations, true);
        if (!\is_array($data)) {
            return null;
        }
        foreach ([substr($language, 0, 2), 'en'] as $lang) {
            if (isset($data[$lang]) && \is_array($data[$lang]) && isset($data[$lang][$key]) && \is_string($data[$lang][$key]) && $data[$lang][$key] !== '') {
                return $data[$lang][$key];
            }
        }

        return null;
    }

    private static function firstText(mixed ...$candidates): string
    {
        foreach ($candidates as $candidate) {
            if (\is_string($candidate) && $candidate !== '') {
                return $candidate;
            }
        }

        return '';
    }

    /**
     * Values and options are stored PHP-serialized by Doctrine; objects are never restored.
     */
    private static function unserialize(mixed $serialized): mixed
    {
        if (!\is_string($serialized) || $serialized === '') {
            return null;
        }
        $value = @unserialize($serialized, ['allowed_classes' => false]);

        return $value === false && $serialized !== serialize(false) ? null : $value;
    }
}
