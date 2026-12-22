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

namespace Nuevo5\AdminApi\Translation;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\ContentEntry\EntryField;
use Nuevo5\AdminApi\ContentType\FieldTypes;
use Nuevo5\AdminApi\ContentType\TypeDefinition;
use Nuevo5\AdminApi\Entity\ContentTypes;
use Shopware\Bundle\ContentTypeBundle\Structs\Field;
use Shopware\Bundle\ContentTypeBundle\Structs\Type;

/**
 * One translation type per content type with translatable fields.
 */
final class ContentTypeTranslationTypes implements TranslationTypeProvider
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ContentTypes $contentTypes,
        private readonly ContentRefresh $refresh,
        private readonly FieldTypes $fieldTypes,
    ) {
    }

    public function types(): iterable
    {
        $types = $this->contentTypes->all();
        $names = array_values(array_map(static fn (Type $type): string => $type->getInternalName(), $types));
        foreach ($types as $name => $type) {
            $columns = [];
            foreach ($type->getFields() as $field) {
                $input = $field->isTranslatable() ? $this->field($field, $names) : null;
                if ($input !== null) {
                    $columns[] = [$input, $field->getName()];
                }
            }
            if ($columns === []) {
                continue;
            }
            $refresh = $this->refresh;
            yield new TableTranslationType(
                $this->connection,
                $name,
                ContentTypes::rights($type, 'read'),
                ContentTypes::rights($type, 'edit'),
                new TranslationStorage($type->getTableName()),
                ContentTypes::table($type),
                str_replace('`', '', ContentTypes::labelColumn($type)),
                $columns,
                saved: static function (int $id, int $shopId) use ($refresh, $name): void {
                    // The pages of content types have no cache id
                    $refresh->everything();
                    $refresh->seo($name, $id, $shopId);
                },
            );
        }
    }

    /**
     * Same input and same stored values as in the form of the entry. null: only the classic backend can fill the field;
     * its translations stay as they are.
     *
     * @param list<string> $typeNames
     */
    private function field(Field $field, array $typeNames): ?TranslationField
    {
        $type = $this->fieldTypes->get($field->getTypeName(), $typeNames);
        $settings = $field->getOptions();
        $options = EntryField::options($type, TypeDefinition::choices($settings['store'] ?? null, $field->getStore()));

        return $options !== null ? new TranslationField($field->getName(), type: EntryField::INPUTS[$type->kind], label: $field->getLabel(), options: $options) : null;
    }
}
