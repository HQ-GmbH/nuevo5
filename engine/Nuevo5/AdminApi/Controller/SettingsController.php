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
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\AdminApi\Form\ConfigValueFormat;
use Nuevo5\AdminApi\Form\FieldCondition;
use Nuevo5\AdminApi\Form\FieldValidator;
use Nuevo5\AdminApi\Form\RecordFieldChecker;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\PluginConfig\PluginConfigService;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Settings\SettingsFieldFactory;
use Nuevo5\AdminApi\Settings\SettingsForms;
use Nuevo5\AdminApi\Settings\SettingsStore;
use Nuevo5\AdminApi\Shipping\BasketColumns;
use Nuevo5\Components\Config\CredentialRights;
use Nuevo5\Components\Config\SecretSetting;
use Shopware\Models\Shop\Locale;
use Shopware_Components_Snippet_Manager;
use Symfony\Component\HttpFoundation\Request;

/**
 * Settings of the shop (classic module "Config"): tree with search and the generic forms, one shop at a time.
 *
 * Privileges "config" read/update, as Shopware_Controllers_Backend_Config. Special logic of single settings is in
 * SettingsSaveHandler, the texts and groups are in SettingsFormExtension.
 *
 * @phpstan-import-type Form from SettingsForms
 */
final class SettingsController
{
    private const MAX_SEARCH_LENGTH = 100;

    public function __construct(
        private readonly SettingsForms $forms,
        private readonly SettingsStore $store,
        private readonly PluginConfigService $pluginConfig,
        private readonly RecordFieldChecker $recordChecker,
        private readonly Shopware_Components_Snippet_Manager $snippets,
        private readonly CredentialRights $credentials,
        private readonly BasketColumns $basketColumns,
    ) {
    }

    /**
     * @return array{data: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/settings/forms', methods: ['GET'], name: 'settings.forms', acl: 'config:read', query: ['q'])]
    public function tree(Request $request, AdminApiContext $context): array
    {
        $search = $request->query->get('q') ?? '';
        if (!\is_string($search) || mb_strlen($search) > self::MAX_SEARCH_LENGTH) {
            throw ProblemException::badRequest(sprintf('"q" must be a text of at most %d characters.', self::MAX_SEARCH_LENGTH));
        }

        return ['data' => $this->forms->tree($this->language($context), $context, $search)];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/settings/forms/{name}', methods: ['GET'], name: 'settings.read', acl: 'config:read', query: ['shopId'])]
    public function read(Request $request, AdminApiContext $context): array
    {
        $language = $this->language($context);

        return $this->present($this->form($request, $language), $this->shop($request), $language, $context);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/settings/forms/{name}', methods: ['PUT'], name: 'settings.update', acl: 'config:update', query: ['shopId'])]
    public function update(Request $request, AdminApiContext $context): array
    {
        $language = $this->language($context);
        $form = $this->form($request, $language);
        $shop = $this->shop($request);
        $current = $this->present($form, $shop, $language, $context);
        $body = ChangeGuard::check($current['changed'], JsonBody::decode($request), 'The settings were changed in the meantime.');
        $values = $body['values'] ?? null;
        if (!\is_array($values) || (array_is_list($values) && $values !== [])) {
            throw ProblemException::badRequest('"values" must be an object of field names and values.');
        }
        $refreshPages = $body['refreshPages'] ?? true;
        if (!\is_bool($refreshPages)) {
            throw ProblemException::badRequest('"refreshPages" must be true or false.');
        }

        $write = $this->check($form, $shop['id'], $current, $values, $language, $context);
        if ($write !== []) {
            $this->store->save($form['id'], $form['name'], $shop['id'], $write, $form['plugin'], $refreshPages);
        }

        return $this->present($form, $shop, $language, $context);
    }

    /**
     * Checked values in the format that is stored; null removes the value of the shop.
     *
     * @param Form                 $form
     * @param array<string, mixed> $current answer of present()
     * @param array<mixed>         $values
     *
     * @return array<string, mixed>
     */
    private function check(array $form, int $shopId, array $current, array $values, string $language, AdminApiContext $context): array
    {
        /** @var array<string, array<string, mixed>> $fields */
        $fields = array_column($current['fields'], null, 'name');
        $isDefaultShop = $shopId === SettingsStore::DEFAULT_SHOP_ID;
        $elementTypes = $this->forms->fields($form, $language)['elementTypes'];
        $fixed = array_flip([...array_column($current['locked'], 'name'), ...array_column($current['unsupported'], 'name')]);

        $errors = [];
        $write = [];
        $merged = array_map(static fn (array $field): mixed => $field['type'] === ConfigFieldMapper::TYPE_PASSWORD ? ($field['isSet'] ?? false) ?: null : $field['value'], $fields);
        foreach ($values as $name => $value) {
            $name = (string) $name;
            $field = $fields[$name] ?? null;
            if ($field === null) {
                $errors[] = ['field' => $name, 'code' => isset($fixed[$name]) ? 'unsupported' : 'unknown'];
                continue;
            }
            if (($field['forbidden'] ?? false) === true) {
                // Never says whether a value is the stored one
                $isUnchanged = $field['type'] === ConfigFieldMapper::TYPE_PASSWORD
                    ? $value === SecretSetting::MASK || (\in_array($value, [null, ''], true) && $field['inherited'] === true)
                    : $value === $field['value'];
                if (!$isUnchanged) {
                    $errors[] = ['field' => $name, 'code' => 'forbidden'];
                }
                continue;
            }
            if ($field['readOnly'] === true) {
                $errors[] = ['field' => $name, 'code' => 'scope'];
                continue;
            }
            if ($field['type'] === ConfigFieldMapper::TYPE_PASSWORD && $value === SecretSetting::MASK) {
                // The answer of GET sent back: the secret stays as it is
                continue;
            }
            // Another shop without an entry in a required field keeps the inherited value, as in the classic backend
            if ($value === null || ($value === '' && !$isDefaultShop && $field['required'] === true)) {
                if ($isDefaultShop && $field['required'] === true && \in_array($field['default'], [null, '', []], true) && $field['type'] !== ConfigFieldMapper::TYPE_PASSWORD) {
                    $errors[] = ['field' => $name, 'code' => 'required'];
                    continue;
                }
                $write[$name] = null;
                $merged[$name] = $field['fallback'];
                continue;
            }
            $result = FieldValidator::validateSetting($field, $value, $isDefaultShop);
            $checked = $result['value'] ?? null;
            $error = $result['error']
                ?? $this->textError($form['name'], $name, $checked, $language)
                ?? $this->recordChecker->check($field, $checked, $field['value'], $context);
            if ($error !== null) {
                $errors[] = ['field' => $name, 'code' => $error];
                continue;
            }
            $merged[$name] = $checked;
            // The default shop stores no value that equals the default, as in the classic backend
            $write[$name] = $checked === null || ($isDefaultShop && $checked === $field['default'])
                ? null
                : SettingsFieldFactory::toStorage($field, $elementTypes[$name] ?? '', $checked);
        }

        foreach (FieldCondition::missing(array_values($fields), $merged) as $name) {
            $related = [$name, ...array_column($fields[$name]['requiredWhen'] ?? [], 'field')];
            // Only what this request is about; required fields without a condition are checked above
            if (isset($fields[$name]['requiredWhen']) && array_intersect($related, array_map(strval(...), array_keys($values))) !== [] && !\in_array($name, array_column($errors, 'field'), true)) {
                $errors[] = ['field' => $name, 'code' => 'required'];
            }
        }
        if (\array_key_exists(BasketColumns::SETTING, $write) && \is_string($merged[BasketColumns::SETTING]) && $merged[BasketColumns::SETTING] !== '') {
            $problem = $this->basketColumns->problem($merged[BasketColumns::SETTING]);
            if ($problem !== null) {
                $errors[] = ['field' => BasketColumns::SETTING, 'code' => 'sql_' . $problem['code']] + ($problem['term'] !== null ? ['term' => $problem['term']] : []);
            }
        }
        if ($errors !== []) {
            // Like ProblemException::invalidFields(), which has no "term"
            throw new ProblemException(422, 'Unprocessable Content', 'Some values are not valid.', extensions: ['errors' => $errors]);
        }

        return $write;
    }

    private function textError(string $form, string $name, mixed $value, string $language): ?string
    {
        if (!\is_string($value) || $value === '') {
            return null;
        }
        $rules = $this->forms->rules($form, $name, $language);
        if (\is_string($rules['pattern'] ?? null) && preg_match($rules['pattern'], $value) !== 1) {
            return 'invalid';
        }

        return ($rules['format'] ?? null) === 'email' && filter_var($value, \FILTER_VALIDATE_EMAIL) === false ? 'invalid' : null;
    }

    /**
     * @param Form                                                          $form
     * @param array{id: int, name: string, default: bool, mainId: int|null} $shop
     *
     * @return array{name: string, label: string, group: array{name: string, label: string}, kind: string, plugin: string|null, intro: string|null, shopId: int, changed: string, groups: list<array<string, mixed>>, fields: list<array<string, mixed>>, locked: list<array<string, mixed>>, unsupported: list<array{name: string, label: string, reason: string}>}
     */
    private function present(array $form, array $shop, string $language, AdminApiContext $context): array
    {
        $description = $this->forms->fields($form, $language, $context);
        $stored = $this->store->values($form['id'], $shop['id'], $shop['mainId']);
        // Only forms of a plugin can have such settings
        $denied = $form['plugin'] === null ? [] : $this->credentials->denied($context, $form['plugin'], $this->pluginConfig->elements($form['id'], $language));

        $fields = [];
        $secrets = [];
        foreach ($description['fields'] as $field) {
            $name = (string) $field['name'];
            $value = \array_key_exists($name, $stored) ? $stored[$name]['value'] : null;
            if ($field['type'] === ConfigFieldMapper::TYPE_PASSWORD) {
                // Secrets never leave the server
                $secrets[] = $name;
                if (\array_key_exists($name, $stored)) {
                    $field['isSet'] = \is_scalar($value) && (string) $value !== '';
                }
                $field['value'] = ($field['isSet'] ?? false) === true ? SecretSetting::MASK : null;
                $field['fallback'] = null;
            } else {
                $field['value'] = \array_key_exists($name, $stored) ? SettingsFieldFactory::toApi($field, $value) : $field['default'];
                $field['fallback'] = \array_key_exists('fallback', $stored[$name] ?? []) ? SettingsFieldFactory::toApi($field, $stored[$name]['fallback']) : $field['default'];
            }
            $field['inherited'] = $stored[$name]['inherited'] ?? true;
            $field['readOnly'] = $field['scope'] === 'global' && $shop['id'] !== SettingsStore::DEFAULT_SHOP_ID;
            if (isset($denied[$name])) {
                $field['readOnly'] = $field['forbidden'] = true;
            }
            $fields[] = ConfigValueFormat::keepStoredOption($field);
        }
        $locked = [];
        foreach ($description['locked'] as $field) {
            $name = (string) $field['name'];
            $locked[] = [
                'name' => $name,
                'type' => $field['type'],
                'label' => $field['label'],
                'help' => $field['help'] ?? null,
                'value' => match (true) {
                    $field['type'] === ConfigFieldMapper::TYPE_PASSWORD => null,
                    \array_key_exists($name, $stored) => SettingsFieldFactory::toApi($field, $stored[$name]['value']),
                    default => $field['default'],
                },
            ];
        }

        return [
            'name' => $form['name'],
            'label' => $form['label'],
            'group' => ['name' => $form['group'], 'label' => $form['groupLabel']],
            'kind' => $form['kind'],
            'plugin' => $form['kind'] === SettingsForms::KIND_PLUGIN ? $form['plugin'] : null,
            'intro' => $description['intro'],
            'shopId' => $shop['id'],
            'changed' => ChangeGuard::fingerprint($this->store->ownValues($form['id'], $shop['id'], [...$secrets, ...array_column($locked, 'name')])),
            'groups' => $description['groups'],
            'fields' => $fields,
            'locked' => $locked,
            'unsupported' => $description['unsupported'],
        ];
    }

    /**
     * @return Form
     */
    private function form(Request $request, string $language): array
    {
        $form = $this->forms->find((string) $request->attributes->get('name'), $language);
        if ($form === null) {
            throw ProblemException::notFound('No form of the settings has this name.');
        }
        if ($form['kind'] === SettingsForms::KIND_PLUGIN) {
            throw new ProblemException(409, 'Conflict', 'This is the configuration of a plugin: use /v1/plugins/{name}/config.', extensions: ['code' => 'plugin_form', 'plugin' => $form['plugin']]);
        }

        return $form;
    }

    /**
     * @return array{id: int, name: string, default: bool, mainId: int|null}
     */
    private function shop(Request $request): array
    {
        $value = $request->query->get('shopId') ?? (string) SettingsStore::DEFAULT_SHOP_ID;
        foreach ($this->pluginConfig->shops() as $shop) {
            if (\is_string($value) && ctype_digit($value) && $shop['id'] === (int) $value) {
                return $shop;
            }
        }

        throw ProblemException::badRequest('"shopId" must be the id of a shop.');
    }

    /**
     * Also the language of the text modules in the options.
     */
    private function language(AdminApiContext $context): string
    {
        $locale = $context->getIdentity()->locale ?? null;
        if (!$locale instanceof Locale) {
            return 'en_GB';
        }
        $this->snippets->setLocale($locale);

        return $locale->getLocale();
    }
}
