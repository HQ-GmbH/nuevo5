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

namespace Nuevo5\AdminApi\Settings;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Enlight_Event_EventManager;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Cache\TaggedCache;
use Nuevo5\Components\Config\Secret\SettingSecrets;
use Shopware\Components\CacheManager;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Config\Element;
use Shopware\Models\Config\Value;
use Shopware\Models\Shop\Shop;
use Zend_Cache_Core;

/**
 * Values of the settings (s_core_config_values): reading with the inheritance of Shopware_Components_Config, saving
 * with the models, events and special logic of the classic module (Shopware_Controllers_Backend_Config::saveElement).
 */
class SettingsStore
{
    /**
     * Shop whose values apply to all shops without a value of their own
     */
    public const DEFAULT_SHOP_ID = 1;

    /**
     * @param iterable<SettingsSaveHandler> $handlers
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly Enlight_Event_EventManager $events,
        private readonly Zend_Cache_Core $cache,
        private readonly ContentRefresh $contentRefresh,
        private readonly iterable $handlers,
        private readonly SettingSecrets $secrets,
    ) {
    }

    /**
     * Stored values that apply to a shop: its own, else those of its main shop, else those of the default shop.
     * Elements without any value are missing, their default applies. "fallback" is the value that applies without an own
     * one; it is missing if that is the default of the element.
     *
     * @return array<string, array{value: mixed, inherited: bool, fallback?: mixed}> by name of the element
     */
    public function values(int $formId, int $shopId, ?int $mainShopId): array
    {
        $order = array_values(array_unique([$shopId, $mainShopId ?? self::DEFAULT_SHOP_ID, self::DEFAULT_SHOP_ID]));
        $rows = $this->connection->fetchAllAssociative(
            'SELECT e.id, e.name, v.shop_id, v.value
               FROM s_core_config_values v
               JOIN s_core_config_elements e ON e.id = v.element_id
              WHERE e.form_id = :form AND v.shop_id IN (:shops)',
            ['form' => $formId, 'shops' => $order],
            ['shops' => ArrayParameterType::INTEGER]
        );
        $found = [];
        foreach ($rows as $row) {
            $found[(string) $row['name']][(int) $row['shop_id']] = $this->secrets->openSerialized((int) $row['id'], (string) $row['value']);
        }
        $values = [];
        foreach ($found as $name => $byShop) {
            $applying = [];
            foreach ($order as $candidate) {
                if (isset($byShop[$candidate])) {
                    $applying[$candidate] = @unserialize($byShop[$candidate], ['allowed_classes' => false]);
                }
            }
            $values[$name] = ['value' => reset($applying), 'inherited' => !\array_key_exists($shopId, $applying)];
            unset($applying[$shopId]);
            if ($applying !== []) {
                $values[$name]['fallback'] = reset($applying);
            }
        }

        return $values;
    }

    /**
     * Own values of a shop as they are stored, to notice changes of other users.
     *
     * @param list<string> $except names of elements that change on their own, and of secrets
     *
     * @return array<string, string> serialized, by name of the element
     */
    public function ownValues(int $formId, int $shopId, array $except): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT e.name, v.value FROM s_core_config_values v JOIN s_core_config_elements e ON e.id = v.element_id WHERE e.form_id = ? AND v.shop_id = ? ORDER BY e.name',
            [$formId, $shopId]
        );
        $values = [];
        foreach ($rows as $row) {
            if (!\in_array((string) $row['name'], $except, true)) {
                $values[(string) $row['name']] = (string) $row['value'];
            }
        }

        return $values;
    }

    /**
     * Saves values of one shop; null removes the value of the shop. Values of other shops stay as they are.
     *
     * @param array<string, mixed> $values       by name of the element, in the format that is stored
     * @param string|null          $plugin       plugin the form belongs to
     * @param bool                 $refreshPages clears the HTTP cache, so that visitors see the change at once
     */
    public function save(int $formId, string $form, int $shopId, array $values, ?string $plugin, bool $refreshPages): void
    {
        $this->connection->transactional(function () use ($formId, $form, $shopId, $values): void {
            foreach ($values as $name => $value) {
                $this->saveElement($formId, $form, (string) $name, $shopId, $value);
            }
        });

        $tags = [CacheManager::ITEM_TAG_CONFIG];
        if ($plugin !== null) {
            $tags[] = CacheManager::ITEM_TAG_PLUGIN_CONFIG . strtolower($plugin);
        }
        TaggedCache::clean($this->cache, $tags);
        if ($refreshPages) {
            $this->contentRefresh->everything();
        }
    }

    /**
     * Both events get the models of all shops, as in the classic module: a plugin may change or remove any of them.
     */
    private function saveElement(int $formId, string $form, string $name, int $shopId, mixed $value): void
    {
        $element = $this->models->getRepository(Element::class)->findOneBy(['formId' => $formId, 'name' => $name]);
        $shop = $this->models->find(Shop::class, $shopId);
        if (!$element instanceof Element || !$shop instanceof Shop) {
            return;
        }
        if ($value !== null) {
            foreach ($this->handlers as $handler) {
                if ($handler->supports($form, $name)) {
                    $value = $handler->prepare($name, $value);
                    $handler->save($name, $shopId, $value);
                }
            }
        }

        $stored = $this->models->getRepository(Value::class)->findBy(['element' => $element]);
        $values = [];
        foreach ($stored as $model) {
            if ($model->getShop() !== null) {
                $values[$model->getShop()->getId()] = $model;
            }
        }
        unset($values[$shopId]);
        if ($value !== null) {
            $new = new Value();
            $new->setElement($element);
            $new->setShop($shop);
            $new->setValue($value);
            $values[$shopId] = $new;
        }

        $filtered = $this->events->filter('Shopware_Controllers_Backend_Config_Before_Save_Config_Element', $values, ['subject' => $this, 'element' => $element]);
        $values = array_filter(\is_array($filtered) ? $filtered : $values, static fn (mixed $model): bool => $model instanceof Value);

        // The new value has the same unique key as the old one, therefore the old one is removed first
        foreach ($stored as $model) {
            if ($model->getShop() !== null && !\in_array($model, $values, true)) {
                $this->models->remove($model);
            }
        }
        $this->models->flush();
        foreach ($values as $model) {
            $this->models->persist($model);
        }
        $element->setValues(new ArrayCollection($values));
        $this->models->flush();

        $this->events->notify('Shopware_Controllers_Backend_Config_After_Save_Config_Element', ['subject' => $this, 'element' => $element]);
    }
}
