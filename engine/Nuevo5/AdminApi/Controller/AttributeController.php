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
use Nuevo5\AdminApi\Form\AttributeFieldMapper;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Bundle\AttributeBundle\Service\ConfigurationStruct;
use Shopware\Bundle\AttributeBundle\Service\CrudServiceInterface;
use Shopware\Bundle\AttributeBundle\Service\TableMappingInterface;
use Shopware\Models\Shop\Locale;
use Shopware_Components_Snippet_Manager;
use Symfony\Component\HttpFoundation\Request;

/**
 * Field descriptions of free text fields (step C2c). The modules of C3 read and write the values with their
 * records; this endpoint describes the form part.
 *
 * Every signed-in user may read the descriptions, as in the Ext JS backend (AttributeData::listAction; the
 * privilege attributes/read was removed in migration 758), because every module form shows them.
 */
final class AttributeController
{
    private const TABLE_PATTERN = '/^s_[a-z0-9_]{1,60}_attributes$/';

    public function __construct(
        private readonly TableMappingInterface $tableMapping,
        private readonly CrudServiceInterface $crudService,
        private readonly Shopware_Components_Snippet_Manager $snippets,
    ) {
    }

    /**
     * @return array{table: string, fields: list<array<string, mixed>>, unsupported: list<array{name: string, label: string, reason: string}>}
     */
    #[AdminRoute(path: '/attributes/{table}', methods: ['GET'], name: 'attributes.fields', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function fields(Request $request, AdminApiContext $context): array
    {
        $table = (string) $request->attributes->get('table');
        if (preg_match(self::TABLE_PATTERN, $table) !== 1 || !$this->tableMapping->isAttributeTable($table)) {
            throw ProblemException::notFound('No table with free text fields has this name.');
        }

        $locale = $context->getIdentity()->locale ?? null;
        if ($locale instanceof Locale) {
            $this->snippets->setLocale($locale);
        }
        $snippets = $this->snippets->getNamespace('backend/attribute_columns');

        // getList sorts by position, then by column name (natural order)
        $columns = array_filter(
            $this->crudService->getList($table),
            static fn (ConfigurationStruct $column): bool => !$column->isIdentifier() && $column->isConfigured() && $column->displayInBackend()
        );

        $fields = [];
        $unsupported = [];
        foreach ($columns as $column) {
            // Labels from snippets first, as AttributeData::translateColumns does
            $key = $table . '_' . $column->getColumnName() . '_';
            $options = [];
            foreach (AttributeFieldMapper::options($column->getArrayStore()) as $option) {
                $snippet = $snippets->get(sprintf('%soptions_store_%s', $key, strtolower($option['value'])));
                $options[] = ['value' => $option['value'], 'label' => \is_string($snippet) && $snippet !== '' ? $snippet : $option['label']];
            }
            $mapped = AttributeFieldMapper::map([
                'name' => (string) $column->getColumnName(),
                'type' => (string) $column->getColumnType(),
                'label' => self::text($snippets->get($key . 'label')) ?? self::text($column->getLabel()),
                'helpText' => self::text($snippets->get($key . 'helpText')) ?? self::text($column->getHelpText()),
                'supportText' => self::text($snippets->get($key . 'supportText')) ?? self::text($column->getSupportText()),
                'readonly' => $column->isReadonly(),
                'translatable' => (bool) $column->isTranslatable(),
                'defaultValue' => $column->getDefaultValue(),
                'options' => $options,
            ]);
            if (isset($mapped['field'])) {
                $fields[] = $mapped['field'];
            } else {
                $unsupported[] = $mapped['unsupported'];
            }
        }

        return ['table' => $table, 'fields' => $fields, 'unsupported' => $unsupported];
    }

    private static function text(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? $value : null;
    }
}
