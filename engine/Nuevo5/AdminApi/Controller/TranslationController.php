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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\AdminApi\Form\FieldValidator;
use Nuevo5\AdminApi\Form\RecordFieldChecker;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Nuevo5\AdminApi\Translation\TranslationStore;
use Nuevo5\AdminApi\Translation\TranslationType;
use Nuevo5\AdminApi\Translation\TranslationTypeRegistry;
use Symfony\Component\HttpFoundation\Request;

/**
 * Translations of a record per shop, for all registered types (docs/admin-api/shared-records.md). The rights depend on
 * the type in the path, so the routes require a signed-in user and the controller checks the right of the type before
 * it reads anything. The default shop has the original and no translation.
 */
final class TranslationController
{
    private const RECORD = ['type' => '[a-z][a-z0-9-]{0,99}', 'id' => '[1-9][0-9]{0,9}'];

    private const RECORD_AND_SHOP = self::RECORD + ['shopId' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly TranslationTypeRegistry $types,
        private readonly TranslationStore $store,
        private readonly AttributeForm $attributeForm,
        private readonly RecordFieldChecker $recordChecker,
    ) {
    }

    /**
     * Fields that can be translated and the shops.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/translations/{type}/{id}', methods: ['GET'], name: 'translations.overview', acl: AdminRoute::ACL_AUTHENTICATED, requirements: self::RECORD)]
    public function overview(Request $request, AdminApiContext $context): array
    {
        $type = $this->type($request);
        RegisteredRights::assert($context, $type->readRights());
        [$id, $original] = $this->record($type, $request);
        $translated = $this->store->translatedShops($type, $id);

        return [
            'type' => $type->name(),
            'id' => $id,
            'label' => $original['label'],
            'canSave' => RegisteredRights::isAllowed($context, $type->saveRights()),
            'fields' => array_values(array_map(static fn (array $field): array => array_diff_key($field, ['key' => true]), $this->fields($type, $id))),
            'attributes' => $this->attributes($type, $context),
            'shops' => array_map(static fn (array $shop): array => $shop + ['translated' => \in_array($shop['id'], $translated, true)], $this->shops()),
        ];
    }

    /**
     * Translation for one shop, each field with the original and the value of the fallback shop.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/translations/{type}/{id}/{shopId}', methods: ['GET'], name: 'translations.get', acl: AdminRoute::ACL_AUTHENTICATED, requirements: self::RECORD_AND_SHOP)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        $type = $this->type($request);
        RegisteredRights::assert($context, $type->readRights());
        [$id, $original] = $this->record($type, $request);

        return $this->load($type, $id, $original, $this->shop($request), $context);
    }

    /**
     * Changes the translation for one shop: "values" and "attributes". Fields that are not sent stay; null or ""
     * removes the translation of a field. "changed" of the last read is required, "force" saves in spite of a change.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/translations/{type}/{id}/{shopId}', methods: ['PUT'], name: 'translations.update', acl: AdminRoute::ACL_AUTHENTICATED, requirements: self::RECORD_AND_SHOP)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $type = $this->type($request);
        RegisteredRights::assert($context, $type->saveRights());
        [$id, $original] = $this->record($type, $request);
        $shop = $this->shop($request);

        $guard = JsonBody::decode($request);
        // Checks the two properties; the comparison follows with the row locked
        $body = ChangeGuard::check(null, $guard);
        $errors = [];
        foreach (array_keys($body) as $name) {
            if ($name !== 'values' && $name !== 'attributes') {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        $stored = $this->store->read($type, $id, $shop['id']);
        $values = $this->check($body['values'] ?? null, $this->fields($type, $id), $stored['values'], 'values', $context);
        $attributes = $this->check($body['attributes'] ?? null, $this->attributeFields($type, $context), $stored['attributes'], 'attributes', $context);
        array_push($errors, ...$values['errors'], ...$attributes['errors']);
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        if ($values['values'] !== [] || $attributes['values'] !== []) {
            $this->store->save($type, $id, $shop['id'], $values['values'], $attributes['values'], static function (?string $changed) use ($guard): void {
                ChangeGuard::check($changed, $guard);
            });
            $type->saved($id, $shop['id']);
        }

        return $this->load($type, $id, $original, $shop, $context);
    }

    /**
     * @param array{label: string, values: array<string, mixed>}                                                                                 $original
     * @param array{id: int, name: string, locale: string|null, mainId: int|null, fallbackId: int|null, fallbackName: string|null, active: bool} $shop
     *
     * @return array<string, mixed>
     */
    private function load(TranslationType $type, int $id, array $original, array $shop, AdminApiContext $context): array
    {
        $stored = $this->store->read($type, $id, $shop['id']);
        $fallback = $shop['fallbackId'] !== null ? $this->store->read($type, $id, $shop['fallbackId']) : ['values' => [], 'attributes' => []];

        $values = [];
        foreach ($this->fields($type, $id) as $name => $field) {
            $values[$name] = [
                'original' => self::value($field, $original['values'][$name] ?? null),
                'fallback' => self::value($field, $fallback['values'][$field['key']] ?? null),
                'value' => self::value($field, $stored['values'][$field['key']] ?? null),
            ];
        }

        $attributes = [];
        $fields = $this->attributeFields($type, $context);
        $table = $type->attributeTable();
        $originals = $table !== null && $fields !== [] ? $this->attributeForm->values($table, $id, array_values($fields)) : [];
        foreach ($fields as $name => $field) {
            $key = TranslationStore::ATTRIBUTE_PREFIX . $name;
            $attributes[$name] = [
                'original' => $originals[$name] ?? null,
                'fallback' => self::value($field, $fallback['attributes'][$key] ?? null),
                'value' => self::value($field, $stored['attributes'][$key] ?? null),
            ];
        }

        return [
            'changed' => TranslationStore::changed($stored),
            'shopId' => $shop['id'],
            // Objects also without fields
            'values' => (object) $values,
            'attributes' => (object) $attributes,
            'canSave' => RegisteredRights::isAllowed($context, $type->saveRights()),
        ];
    }

    /**
     * Checks "values" or "attributes" and returns the values to store by key ("values") or column ("attributes").
     *
     * @param array<string, array<string, mixed>> $fields by name
     * @param array<array-key, mixed>             $stored by stored key
     *
     * @return array{values: array<string, mixed>, errors: list<array{field: string, code: string}>}
     */
    private function check(mixed $input, array $fields, array $stored, string $part, AdminApiContext $context): array
    {
        if ($input === null) {
            return ['values' => [], 'errors' => []];
        }
        if (!\is_array($input) || ($input !== [] && array_is_list($input))) {
            return ['values' => [], 'errors' => [['field' => $part, 'code' => 'type']]];
        }
        $values = [];
        $errors = [];
        foreach ($input as $name => $value) {
            $field = $fields[$name] ?? null;
            if ($field === null) {
                $errors[] = ['field' => $part . '.' . $name, 'code' => 'unknown'];
                continue;
            }
            if (($field['readOnly'] ?? false) === true) {
                $errors[] = ['field' => $part . '.' . $name, 'code' => 'readOnly'];
                continue;
            }
            $key = $part === 'values' ? (string) $field['key'] : (string) $name;
            if ($value === null || $value === [] || (\is_string($value) && trim($value) === '')) {
                $values[$key] = null;
                continue;
            }
            if (!TranslationStore::isStorable($value)) {
                $errors[] = ['field' => $part . '.' . $name, 'code' => 'characters'];
                continue;
            }
            // An empty translation means "as the original", so a required field is not required here
            $result = FieldValidator::validate($field, $value, false);
            $current = self::value($field, $stored[$part === 'values' ? $key : TranslationStore::ATTRIBUTE_PREFIX . $name] ?? null);
            $new = $result['value'] ?? null;
            $error = $result['error'] ?? $this->recordChecker->check($field, $new, $current, $context);
            if ($error !== null) {
                $errors[] = ['field' => $part . '.' . $name, 'code' => $error === 'length' ? 'too_long' : $error];
                continue;
            }
            $values[$key] = self::toStorage($field, $new);
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /**
     * Stored value or original in the form of the API; null for an empty one.
     *
     * @param array<string, mixed> $field
     */
    private static function value(array $field, mixed $stored): mixed
    {
        if ($stored === null || $stored === '' || $stored === []) {
            return null;
        }
        $value = AttributeForm::fromDatabase((string) $field['type'], $stored, $field);

        return $value === '' || $value === [] ? null : $value;
    }

    /**
     * Numbers and yes/no as such, records as text ("17" or "|17|21|"), as the Ext JS backend stores them.
     *
     * @param array<string, mixed> $field
     */
    private static function toStorage(array $field, mixed $value): mixed
    {
        if ($field['type'] === ConfigFieldMapper::TYPE_MEDIA || $field['type'] === ConfigFieldMapper::TYPE_ENTITY) {
            $text = AttributeForm::toDatabase($value);

            return \is_scalar($text) ? (string) $text : null;
        }

        return $value;
    }

    private function type(Request $request): TranslationType
    {
        return $this->types->get((string) $request->attributes->get('type')) ?? throw ProblemException::notFound('Unknown type of translation.');
    }

    /**
     * @return array{0: int, 1: array{label: string, values: array<string, mixed>}}
     */
    private function record(TranslationType $type, Request $request): array
    {
        $id = (int) $request->attributes->get('id');

        return [$id, $type->original($id) ?? throw ProblemException::notFound('Unknown record.')];
    }

    /**
     * @return array<string, array<string, mixed>> by name, with the stored key as "key"
     */
    private function fields(TranslationType $type, int $id): array
    {
        $fields = [];
        foreach ($type->fields($id) as $field) {
            $fields[$field->name] = $field->toArray() + ['key' => $field->key];
        }

        return $fields;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function attributes(TranslationType $type, AdminApiContext $context): array
    {
        return array_values($this->attributeFields($type, $context));
    }

    /**
     * Free text fields marked as translatable.
     *
     * @return array<string, array<string, mixed>> by name
     */
    private function attributeFields(TranslationType $type, AdminApiContext $context): array
    {
        $table = $type->attributeTable();
        $fields = [];
        foreach ($table !== null ? $this->attributeForm->describe($table, $context->getIdentity()->locale ?? null)['fields'] : [] as $field) {
            if (($field['translatable'] ?? false) === true) {
                $fields[(string) $field['name']] = $field + ['maxLength' => null];
            }
        }

        return $fields;
    }

    /**
     * @return array{id: int, name: string, locale: string|null, mainId: int|null, fallbackId: int|null, fallbackName: string|null, active: bool}
     */
    private function shop(Request $request): array
    {
        $shopId = (int) $request->attributes->get('shopId');
        foreach ($this->shops() as $shop) {
            if ($shop['id'] === $shopId) {
                return $shop;
            }
        }

        throw ProblemException::notFound('Unknown shop, or the default shop, which has the original.');
    }

    /**
     * Shops that can have a translation (all except the default shop), main shops first, each followed by its
     * language shops.
     *
     * @return list<array{id: int, name: string, locale: string|null, mainId: int|null, fallbackId: int|null, fallbackName: string|null, active: bool}>
     */
    private function shops(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT s.id, s.name, s.main_id, s.fallback_id, s.active, l.locale, f.name AS fallback_name
             FROM s_core_shops s
             LEFT JOIN s_core_locales l ON l.id = s.locale_id
             LEFT JOIN s_core_shops f ON f.id = s.fallback_id
             WHERE s.`default` = 0
             ORDER BY COALESCE(s.main_id, s.id), s.main_id IS NOT NULL, s.position, s.id'
        );

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'locale' => \is_string($row['locale']) ? $row['locale'] : null,
            'mainId' => $row['main_id'] !== null ? (int) $row['main_id'] : null,
            'fallbackId' => $row['fallback_id'] !== null ? (int) $row['fallback_id'] : null,
            'fallbackName' => \is_string($row['fallback_name']) ? $row['fallback_name'] : null,
            'active' => (int) $row['active'] === 1,
        ], $rows);
    }
}
