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
use Nuevo5\AdminApi\Entity\ContentTypes;
use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Shopware\Bundle\ContentTypeBundle\Field\AceEditor;
use Shopware\Bundle\ContentTypeBundle\Field\CheckboxField;
use Shopware\Bundle\ContentTypeBundle\Field\DateField;
use Shopware\Bundle\ContentTypeBundle\Field\IntegerField;
use Shopware\Bundle\ContentTypeBundle\Field\MediaField;
use Shopware\Bundle\ContentTypeBundle\Field\MediaGrid;
use Shopware\Bundle\ContentTypeBundle\Field\Shopware\ProductField;
use Shopware\Bundle\ContentTypeBundle\Field\Shopware\ProductGrid;
use Shopware\Bundle\ContentTypeBundle\Field\Shopware\ShopField;
use Shopware\Bundle\ContentTypeBundle\Field\Shopware\ShopGrid;
use Shopware\Bundle\ContentTypeBundle\Field\TextAreaField;
use Shopware\Bundle\ContentTypeBundle\Field\TinymceField;
use Shopware\Bundle\ContentTypeBundle\Field\TypeField;
use Shopware\Bundle\ContentTypeBundle\Field\TypeGrid;
use Shopware\Bundle\ContentTypeBundle\Structs\Field;

/**
 * One translation type per content type with translatable fields.
 */
final class ContentTypeTranslationTypes implements TranslationTypeProvider
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ContentTypes $contentTypes,
        private readonly ContentRefresh $refresh,
    ) {
    }

    public function types(): iterable
    {
        foreach ($this->contentTypes->all() as $name => $type) {
            $columns = [];
            foreach ($type->getFields() as $field) {
                if ($field->isTranslatable()) {
                    $columns[] = [self::field($field), $field->getName()];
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

    private static function field(Field $field): TranslationField
    {
        $type = $field->getType();
        [$fieldType, $options] = match (true) {
            $type instanceof TinymceField => [ConfigFieldMapper::TYPE_HTML, []],
            $type instanceof TextAreaField, $type instanceof AceEditor => [ConfigFieldMapper::TYPE_TEXTAREA, []],
            $type instanceof IntegerField => [ConfigFieldMapper::TYPE_INTEGER, []],
            $type instanceof CheckboxField => [ConfigFieldMapper::TYPE_BOOLEAN, []],
            $type instanceof DateField => [ConfigFieldMapper::TYPE_DATE, []],
            $type instanceof MediaField => [ConfigFieldMapper::TYPE_MEDIA, ConfigFieldMapper::media('any', 'id', false)],
            $type instanceof MediaGrid => [ConfigFieldMapper::TYPE_MEDIA, ConfigFieldMapper::media('any', 'id', true)],
            $type instanceof ProductField => [ConfigFieldMapper::TYPE_ENTITY, ConfigFieldMapper::entity('article', 'id', false)],
            $type instanceof ProductGrid => [ConfigFieldMapper::TYPE_ENTITY, ConfigFieldMapper::entity('article', 'id', true, true)],
            $type instanceof ShopField => [ConfigFieldMapper::TYPE_ENTITY, ConfigFieldMapper::entity('shop', 'id', false)],
            $type instanceof ShopGrid => [ConfigFieldMapper::TYPE_ENTITY, ConfigFieldMapper::entity('shop', 'id', true, true)],
            $type instanceof TypeField, $type instanceof TypeGrid => [
                ConfigFieldMapper::TYPE_ENTITY,
                ConfigFieldMapper::entity(
                    ContentTypes::PREFIX . str_replace('_', '-', strtolower(explode('-', $field->getTypeName())[0])),
                    'id',
                    $type instanceof TypeGrid,
                    $type instanceof TypeGrid
                ),
            ],
            default => [ConfigFieldMapper::TYPE_TEXT, []],
        };

        return new TranslationField($field->getName(), type: $fieldType, label: $field->getLabel(), options: $options);
    }
}
