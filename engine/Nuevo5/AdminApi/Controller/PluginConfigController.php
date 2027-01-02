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

namespace Nuevo5\AdminApi\Controller;

use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\AdminApi\Form\ConfigValueFormat;
use Nuevo5\AdminApi\Form\FieldValidator;
use Nuevo5\AdminApi\Form\RecordFieldChecker;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\PluginConfig\PluginConfigService;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Settings\SettingsFieldFactory;
use Nuevo5\AdminApi\Settings\SettingsStore;
use Nuevo5\Components\Config\CredentialRights;
use Nuevo5\Components\Config\SecretSetting;
use Nuevo5\PluginSdk\Extension\ExtensionRegistry;
use Shopware\Models\Shop\Locale;
use Shopware_Components_Snippet_Manager;
use Symfony\Component\HttpFoundation\Request;

/**
 * Configuration of plugins from their config.xml (step C2a, docs/BACKEND-ARCHITEKTUR.md).
 *
 * Privileges of the configuration ("config" read/update), as Shopware_Controllers_Backend_Config, which the
 * plugin manager of the Ext JS backend uses to load and save plugin forms. Changing the credentials of a plugin may need
 * another one, see CredentialRights.
 */
final class PluginConfigController
{
    private const NAME_PATTERN = '/^[A-Za-z][A-Za-z0-9_]{0,254}$/';

    /**
     * Shop whose values global elements (scope 0) use; Shopware's configuration writer accepts only this shop
     * for them (AbstractShopConfigurationLayer::writeValue).
     */
    private const GLOBAL_SHOP_ID = 1;

    /**
     * Up to this number of groups all are open
     */
    private const OPEN_GROUPS = 4;

    public function __construct(private readonly PluginConfigService $service, private readonly RecordFieldChecker $recordChecker, private readonly SettingsStore $store, private readonly CredentialRights $credentials, private readonly SettingsFieldFactory $fields, private readonly Shopware_Components_Snippet_Manager $snippets, private readonly ExtensionRegistry $extensions)
    {
    }

    /**
     * @return array{items: list<array{name: string, label: string, active: bool}>}
     */
    #[AdminRoute(path: '/plugins/configurable', methods: ['GET'], name: 'plugin_config.list', acl: 'config:read')]
    public function list(Request $request, AdminApiContext $context): array
    {
        return ['items' => $this->service->listConfigurable($this->language($context))];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugins/{name}/config', methods: ['GET'], name: 'plugin_config.read', acl: 'config:read', query: ['shopId'])]
    public function read(Request $request, AdminApiContext $context): array
    {
        $language = $this->language($context);
        $plugin = $this->plugin($request, $language);

        return $this->present($plugin, $this->shopId($request), $language, $context);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugins/{name}/config', methods: ['PUT'], name: 'plugin_config.update', acl: 'config:update', query: ['shopId'])]
    public function update(Request $request, AdminApiContext $context): array
    {
        $language = $this->language($context);
        $plugin = $this->plugin($request, $language);
        $shopId = $this->shopId($request);
        $body = JsonBody::decode($request);
        $values = $body['values'] ?? null;
        if (!\is_array($values) || array_is_list($values) && $values !== []) {
            throw ProblemException::badRequest('"values" must be an object of field names and values.');
        }

        $fields = [];
        $defaults = [];
        $elements = $this->service->elements($plugin['formId'], $language);
        foreach ($elements as $element) {
            $mapped = SecretSetting::isHidden($element['options']) ? [] : $this->fields->map($element, $language);
            $fields[$element['name']] = $mapped['field'] ?? null;
            $defaults[$element['name']] = $element['value'];
        }

        $denied = $this->credentials->denied($context, $plugin['name'], $elements);
        $effective = $this->service->effectiveValues($plugin['name'], $shopId);
        $own = array_flip($this->service->ownValueNames($plugin['formId'], $shopId));
        $errors = [];
        $write = [];
        foreach ($values as $name => $value) {
            $name = (string) $name;
            if (!\array_key_exists($name, $fields)) {
                $errors[] = ['field' => $name, 'code' => 'unknown'];
                continue;
            }
            $field = $fields[$name];
            if ($field === null) {
                $errors[] = ['field' => $name, 'code' => 'unsupported'];
                continue;
            }
            if ($field['scope'] === 'global' && $shopId !== self::GLOBAL_SHOP_ID) {
                $errors[] = ['field' => $name, 'code' => 'scope'];
                continue;
            }
            if ($field['type'] === ConfigFieldMapper::TYPE_PASSWORD && $value === SecretSetting::MASK) {
                // The answer of GET sent back: the secret stays as it is
                continue;
            }
            if (isset($denied[$name])) {
                // Never says whether a value is the stored one
                $isUnchanged = $field['type'] === ConfigFieldMapper::TYPE_PASSWORD
                    ? \in_array($value, [null, ''], true) && !isset($own[$name])
                    : $value === ConfigValueFormat::toApi($field['type'], $effective[$name] ?? null, $field);
                if (!$isUnchanged) {
                    $errors[] = ['field' => $name, 'code' => 'forbidden'];
                }
                continue;
            }
            $requiredApplies = $shopId === self::GLOBAL_SHOP_ID;
            if ($value === null) {
                // Back to the inherited value or the default of the element
                if ($requiredApplies && $field['required'] === true && $field['default'] === null) {
                    $errors[] = ['field' => $name, 'code' => 'required'];
                    continue;
                }
                $write[$name] = null;
                continue;
            }
            $stored = ConfigValueFormat::toApi($field['type'], $effective[$name] ?? null, $field);
            $field = $fields[$name] = ConfigValueFormat::keepStoredOption(['value' => $stored] + $field);
            $result = FieldValidator::validateSetting($field, $value, $requiredApplies);
            if (isset($result['error'])) {
                $errors[] = ['field' => $name, 'code' => $result['error']];
                continue;
            }
            $error = $this->recordChecker->check($field, $result['value'], $stored, $context);
            if ($error !== null) {
                $errors[] = ['field' => $name, 'code' => $error];
                continue;
            }
            $write[$name] = ConfigValueFormat::toStorage($field['type'], $result['value']);
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        if ($write !== []) {
            // A value equal to the one the shop would inherit is not stored, so that it follows later changes of that
            $stored = $this->store->values($plugin['formId'], $shopId, $this->mainShopId($shopId));
            foreach ($write as $name => $value) {
                $inherited = \array_key_exists('fallback', $stored[$name] ?? []) ? $stored[$name]['fallback'] : $defaults[$name] ?? null;
                // Compared as the client sees it: true equals an inherited 1
                $field = $fields[$name] ?? null;
                $isInherited = $field !== null && $field['type'] !== ConfigFieldMapper::TYPE_PASSWORD
                    ? ConfigValueFormat::toApi($field['type'], $value, $field) === ConfigValueFormat::toApi($field['type'], $inherited, $field)
                    : $value === $inherited;
                $write[$name] = $isInherited ? null : $value;
            }
            $this->store->save($plugin['formId'], $plugin['formName'], $shopId, $write, $plugin['name'], false);
        }

        return $this->present($plugin, $shopId, $language, $context);
    }

    /**
     * Groups with fields. A long form opens only the first group, the last one (nothing marks its end, so it may have more
     * than its heading says) and those with a required field or a value of their own.
     *
     * @param array<string, string>      $headings by name
     * @param list<array<string, mixed>> $fields
     *
     * @return list<array{name: string, label: string, help: null, collapsed: bool}>
     */
    private static function groups(array $headings, array $fields): array
    {
        $headings = array_intersect_key($headings, array_flip(array_column($fields, 'group')));
        if (\count($headings) <= self::OPEN_GROUPS) {
            return self::groupList($headings, array_fill_keys(array_keys($headings), true));
        }

        $open = [array_key_first($headings) => true, array_key_last($headings) => true];
        foreach ($fields as $field) {
            if (isset($field['group']) && ($field['required'] || !$field['inherited'])) {
                $open[$field['group']] = true;
            }
        }

        return self::groupList($headings, $open);
    }

    /**
     * @param array<string, string> $headings by name
     * @param array<string, true>   $open
     *
     * @return list<array{name: string, label: string, help: null, collapsed: bool}>
     */
    private static function groupList(array $headings, array $open): array
    {
        $groups = [];
        foreach ($headings as $name => $label) {
            $groups[] = ['name' => (string) $name, 'label' => $label, 'help' => null, 'collapsed' => !isset($open[$name])];
        }

        return $groups;
    }

    /**
     * @param array{id: int, name: string, label: string, formId: int, formName: string, description: string|null} $plugin
     *
     * @return array<string, mixed>
     */
    private function present(array $plugin, int $shopId, string $language, AdminApiContext $context): array
    {
        $values = $this->service->effectiveValues($plugin['name'], $shopId);
        $own = array_flip($this->service->ownValueNames($plugin['formId'], $shopId));

        $fields = [];
        $unsupported = [];
        $pages = $this->extensions->manifest($plugin['name'])->replacedSettings ?? [];
        $headings = [];
        $group = null;
        foreach ($this->service->elements($plugin['formId'], $language) as $element) {
            if (SecretSetting::isHidden($element['options'])) {
                continue;
            }
            $heading = ConfigFieldMapper::heading($element);
            if ($heading !== null) {
                if ($heading !== '') {
                    $group = $element['name'];
                    $headings[$group] = $heading;
                }
                continue;
            }
            $mapped = $this->fields->map($element, $language);
            if (!isset($mapped['field'])) {
                $unsupported[] = $mapped['unsupported'] + ['page' => $pages[$element['name']] ?? null];
                continue;
            }
            $field = $mapped['field'];
            $value = $values[$element['name']] ?? null;
            if ($field['type'] === ConfigFieldMapper::TYPE_PASSWORD) {
                // Stored passwords never leave the server
                $value = SecretSetting::mask($value);
                $field['isSet'] = $value === SecretSetting::MASK;
                $value = $field['isSet'] ? $value : null;
            }
            $field['value'] = ConfigValueFormat::toApi($field['type'], $value, $field);
            $field['inherited'] = !isset($own[$element['name']]);
            $field['readOnly'] = $field['scope'] === 'global' && $shopId !== self::GLOBAL_SHOP_ID;
            if (!$this->credentials->mayChange($context, $plugin['name'], $element['name'], $element['type'], $element['options'])) {
                $field['readOnly'] = $field['forbidden'] = true;
            }
            if ($group !== null) {
                $field['group'] = $group;
            }
            $fields[] = ConfigValueFormat::keepStoredOption($field);
        }

        return [
            'plugin' => ['name' => $plugin['name'], 'label' => $plugin['label'], 'description' => $plugin['description']],
            'shopId' => $shopId,
            'shops' => $this->service->shops(),
            'fields' => $fields,
            'groups' => self::groups($headings, $fields),
            'unsupported' => $unsupported,
        ];
    }

    private function mainShopId(int $shopId): ?int
    {
        foreach ($this->service->shops() as $shop) {
            if ($shop['id'] === $shopId) {
                return $shop['mainId'];
            }
        }

        return null;
    }

    /**
     * @return array{id: int, name: string, label: string, formId: int, formName: string, description: string|null}
     */
    private function plugin(Request $request, string $language): array
    {
        $name = (string) $request->attributes->get('name');
        $plugin = preg_match(self::NAME_PATTERN, $name) === 1 ? $this->service->findPlugin($name, $language) : null;
        if ($plugin === null) {
            throw ProblemException::notFound('No installed plugin with a configuration form has this name.');
        }

        return $plugin;
    }

    private function shopId(Request $request): int
    {
        $value = $request->query->get('shopId');
        if ($value === null || $value === '') {
            return self::GLOBAL_SHOP_ID;
        }
        $shopId = \is_string($value) && ctype_digit($value) ? (int) $value : 0;
        foreach ($this->service->shops() as $shop) {
            if ($shop['id'] === $shopId) {
                return $shopId;
            }
        }

        throw ProblemException::badRequest('"shopId" must be the id of a shop.');
    }

    private function language(AdminApiContext $context): string
    {
        $locale = $context->getIdentity()->locale ?? null;
        if (!$locale instanceof Locale) {
            return 'en_GB';
        }
        // For the names in the selection lists
        $this->snippets->setLocale($locale);

        return $locale->getLocale();
    }
}
