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

namespace Nuevo5\AdminApi\Performance;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Cache\TaggedCache;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\AdminApi\Form\ConfigValueFormat;
use Nuevo5\AdminApi\Form\FieldValidator;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\PluginConfig\PluginConfigService;
use Nuevo5\AdminApi\Settings\SettingsFieldFactory;
use Nuevo5\AdminApi\Settings\SettingsStore;
use Shopware\Components\CacheManager;
use Zend_Cache_Core;

/**
 * Settings of the performance page. They belong to several forms (s_core_config_forms) and are saved together: with the
 * events and the inheritance of the settings (SettingsStore), all or nothing, and only for the chosen shop.
 *
 * @phpstan-type FormInfo array{id: int, name: string, plugin: string|null, names: list<string>}
 * @phpstan-type ShopInfo array{id: int, name: string, default: bool, mainId: int|null}
 */
final class PerformanceSettings
{
    private const RULES = [PerformanceFields::HTTP_CACHE_TIMES, PerformanceFields::HTTP_CACHE_EXCEPTIONS];

    public function __construct(
        private readonly Connection $connection,
        private readonly PluginConfigService $pluginConfig,
        private readonly SettingsFieldFactory $fieldFactory,
        private readonly SettingsStore $store,
        private readonly ContentRefresh $contentRefresh,
        private readonly Zend_Cache_Core $cache,
    ) {
    }

    /**
     * @return ShopInfo|null
     */
    public function shop(int $id): ?array
    {
        foreach ($this->pluginConfig->shops() as $shop) {
            if ($shop['id'] === $id) {
                return $shop;
            }
        }

        return null;
    }

    /**
     * @param ShopInfo $shop
     *
     * @return array<string, mixed>
     */
    public function read(array $shop, string $language): array
    {
        return $this->present($this->forms(), $shop, $language);
    }

    /**
     * @param ShopInfo             $shop
     * @param array<string, mixed> $body with "changed", "values", "cacheTimes", "cacheExceptions" and "refreshPages"
     *
     * @return array<string, mixed>
     */
    public function save(array $shop, array $body, string $language): array
    {
        $forms = $this->forms();
        // Reading, comparing and writing without anyone else in between; the lock on the elements also covers shops
        // without values of their own
        $saved = $this->connection->transactional(function () use ($forms, $shop, $body, $language): bool {
            $this->connection->fetchFirstColumn('SELECT id FROM s_core_config_elements WHERE form_id IN (?) AND name IN (?) ORDER BY id FOR UPDATE', [
                array_column($forms, 'id'), PerformanceFields::names(),
            ], [ArrayParameterType::INTEGER, ArrayParameterType::STRING]);
            $current = $this->present($forms, $shop, $language);
            $write = $this->check($forms, $shop['id'], $current, ChangeGuard::check($current['changed'], $body, 'The settings were changed in the meantime.'), $language);
            foreach ($forms as $form) {
                $values = array_intersect_key($write, array_flip($form['names']));
                if ($values !== []) {
                    $this->store->save($form['id'], $form['name'], $shop['id'], $values, $form['plugin'], false);
                }
            }

            return $write !== [];
        });
        if ($saved) {
            // Again after the commit: until then another request could have cached the old values
            $tags = [CacheManager::ITEM_TAG_CONFIG];
            foreach (array_filter(array_column($forms, 'plugin')) as $plugin) {
                $tags[] = CacheManager::ITEM_TAG_PLUGIN_CONFIG . strtolower($plugin);
            }
            TaggedCache::clean($this->cache, $tags);
            if (($body['refreshPages'] ?? true) === true) {
                $this->contentRefresh->everything();
            }
        }

        return $this->present($forms, $shop, $language);
    }

    /**
     * Addresses separated by commas; without a protocol "http://" is added, as in the classic module. Null if one is
     * not a web address.
     */
    public static function proxyAddresses(string $value): ?string
    {
        $addresses = [];
        foreach (explode(',', $value) as $address) {
            $address = trim($address);
            if ($address === '') {
                continue;
            }
            if (!str_contains($address, '://')) {
                $address = 'http://' . $address;
            }
            if (preg_match('~^https?://~i', $address) !== 1 || filter_var($address, \FILTER_VALIDATE_URL) === false) {
                return null;
            }
            $addresses[] = $address;
        }

        return implode(',', $addresses);
    }

    /**
     * Forms with the settings of this page. The ids differ between shops, and some settings have no form (id 0).
     *
     * @return list<FormInfo>
     */
    private function forms(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT e.form_id, e.name, f.name AS form, p.name AS plugin
               FROM s_core_config_elements e
               LEFT JOIN s_core_config_forms f ON f.id = e.form_id
               LEFT JOIN s_core_plugins p ON p.id = f.plugin_id
              WHERE e.name IN (:names)
                AND (f.id IS NULL OR f.plugin_id IS NULL OR f.name = :httpCache)
              ORDER BY e.form_id, e.id',
            ['names' => PerformanceFields::names(), 'httpCache' => 'HttpCache'],
            ['names' => ArrayParameterType::STRING]
        );
        $forms = [];
        $seen = [];
        foreach ($rows as $row) {
            $name = (string) $row['name'];
            $id = (int) $row['form_id'];
            // Settings are read by name only; of two elements with the same name, the shop uses one
            if (isset($seen[strtolower($name)])) {
                continue;
            }
            $seen[strtolower($name)] = true;
            $forms[$id] ??= ['id' => $id, 'name' => (string) ($row['form'] ?? ''), 'plugin' => $row['plugin'] !== null ? (string) $row['plugin'] : null, 'names' => []];
            $forms[$id]['names'][] = $name;
        }

        return array_values($forms);
    }

    /**
     * @param list<FormInfo> $forms
     * @param ShopInfo       $shop
     *
     * @return array<string, mixed>
     */
    private function present(array $forms, array $shop, string $language): array
    {
        $isDefaultShop = $shop['id'] === SettingsStore::DEFAULT_SHOP_ID;
        $fields = [];
        $rules = [];
        $own = [];
        foreach ($forms as $form) {
            $names = array_flip($form['names']);
            $stored = $this->store->values($form['id'], $shop['id'], $shop['mainId']);
            $own += array_intersect_key($this->store->ownValues($form['id'], $shop['id'], []), $names);
            foreach ($this->pluginConfig->elements($form['id'], $language) as $element) {
                $name = $element['name'];
                if (!isset($names[$name])) {
                    continue;
                }
                $value = $stored[$name]['value'] ?? $element['value'];
                if (\in_array($name, self::RULES, true)) {
                    $rules[$name] = ['value' => $value, 'default' => $element['value']];
                    continue;
                }
                $created = $this->fieldFactory->create($element, PerformanceFields::describe($name, $language), $language);
                if (!isset($created['field'])) {
                    continue;
                }
                $field = $created['field'];
                $field['value'] = \array_key_exists($name, $stored) ? SettingsFieldFactory::toApi($field, $stored[$name]['value']) : $field['default'];
                $field['fallback'] = \array_key_exists('fallback', $stored[$name] ?? []) ? SettingsFieldFactory::toApi($field, $stored[$name]['fallback']) : $field['default'];
                $field['inherited'] = $stored[$name]['inherited'] ?? true;
                $field['readOnly'] = $field['scope'] === 'global' && !$isDefaultShop;
                $fields[$name] = ConfigValueFormat::keepStoredOption($field);
            }
        }
        foreach ($fields as $name => $field) {
            // A condition on a setting this shop does not have must not hide anything
            if (array_diff(array_column($field['visibleWhen'] ?? [], 'field'), array_keys($fields)) !== []) {
                unset($fields[$name]['visibleWhen']);
            }
        }
        $order = array_flip(PerformanceFields::names());
        uksort($fields, static fn (string $a, string $b): int => $order[$a] <=> $order[$b]);
        $used = array_column($fields, 'group');

        return [
            'shopId' => $shop['id'],
            'changed' => ChangeGuard::fingerprint($own),
            'groups' => array_values(array_filter(PerformanceFields::groups($language), static fn (array $group): bool => \in_array($group['name'], $used, true))),
            'fields' => array_values($fields),
            'httpCache' => \count($rules) !== \count(self::RULES) ? null : [
                'readOnly' => !$isDefaultShop,
                'cacheTimes' => HttpCacheRules::readTimes($rules[PerformanceFields::HTTP_CACHE_TIMES]['value']),
                'cacheExceptions' => HttpCacheRules::readExceptions($rules[PerformanceFields::HTTP_CACHE_EXCEPTIONS]['value']),
                'defaults' => [
                    'cacheTimes' => HttpCacheRules::readTimes($rules[PerformanceFields::HTTP_CACHE_TIMES]['default']),
                    'cacheExceptions' => HttpCacheRules::readExceptions($rules[PerformanceFields::HTTP_CACHE_EXCEPTIONS]['default']),
                ],
            ],
            'lastRuns' => $this->lastRuns($shop),
        ];
    }

    /**
     * Checked values in the format that is stored; null removes the value of the shop.
     *
     * @param list<FormInfo>       $forms
     * @param array<string, mixed> $current answer of present()
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function check(array $forms, int $shopId, array $current, array $body, string $language): array
    {
        if (array_diff(array_keys($body), ['values', 'cacheTimes', 'cacheExceptions', 'refreshPages']) !== []) {
            throw ProblemException::badRequest('Allowed are "changed", "force", "values", "cacheTimes", "cacheExceptions" and "refreshPages".');
        }
        $values = $body['values'] ?? [];
        if (!\is_array($values) || (array_is_list($values) && $values !== [])) {
            throw ProblemException::badRequest('"values" must be an object of field names and values.');
        }
        if (!\is_bool($body['refreshPages'] ?? true)) {
            throw ProblemException::badRequest('"refreshPages" must be true or false.');
        }

        /** @var array<string, array<string, mixed>> $fields */
        $fields = array_column($current['fields'], null, 'name');
        $types = $this->elementTypes($forms, $language);
        $isDefaultShop = $shopId === SettingsStore::DEFAULT_SHOP_ID;
        $errors = [];
        $write = [];
        foreach ($values as $name => $value) {
            $name = (string) $name;
            $field = $fields[$name] ?? null;
            if ($field === null || $field['readOnly'] === true) {
                $errors[] = ['field' => $name, 'code' => $field === null ? 'unknown' : 'scope'];
                continue;
            }
            // Without an own value the inherited one applies, for the default shop the default
            if ($value === null) {
                $write[$name] = null;
                continue;
            }
            $result = $this->checkValue($field, $value);
            if (isset($result['error'])) {
                $errors[] = ['field' => $name, 'code' => $result['error']];
                continue;
            }
            $checked = $result['value'];
            $write[$name] = $checked === null || ($isDefaultShop && $checked === $field['default'])
                ? null
                : SettingsFieldFactory::toStorage($field, $types[$name] ?? '', $checked);
        }

        $write += $this->checkRules($current, $body, $errors);
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return $write;
    }

    /**
     * @param array<string, mixed> $field
     *
     * @return array{error: string}|array{value: mixed}
     */
    private function checkValue(array $field, mixed $value): array
    {
        $result = FieldValidator::validateSetting($field, $value, true);
        if (isset($result['error'])) {
            return $result;
        }
        if ($field['type'] === ConfigFieldMapper::TYPE_INTERVAL && isset($field['min']) && $result['value'] < $field['min']) {
            return ['error' => 'min'];
        }
        if ($field['name'] === 'proxy') {
            $proxy = self::proxyAddresses((string) $result['value']);

            return $proxy === null ? ['error' => 'invalid'] : ['value' => $proxy];
        }

        return $result;
    }

    /**
     * @param array<string, mixed>                     $current
     * @param array<string, mixed>                     $body
     * @param list<array{field: string, code: string}> $errors
     *
     * @return array<string, string|null>
     */
    private function checkRules(array $current, array $body, array &$errors): array
    {
        $write = [];
        foreach (['cacheTimes' => PerformanceFields::HTTP_CACHE_TIMES, 'cacheExceptions' => PerformanceFields::HTTP_CACHE_EXCEPTIONS] as $key => $element) {
            if (!\array_key_exists($key, $body)) {
                continue;
            }
            if ($current['httpCache'] === null || $current['httpCache']['readOnly'] === true) {
                $errors[] = ['field' => $key, 'code' => $current['httpCache'] === null ? 'unknown' : 'scope'];
                continue;
            }
            $rules = $key === 'cacheTimes' ? HttpCacheRules::writeTimes($body[$key], $key) : HttpCacheRules::writeExceptions($body[$key], $key);
            array_push($errors, ...$rules['errors']);
            $write[$element] = $body[$key] === $current['httpCache']['defaults'][$key] ? null : $rules['value'];
        }

        return $write;
    }

    /**
     * @param list<FormInfo> $forms
     *
     * @return array<string, string>
     */
    private function elementTypes(array $forms, string $language): array
    {
        $types = [];
        foreach ($forms as $form) {
            $types += array_intersect_key(array_column($this->pluginConfig->elements($form['id'], $language), 'type', 'name'), array_flip($form['names']));
        }

        return $types;
    }

    /**
     * When the data was last calculated; null if never or unknown.
     *
     * @param ShopInfo $shop
     *
     * @return array{seo: string|null, search: string|null, sitemap: string|null}
     */
    private function lastRuns(array $shop): array
    {
        $order = array_values(array_unique([$shop['id'], $shop['mainId'] ?? SettingsStore::DEFAULT_SHOP_ID, SettingsStore::DEFAULT_SHOP_ID]));
        $rows = $this->connection->fetchAllAssociative(
            'SELECT e.name, v.shop_id, v.value
               FROM s_core_config_values v
               JOIN s_core_config_elements e ON e.id = v.element_id
              WHERE e.name IN (:names) AND v.shop_id IN (:shops)',
            ['names' => ['routerlastupdate', 'fuzzysearchlastupdate', 'sitemapLastRefresh'], 'shops' => $order],
            ['names' => ArrayParameterType::STRING, 'shops' => ArrayParameterType::INTEGER]
        );
        $found = [];
        foreach ($rows as $row) {
            $found[strtolower((string) $row['name'])][(int) $row['shop_id']] = @unserialize((string) $row['value'], ['allowed_classes' => false]);
        }
        $latest = static function (string $name) use ($found, $order): ?string {
            foreach ($order as $shopId) {
                if (isset($found[$name][$shopId])) {
                    return self::time($found[$name][$shopId]);
                }
            }

            return null;
        };

        return ['seo' => $latest('routerlastupdate'), 'search' => $latest('fuzzysearchlastupdate'), 'sitemap' => $latest('sitemaplastrefresh')];
    }

    /**
     * Unix time or text of the core; the initial value ("2000-01-01" or 0) means never.
     */
    private static function time(mixed $value): ?string
    {
        $time = is_numeric($value) ? (int) $value : (\is_string($value) ? strtotime($value) : false);

        return $time === false || $time < 978307200 ? null : date('Y-m-d H:i:s', $time);
    }
}
