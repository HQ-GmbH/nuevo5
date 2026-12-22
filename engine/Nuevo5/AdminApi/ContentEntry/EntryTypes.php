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

namespace Nuevo5\AdminApi\ContentEntry;

use Nuevo5\AdminApi\ContentType\FieldTypes;
use Nuevo5\AdminApi\ContentType\TypeDefinition;
use Nuevo5\AdminApi\ContentType\TypeRegistration;
use Nuevo5\AdminApi\ContentType\TypeSchema;
use Nuevo5\AdminApi\ContentType\TypeStore;
use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Shopware\Models\Shop\Locale;
use Shopware_Components_Snippet_Manager;

/**
 * Reads the definition of a content type for its entries. The rights of a content type are only known at runtime, so
 * every endpoint gets its type here, with the right it needs.
 */
final class EntryTypes
{
    public function __construct(
        private readonly TypeStore $store,
        private readonly FieldTypes $fieldTypes,
        private readonly TypeSchema $schema,
        private readonly Shopware_Components_Snippet_Manager $snippets,
    ) {
    }

    /**
     * Checks the right before anything is read, so that nobody without it learns which types exist. Whoever manages the
     * types knows them anyway and gets 404 for a wrong name.
     *
     * @param 'read'|'create'|'edit'|'delete' $privilege
     */
    public function get(string $name, string $privilege, AdminApiContext $context): EntryType
    {
        $rights = EntryType::rights($name, $privilege);
        if (!RegisteredRights::isAllowed($context, $rights) && $context->isAllowed('contenttypemanager', 'read')) {
            // A type that does not exist has no right anybody could have
            $this->store->get($name);
        }
        RegisteredRights::assert($context, $rights);
        $row = $this->store->get($name);
        $columns = $this->schema->limits(TypeSchema::table($row['name']));
        if ($columns === []) {
            throw self::unusable('The table of the entries is missing. Repair the content type first.', 'table_missing');
        }
        $locale = $context->getIdentity()->locale ?? null;
        if ($locale instanceof Locale) {
            $this->snippets->setLocale($locale);
        }
        $texts = $this->snippets->getNamespace('backend/' . strtolower(TypeRegistration::controller($row['name'])) . '/main');
        // Translations of the classic pages, with the definition as fallback
        $text = static function (string $key, string $default) use ($texts): string {
            $value = $texts->get($key);

            return ConfigFieldMapper::plainText(\is_string($value) && $value !== '' ? $value : $default) ?? '';
        };

        $type = TypeDefinition::read($row['name'], $row['config']);
        $names = $this->store->names();
        $fields = [];
        foreach ($type['fields'] as $field) {
            $column = $columns[strtolower($field['name'])] ?? null;
            if ($column === null) {
                throw self::unusable(sprintf('The table of the entries has no column "%s". Repair the content type first.', $field['name']), 'table_differs');
            }
            $key = strtolower($field['name']);
            $fields[$field['name']] = new EntryField(
                $field['name'],
                $text($key . '_label', $field['label']) ?: $field['name'],
                trim($text($key . '_helpText', $field['helpText']) . "\n" . $text($key . '_description', $field['supportText'])),
                $this->fieldTypes->get($field['type'], $names),
                $field['required'],
                $field['showListing'],
                $field['searchable'],
                $field['translatable'],
                ['min' => $field['min'], 'max' => $field['max'], 'options' => $field['options']],
                $column,
            );
        }

        return new EntryType(
            $row['name'],
            $text('name', $type['label']) ?: $row['name'],
            $type['showInFrontend'],
            $type['titleField'],
            $fields,
            TypeDefinition::sections($row['config']),
            $row['config'],
        );
    }

    private static function unusable(string $detail, string $code): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, 'about:blank', [], null, ['code' => $code]);
    }
}
