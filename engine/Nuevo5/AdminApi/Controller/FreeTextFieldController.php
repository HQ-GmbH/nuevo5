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

use Enlight_Config;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\FreeText\FieldInput;
use Nuevo5\AdminApi\FreeText\FieldManager;
use Nuevo5\AdminApi\FreeText\FieldTables;
use Nuevo5\AdminApi\FreeText\FieldTexts;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Bundle\AttributeBundle\Service\TypeMappingInterface;
use Shopware\Models\Media\Media;
use Shopware\Models\Shop\Locale;
use Shopware_Components_Config;
use Shopware_Components_Snippet_Manager;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Management of the free text fields (docs/admin-api/attributes.md): which fields a table has and what they look like in
 * the forms. The values of the fields belong to the records, see AttributeController.
 */
final class FreeTextFieldController
{
    private const FIELD = ['name' => '[A-Za-z_][A-Za-z0-9_]{0,63}'];

    public function __construct(
        private readonly FieldTables $tables,
        private readonly FieldManager $fields,
        private readonly FieldTexts $texts,
        private readonly TypeMappingInterface $typeMapping,
        private readonly EntityTypeRegistry $entityTypes,
        private readonly Shopware_Components_Snippet_Manager $snippets,
        private readonly Shopware_Components_Config $config,
        private readonly AttributeForm $attributeForm,
    ) {
    }

    /**
     * @return array{tables: list<array{name: string, label: string, group: string, ownFields: int, visibleFields: int, sharedWith: list<string>}>}
     */
    #[AdminRoute(path: '/attribute-tables', methods: ['GET'], name: 'attributes.tables', acl: 'attributes:read')]
    public function tables(Request $request, AdminApiContext $context): array
    {
        $counts = $this->fields->counts();
        $tables = [];
        foreach ($this->tables->all() as $name => $group) {
            $tables[] = [
                'name' => $name,
                'label' => $this->label('table/' . $name, $name, $context),
                'group' => $group,
                'ownFields' => $counts[$name]['own'] ?? 0,
                'visibleFields' => $counts[$name]['visible'] ?? 0,
                'sharedWith' => $this->tables->sharedWith($name),
            ];
        }

        return ['tables' => $tables];
    }

    /**
     * Choices of the form.
     *
     * @return array{types: list<array{name: string, allowsDefault: bool}>, entities: list<array{name: string, label: string, type: string|null}>, locales: list<array{id: int, locale: string, label: string}>, reservedNames: list<string>}
     */
    #[AdminRoute(path: '/attribute-options', methods: ['GET'], name: 'attributes.options', acl: 'attributes:read')]
    public function options(Request $request, AdminApiContext $context): array
    {
        $entities = [];
        foreach ($this->typeMapping->getEntities() as $entity) {
            $name = (string) $entity['entity'];
            $entities[] = [
                'name' => $name,
                'label' => $this->label($name, $name, $context),
                'type' => $name === Media::class ? 'media' : $this->entityTypes->forModel($name)?->name(),
            ];
        }

        return [
            'types' => array_map(static fn (string $type): array => ['name' => $type, 'allowsDefault' => \in_array($type, FieldInput::TYPES_WITH_DEFAULT, true)], FieldInput::TYPES),
            'entities' => $entities,
            'locales' => $this->locales(),
            'reservedNames' => $this->fields->reservedNames(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/attribute-tables/{table}/fields', methods: ['GET'], name: 'attributes.manage.list', acl: 'attributes:read')]
    public function list(Request $request, AdminApiContext $context): array
    {
        $table = $this->table($request);

        return [
            'table' => $table,
            'label' => $this->label('table/' . $table, $table, $context),
            'sharedWith' => $this->tables->sharedWith($table),
            'nextPosition' => $this->fields->nextPosition($table),
            'fields' => $this->fields->fields($table),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/attribute-tables/{table}/fields/{name}', methods: ['GET'], name: 'attributes.manage.detail', acl: 'attributes:read', requirements: self::FIELD)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->present($this->table($request), self::name($request));
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/attribute-tables/{table}/fields/{name}/impact', methods: ['GET'], name: 'attributes.manage.impact', acl: 'attributes:read', requirements: self::FIELD, query: ['type', 'entity'])]
    public function impact(Request $request, AdminApiContext $context): array
    {
        $type = QueryValue::text($request, 'type', 50);
        if ($type !== null && !\in_array($type, FieldInput::TYPES, true)) {
            throw ProblemException::badRequest('"type" must be a type of GET /v1/attribute-options.');
        }

        return $this->fields->impact($this->table($request), self::name($request), $type, QueryValue::text($request, 'entity', 500), $context);
    }

    #[AdminRoute(path: '/attribute-tables/{table}/fields', methods: ['POST'], name: 'attributes.manage.create', acl: 'attributes:update')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $table = $this->table($request);
        $result = $this->fields->create($table, self::withoutChanged(JsonBody::decode($request)), $this->localeIds());

        return ResponseFactory::json($this->present($table, $result['name']) + ['notices' => $result['notices']], 201);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/attribute-tables/{table}/fields/{name}', methods: ['PUT'], name: 'attributes.manage.update', acl: 'attributes:update', requirements: self::FIELD)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $table = $this->table($request);
        $body = JsonBody::decode($request);
        $confirm = self::confirmation($body);
        unset($body['confirm']);
        $result = $this->fields->update($table, self::name($request), $body, $confirm, $this->localeIds(), $context);

        return $this->present($table, $result['name']) + ['notices' => $result['notices']];
    }

    /**
     * @return array{notices: array{modelsGenerated: bool, searchIndexRebuild: bool}}
     */
    #[AdminRoute(path: '/attribute-tables/{table}/fields/{name}', methods: ['DELETE'], name: 'attributes.manage.delete', acl: 'attributes:update', requirements: self::FIELD, query: ['confirm'])]
    public function delete(Request $request, AdminApiContext $context): array
    {
        return ['notices' => $this->fields->delete($this->table($request), self::name($request), QueryValue::text($request, 'confirm', FieldInput::NAME_LENGTH), $context)];
    }

    /**
     * @return array{notices: array{modelsGenerated: bool, searchIndexRebuild: bool}}
     */
    #[AdminRoute(path: '/attribute-tables/{table}/fields/{name}/reset', methods: ['POST'], name: 'attributes.manage.reset', acl: 'attributes:update', requirements: self::FIELD)]
    public function reset(Request $request, AdminApiContext $context): array
    {
        return ['notices' => $this->fields->reset($this->table($request), self::name($request), self::confirmation(JsonBody::decode($request)), $context)];
    }

    /**
     * Repair: generates the models of all tables again.
     *
     * @return array{modelsGenerated: bool}
     */
    #[AdminRoute(path: '/attribute-models/generate', methods: ['POST'], name: 'attributes.models.generate', acl: 'attributes:update')]
    public function generateModels(Request $request, AdminApiContext $context): array
    {
        return ['modelsGenerated' => $this->fields->generateModels()];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(string $table, string $name): array
    {
        $field = $this->fields->field($table, $name);
        $translations = $this->fields->translations($table, $field, $this->localeIds());

        return ['table' => $table] + $field + [
            'translations' => array_map(static fn (int $locale, array $texts): array => [
                'localeId' => $locale,
                'label' => $texts['label'],
                'helpText' => $texts['helpText'],
                'supportText' => $texts['supportText'],
                'options' => array_map(
                    static fn (int|string $value, string $label): array => ['value' => (string) $value, 'label' => $label],
                    array_keys($texts['options']),
                    array_values($texts['options'])
                ),
            ], array_keys($translations), array_values($translations)),
            'changed' => FieldManager::fingerprint($field, $translations),
        ];
    }

    private function table(Request $request): string
    {
        $table = (string) $request->attributes->get('table');
        if (!$this->attributeForm->isAttributeTable($table) || !$this->tables->exists($table)) {
            throw ProblemException::notFound('No table with free text fields has this name.');
        }

        return $table;
    }

    private static function name(Request $request): string
    {
        return (string) $request->attributes->get('name');
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function confirmation(array $body): ?string
    {
        $confirm = $body['confirm'] ?? null;
        if ($confirm !== null && !\is_string($confirm)) {
            throw ProblemException::badRequest('"confirm" must be the name of the field.');
        }

        return $confirm;
    }

    /**
     * The page sends the same body for new and existing fields.
     *
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private static function withoutChanged(array $body): array
    {
        unset($body['changed'], $body['force'], $body['confirm']);

        return $body;
    }

    /**
     * @return list<array{id: int, locale: string, label: string}>
     */
    private function locales(): array
    {
        $ids = $this->config->get('backendLocales', [1]);
        if ($ids instanceof Enlight_Config) {
            $ids = $ids->toArray();
        }

        return $this->texts->locales(\is_array($ids) && $ids !== [] ? $ids : [1]);
    }

    /**
     * @return list<int>
     */
    private function localeIds(): array
    {
        return array_column($this->locales(), 'id');
    }

    /**
     * Text of the classic module in the language of the user.
     */
    private function label(string $name, string $fallback, AdminApiContext $context): string
    {
        $locale = $context->getIdentity()->locale ?? null;
        if ($locale instanceof Locale) {
            $this->snippets->setLocale($locale);
        }
        $label = $this->snippets->getNamespace('backend/attributes/main')->get($name);

        return \is_string($label) && $label !== '' ? $label : $fallback;
    }
}
