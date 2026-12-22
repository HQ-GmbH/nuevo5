<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Bundle\MediaBundle;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\Connection;
use Enlight_Event_EventManager;
use Enlight_Event_Exception;
use Nuevo5\Components\Media\MediaReferenceScanner;
use Shopware\Bundle\AttributeBundle\Service\TypeMappingInterface;
use Shopware\Bundle\ContentTypeBundle\Field\AceEditor;
use Shopware\Bundle\ContentTypeBundle\Field\MediaField;
use Shopware\Bundle\ContentTypeBundle\Field\MediaGrid;
use Shopware\Bundle\ContentTypeBundle\Field\TextAreaField;
use Shopware\Bundle\ContentTypeBundle\Field\TinymceField;
use Shopware\Bundle\ContentTypeBundle\Services\TypeProvider;
use Shopware\Bundle\MediaBundle\Struct\MediaPosition;

class GarbageCollectorFactory
{
    /**
     * @var Enlight_Event_EventManager
     */
    private $events;

    /**
     * @var Connection
     */
    private $connection;

    /**
     * @var MediaServiceInterface
     */
    private $mediaService;

    private ?MediaReferenceScanner $scanner;

    private ?TypeProvider $contentTypes;

    public function __construct(
        Enlight_Event_EventManager $events,
        Connection $connection,
        MediaServiceInterface $mediaService,
        ?MediaReferenceScanner $scanner = null,
        ?TypeProvider $contentTypes = null
    ) {
        $this->scanner = $scanner;
        $this->contentTypes = $contentTypes;
        $this->connection = $connection;
        $this->events = $events;
        $this->mediaService = $mediaService;
    }

    /**
     * @throws Enlight_Event_Exception
     *
     * @return GarbageCollector
     */
    public function factory()
    {
        $mediaPositions = $this->getMediaPositions();

        return new GarbageCollector($mediaPositions, $this->connection, $this->mediaService, $this->scanner);
    }

    /**
     * All places where media can be used, with those of plugins (nuevo5: also read by the usage check of the Admin API).
     *
     * @return MediaPosition[]
     */
    public function positions(): array
    {
        return $this->getMediaPositions();
    }

    /**
     * Return default media-positions
     *
     * @return MediaPosition[]
     */
    private function getDefaultMediaPositions()
    {
        return [
            new MediaPosition('s_articles_img', 'media_id'),
            new MediaPosition('s_categories', 'mediaID'),
            new MediaPosition('s_emarketing_banners', 'img', 'path'),
            new MediaPosition('s_blog_media', 'media_id'),
            new MediaPosition('s_core_config_mails_attachments', 'mediaID'),
            new MediaPosition('s_filter_values', 'media_id'),
            new MediaPosition('s_emotion_element_value', 'value', 'path'),
            new MediaPosition('s_emotion_element_value', 'value', 'path', MediaPosition::PARSE_JSON),
            new MediaPosition('s_emotion_element_value', 'value', 'path', MediaPosition::PARSE_HTML),
            new MediaPosition('s_articles_downloads', 'filename', 'path'),
            new MediaPosition('s_articles_supplier', 'img', 'path'),
            new MediaPosition('s_core_templates_config_values', 'value', 'path', MediaPosition::PARSE_SERIALIZE),
            new MediaPosition('s_core_documents_box', 'value', 'path', MediaPosition::PARSE_HTML),
            new MediaPosition('s_articles', 'description_long', 'path', MediaPosition::PARSE_HTML),
            new MediaPosition('s_billing_template', 'value', 'path', MediaPosition::PARSE_HTML),
            new MediaPosition('s_campaigns_html', 'html', 'path', MediaPosition::PARSE_HTML),
            new MediaPosition('s_cms_static', 'html', 'path', MediaPosition::PARSE_HTML),
            new MediaPosition('s_cms_support', 'text', 'path', MediaPosition::PARSE_HTML),
            new MediaPosition('s_cms_support', 'text2', 'path', MediaPosition::PARSE_HTML),
            new MediaPosition('s_core_config_mails', 'contentHTML', 'path', MediaPosition::PARSE_HTML),
            new MediaPosition('s_core_config_values', 'value', 'path', MediaPosition::PARSE_SERIALIZE),
            // Added by nuevo5: without them the clean-up took media that were used only there
            new MediaPosition('s_article_configurator_options', 'media_id'),
            new MediaPosition('s_article_configurator_groups', 'description', 'path', MediaPosition::PARSE_HTML),
            new MediaPosition('s_articles_supplier', 'description', 'path', MediaPosition::PARSE_HTML),
            new MediaPosition('s_blog', 'description', 'path', MediaPosition::PARSE_HTML),
            new MediaPosition('s_blog', 'short_description', 'path', MediaPosition::PARSE_HTML),
            new MediaPosition('s_campaigns_banner', 'image', 'path'),
            new MediaPosition('s_categories', 'cmstext', 'path', MediaPosition::PARSE_HTML),
            new MediaPosition('s_core_paymentmeans', 'additionaldescription', 'path', MediaPosition::PARSE_HTML),
            new MediaPosition('s_core_snippets', 'value', 'path', MediaPosition::PARSE_HTML),
            new MediaPosition('s_core_translations', 'objectdata', 'path', MediaPosition::PARSE_HTML),
            new MediaPosition('s_premium_dispatch', 'description', 'path', MediaPosition::PARSE_HTML),
        ];
    }

    /**
     * @throws Enlight_Event_Exception
     *
     * @return MediaPosition[]
     */
    private function getMediaPositions()
    {
        $mediaPositions = new ArrayCollection(
            array_merge(
                $this->getDefaultMediaPositions(),
                $this->getAttributeMediaPositions(),
                $this->getContentTypeMediaPositions()
            )
        );

        $mediaPositions = $this->events->collect(
            'Shopware_Collect_MediaPositions',
            $mediaPositions
        );

        return $mediaPositions->toArray();
    }

    /**
     * Fields of content types (tables s_custom_*) that select media or contain texts
     *
     * @return MediaPosition[]
     */
    private function getContentTypeMediaPositions(): array
    {
        $positions = [];
        $types = $this->contentTypes !== null ? $this->contentTypes->getTypes() : [];
        if ($types === []) {
            return $positions;
        }
        // A type of a plugin has no table before it is synchronized
        $tables = array_map('strtolower', $this->connection->fetchFirstColumn("SHOW TABLES LIKE 's\\_custom\\_%'"));
        foreach ($types as $type) {
            if (!\in_array(strtolower($type->getTableName()), $tables, true)) {
                continue;
            }
            foreach ($type->getFields() as $field) {
                $fieldType = $field->getType();
                if ($fieldType instanceof MediaField) {
                    $positions[] = new MediaPosition($type->getTableName(), $field->getName());
                } elseif ($fieldType instanceof MediaGrid) {
                    $positions[] = new MediaPosition($type->getTableName(), $field->getName(), 'id', MediaPosition::PARSE_PIPES);
                } elseif ($fieldType instanceof TinymceField || $fieldType instanceof TextAreaField || $fieldType instanceof AceEditor) {
                    $positions[] = new MediaPosition($type->getTableName(), $field->getName(), 'path', MediaPosition::PARSE_HTML);
                }
            }
        }

        return $positions;
    }

    /**
     * @return MediaPosition[]
     */
    private function getAttributeMediaPositions()
    {
        $mediaPositions = [];

        // value is just the media ID
        $singleSelectionColumns = $this->connection->createQueryBuilder()
            ->select('table_name', 'column_name')
            ->from('s_attribute_configuration')
            ->andWhere('entity = :entityName')
            ->andWhere('column_type = :columnType')
            ->setParameters([
                'entityName' => \Shopware\Models\Media\Media::class,
                'columnType' => TypeMappingInterface::TYPE_SINGLE_SELECTION,
            ])
            ->executeQuery()
            ->fetchAllAssociative();

        foreach ($singleSelectionColumns as $attribute) {
            $mediaPositions[] = new MediaPosition($attribute['table_name'], $attribute['column_name']);
        }

        // values are separated by pipes '|'
        $multiSelectionColumns = $this->connection->createQueryBuilder()
            ->select('table_name', 'column_name')
            ->from('s_attribute_configuration')
            ->andWhere('entity = :entityName')
            ->andWhere('column_type = :columnType')
            ->setParameters([
                'entityName' => \Shopware\Models\Media\Media::class,
                'columnType' => TypeMappingInterface::TYPE_MULTI_SELECTION,
            ])
            ->executeQuery()
            ->fetchAllAssociative();

        foreach ($multiSelectionColumns as $attribute) {
            $mediaPositions[] = new MediaPosition($attribute['table_name'], $attribute['column_name'], 'id', MediaPosition::PARSE_PIPES);
        }

        // values as path in html/smarty code
        $htmlColumns = $this->connection->createQueryBuilder()
            ->select('table_name', 'column_name')
            ->from('s_attribute_configuration')
            ->andWhere('column_type = :columnType')
            ->setParameters([
                'columnType' => TypeMappingInterface::TYPE_HTML,
            ])
            ->executeQuery()
            ->fetchAllAssociative();

        foreach ($htmlColumns as $attribute) {
            $mediaPositions[] = new MediaPosition($attribute['table_name'], $attribute['column_name'], 'path', MediaPosition::PARSE_HTML);
        }

        return $mediaPositions;
    }
}
