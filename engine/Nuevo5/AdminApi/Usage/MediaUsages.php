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

namespace Nuevo5\AdminApi\Usage;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Entity\ContentTypes;
use Shopware\Bundle\MediaBundle\GarbageCollectorFactory;
use Shopware\Bundle\MediaBundle\Struct\MediaPosition;

/**
 * Where media are used: the places the clean-up of unused media knows, with those of plugins (event
 * "Shopware_Collect_MediaPositions").
 *
 * Paths inside of texts and serialized data are found by the name of the file, because the stored path can have
 * other folders than the medium; so a file of the same name in another folder counts, too.
 */
final class MediaUsages implements UsageProvider
{
    /**
     * Type of the using record, its id in the table and an optional join. Positions of plugins have no
     * entry: their media are counted by row under the name of the table.
     */
    private const OWNERS = [
        's_articles_img' => ['article', 'COALESCE(NULLIF(u.articleID, 0), v.articleID)', 'LEFT JOIN s_articles_details v ON v.id = u.article_detail_id'],
        's_articles' => ['article', 'u.id', ''],
        's_articles_attributes' => ['article', 'v.articleID', 'JOIN s_articles_details v ON v.id = u.articledetailsID'],
        's_articles_downloads' => ['article', 'u.articleID', ''],
        's_articles_supplier' => ['manufacturer', 'u.id', ''],
        's_articles_supplier_attributes' => ['manufacturer', 'u.supplierID', ''],
        's_categories' => ['category', 'u.id', ''],
        's_categories_attributes' => ['category', 'u.categoryID', ''],
        's_emarketing_banners' => ['banner', 'u.id', ''],
        's_blog_media' => ['blog-article', 'u.blog_id', ''],
        's_blog_attributes' => ['blog-article', 'u.blog_id', ''],
        's_core_config_mails' => ['mail-template', 'u.id', ''],
        's_core_config_mails_attachments' => ['mail-template', 'u.mailID', ''],
        's_filter_values' => ['property-value', 'u.id', ''],
        // A copy made for the preview counts as its shopping world: until it is made again, it shows the medium
        's_emotion_element_value' => ['emotion', 'COALESCE(e.preview_id, l.emotionID, u.emotionID)', 'LEFT JOIN s_emotion_element l ON l.id = u.elementID LEFT JOIN s_emotion e ON e.id = l.emotionID'],
        's_core_documents_box' => ['document-type', 'u.documentID', ''],
        's_cms_static' => ['shop-page', 'u.id', ''],
        's_cms_support' => ['form', 'u.id', ''],
        's_campaigns_html' => ['newsletter', 'c.promotionID', 'JOIN s_campaigns_containers c ON c.id = u.parentID'],
        's_core_config_values' => ['setting', 'u.id', ''],
        's_core_templates_config_values' => ['theme-setting', 'u.id', ''],
        's_billing_template' => ['document-template', 'u.ID', ''],
        's_cms_static_attributes' => ['shop-page', 'u.cmsstaticid', ''],
        's_cms_support_attributes' => ['form', 'u.cmssupportid', ''],
        's_core_countries_attributes' => ['country', 'u.countryid', ''],
        's_core_countries_states_attributes' => ['country-state', 'u.stateid', ''],
        's_core_customergroups_attributes' => ['customer-group', 'u.customergroupid', ''],
        's_core_paymentmeans_attributes' => ['payment-method', 'u.paymentmeanid', ''],
        's_core_shops_attributes' => ['shop', 'u.shopid', ''],
        's_core_auth_attributes' => ['user', 'u.authid', ''],
        's_customer_streams_attributes' => ['customer-stream', 'u.streamid', ''],
        's_emarketing_banners_attributes' => ['banner', 'u.bannerid', ''],
        's_emarketing_partner_attributes' => ['partner', 'u.partnerid', ''],
        's_emarketing_vouchers_attributes' => ['voucher', 'u.voucherid', ''],
        's_emotion_attributes' => ['emotion', 'COALESCE(e.preview_id, u.emotionid)', 'LEFT JOIN s_emotion e ON e.id = u.emotionid'],
        's_export_attributes' => ['product-export', 'u.exportid', ''],
        's_filter_attributes' => ['property-set', 'u.filterid', ''],
        's_filter_options_attributes' => ['property-group', 'u.optionid', ''],
        's_filter_values_attributes' => ['property-value', 'u.valueid', ''],
        's_media_attributes' => ['media', 'u.mediaid', ''],
        's_order_attributes' => ['order', 'u.orderid', ''],
        's_order_details_attributes' => ['order-position', 'u.detailid', ''],
        's_premium_dispatch_attributes' => ['shipping-method', 'u.dispatchid', ''],
        's_product_streams_attributes' => ['product-stream', 'u.streamid', ''],
        's_user_attributes' => ['customer', 'u.userid', ''],
        's_blog' => ['blog-article', 'u.id', ''],
        's_campaigns_banner' => ['newsletter', 'c.promotionID', 'JOIN s_campaigns_containers c ON c.id = u.parentID'],
        's_article_configurator_groups' => ['configurator-group', 'u.id', ''],
        's_article_configurator_options' => ['configurator-option', 'u.id', ''],
        's_core_paymentmeans' => ['payment-method', 'u.id', ''],
        's_core_snippets' => ['snippet', 'u.id', ''],
        's_core_translations' => ['translation', 'u.id', ''],
        's_premium_dispatch' => ['shipping-method', 'u.id', ''],
    ];

    public function __construct(private readonly Connection $connection, private readonly GarbageCollectorFactory $positions)
    {
    }

    public function recordType(): string
    {
        return 'media';
    }

    public function usages(array $ids): array
    {
        $media = $this->connection->fetchAllKeyValue('SELECT id, path FROM s_media WHERE id IN (?)', [$ids], [ArrayParameterType::INTEGER]);
        if ($media === []) {
            return [];
        }

        $owners = [];
        $rows = [];
        foreach ($this->positions->positions() as $position) {
            $table = (string) $position->getSourceTable();
            $owner = self::OWNERS[$table] ?? self::contentType($table);
            foreach ($this->find($position, $media, $owner) as [$mediaId, $ownerId]) {
                if ($owner !== null) {
                    $owners[$mediaId][$owner[0]][$ownerId] = $ownerId;
                } else {
                    $type = trim(str_replace('_', '-', strtolower((string) preg_replace('/^s_/', '', $table))), '-');
                    $rows[$mediaId][$type] = ($rows[$mediaId][$type] ?? 0) + 1;
                }
            }
        }

        $usages = [];
        foreach ($owners as $mediaId => $types) {
            foreach ($types as $type => $found) {
                sort($found);
                $usages[$mediaId][] = new Usage($type, \count($found), Usage::EFFECT_RESETS, \array_slice($found, 0, Usage::MAX_EXAMPLES));
            }
        }
        foreach ($rows as $mediaId => $types) {
            foreach ($types as $type => $count) {
                $usages[$mediaId][] = new Usage($type, $count, Usage::EFFECT_RESETS, [], $type);
            }
        }

        return $usages;
    }

    /**
     * Entries of content types are records of their own type.
     *
     * @return array{0: string, 1: string, 2: string}|null
     */
    private static function contentType(string $table): ?array
    {
        return preg_match('/^s_custom_([a-z0-9_]+)$/D', $table, $match) === 1
            ? [ContentTypes::PREFIX . str_replace('_', '-', $match[1]), 'u.id', '']
            : null;
    }

    /**
     * @param array<array-key, string|null>               $media paths by id
     * @param array{0: string, 1: string, 2: string}|null $owner
     *
     * @return iterable<array{0: int, 1: int}> medium and using record, one per row
     */
    private function find(MediaPosition $position, array $media, ?array $owner): iterable
    {
        $byPath = $position->getMediaColumn() === 'path';
        $search = [];
        foreach ($media as $id => $path) {
            $value = $byPath ? (string) $path : (string) $id;
            if ($value === '') {
                continue;
            }
            // Paths in texts: only the name of the file, with the slash (or the escaped one of JSON) before it
            $search[$id] = match ($position->getParseType()) {
                MediaPosition::PARSE_PLAIN => $value,
                MediaPosition::PARSE_PIPES => '|' . $value . '|',
                default => $byPath ? '/' . basename($value) : $value,
            };
        }
        if ($search === []) {
            return;
        }

        $column = 'u.' . $this->connection->quoteSingleIdentifier((string) $position->getSourceColumn());
        $from = ' FROM ' . $this->connection->quoteSingleIdentifier((string) $position->getSourceTable()) . ' u ' . ($owner[2] ?? '') . ' WHERE ';
        $select = 'SELECT ' . ($owner[1] ?? '0') . ' AS owner, ' . $column . ' AS content';
        if ($position->getParseType() === MediaPosition::PARSE_PLAIN) {
            $found = $this->connection->iterateAssociative($select . $from . $column . ' IN (?)', [array_map(strval(...), array_values($search))], [ArrayParameterType::STRING]);
        } else {
            $conditions = array_fill(0, \count($search), $column . ' LIKE ?');
            $found = $this->connection->iterateAssociative($select . $from . '(' . implode(' OR ', $conditions) . ')', array_map(static fn (string $value): string => '%' . addcslashes($value, '%_\\') . '%', array_values($search)));
        }
        foreach ($found as $row) {
            if ($row['owner'] === null) {
                continue;
            }
            foreach ($search as $id => $value) {
                $matches = $position->getParseType() === MediaPosition::PARSE_PLAIN
                    ? strcasecmp((string) $row['content'], $value) === 0
                    : stripos((string) $row['content'], $value) !== false;
                if ($matches) {
                    yield [(int) $id, (int) $row['owner']];
                }
            }
        }
    }
}
