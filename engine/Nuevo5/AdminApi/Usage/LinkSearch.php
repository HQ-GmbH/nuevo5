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

use Doctrine\DBAL\Connection;

/**
 * Texts and settings that link to a page of the shop which is addressed by an id, e.g. {url controller=custom sCustom=4}
 * or shopware.php?sViewport=forms&sFid=5; without the page these links lead nowhere.
 *
 * Not searched: descriptions of articles (too many texts for a question before deleting), free text fields and templates of
 * the theme.
 */
final class LinkSearch
{
    /**
     * Type of the using records => tables with "SELECT id, text"
     */
    private const TEXTS = [
        'snippet' => ['SELECT id, value AS text FROM s_core_snippets WHERE value'],
        'shop-page' => ['SELECT id, html AS text FROM s_cms_static WHERE html', 'SELECT id, link AS text FROM s_cms_static WHERE link'],
        'category' => ['SELECT id, cmstext AS text FROM s_categories WHERE cmstext', 'SELECT id, external AS text FROM s_categories WHERE external'],
        'blog-article' => ['SELECT id, description AS text FROM s_blog WHERE description'],
        'form' => ['SELECT id, text FROM s_cms_support WHERE text', 'SELECT id, text2 AS text FROM s_cms_support WHERE text2'],
        'mail-template' => ['SELECT id, content AS text FROM s_core_config_mails WHERE content', 'SELECT id, contentHTML AS text FROM s_core_config_mails WHERE contentHTML'],
        'manufacturer' => ['SELECT id, description AS text FROM s_articles_supplier WHERE description'],
        'payment-method' => ['SELECT id, additionaldescription AS text FROM s_core_paymentmeans WHERE additionaldescription'],
        'shipping-method' => ['SELECT id, description AS text FROM s_premium_dispatch WHERE description'],
        'emotion' => [
            'SELECT e.id, v.value AS text FROM s_emotion_element_value v INNER JOIN s_emotion_element l ON l.id = v.elementID INNER JOIN s_emotion e ON e.id = l.emotionID AND e.preview_id IS NULL WHERE v.value',
            "SELECT e.id, t.objectdata AS text FROM s_core_translations t INNER JOIN s_emotion_element l ON l.id = t.objectkey INNER JOIN s_emotion e ON e.id = l.emotionID AND e.preview_id IS NULL WHERE t.objecttype = 'emotionElement' AND t.objectdata",
        ],
        'banner' => ['SELECT id, link AS text FROM s_emarketing_banners WHERE link'],
        'setting' => ['SELECT element_id AS id, value AS text FROM s_core_config_values WHERE value'],
        'theme-setting' => ['SELECT element_id AS id, value AS text FROM s_core_templates_config_values WHERE value'],
        'translation' => ["SELECT id, objectdata AS text FROM s_core_translations WHERE objecttype IN ('page', 'category', 'blog', 'forms', 'config_mails', 'supplier', 'config_payment', 'config_dispatch') AND objectdata"],
    ];

    /**
     * @param string $parameter name of the id in links, e.g. "sCustom" or "sFid"
     * @param string $target    technical address of the SEO URLs without the id, e.g. "sViewport=custom&sCustom="; "%" stands
     *                          for a part that can change, as in LIKE
     * @param string $ownType   type of the linked records: a record that links to itself is no reason
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly string $parameter,
        private readonly string $target,
        private readonly string $ownType,
    ) {
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, array<string, array<int, true>>> linked id => type => ids of the using records
     */
    public function find(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $found = [];
        $pattern = $this->parameter . '[=/][\'"]?(' . implode('|', array_map(intval(...), $ids)) . ')([^0-9]|$)';
        foreach (self::TEXTS as $type => $queries) {
            foreach ($queries as $query) {
                foreach ($this->connection->iterateAssociative($query . ' REGEXP ?', [$pattern]) as $row) {
                    foreach (self::linkedIds($this->parameter, (string) $row['text']) as $id) {
                        if ($type !== $this->ownType || $id !== (int) $row['id']) {
                            $found[$id][$type][(int) $row['id']] = true;
                        }
                    }
                }
            }
        }
        foreach ($this->seoLinks($ids) as [$id, $type, $record]) {
            if ($type !== $this->ownType || $id !== $record) {
                $found[$id][$type][$record] = true;
            }
        }

        return $found;
    }

    /**
     * @param list<int>                                   $ids
     * @param array<int, array<string, array<int, true>>> $found
     *
     * @return array<int, list<Usage>>
     */
    public static function usages(array $ids, array $found): array
    {
        $usages = [];
        foreach ($ids as $id) {
            foreach ($found[$id] ?? [] as $type => $records) {
                $usages[$id][] = new Usage($type, \count($records), Usage::EFFECT_BREAKS, \array_slice(array_keys($records), 0, Usage::MAX_EXAMPLES));
            }
        }

        return $usages;
    }

    /**
     * Ids in links such as {url controller=custom sCustom=4}, {url controller='custom' sCustom='4'},
     * shopware.php?sViewport=custom&sCustom=4 and /custom/index/sCustom/4.
     *
     * @return list<int>
     */
    public static function linkedIds(string $parameter, string $text): array
    {
        preg_match_all('~' . preg_quote($parameter, '~') . '[=/][\'"]?(\d{1,10})(?!\d)~i', $text, $matches);

        return array_values(array_unique(array_map(intval(...), $matches[1])));
    }

    /**
     * Shop pages that only redirect, and settings for a link, name the page by its SEO address, e.g. the privacy policy of
     * the cookie notice.
     *
     * @param list<int> $ids
     *
     * @return list<array{0: int, 1: string, 2: int}> linked id, type and id of the using record
     */
    private function seoLinks(array $ids): array
    {
        $links = [];
        foreach ($this->connection->fetchAllAssociative(
            "SELECT v.element_id, v.value FROM s_core_config_values v INNER JOIN s_core_config_elements e ON e.id = v.element_id WHERE e.name LIKE '%link%' AND v.value <> ''"
        ) as $row) {
            $value = @unserialize((string) $row['value'], ['allowed_classes' => false]);
            if (\is_string($value)) {
                $links[] = ['setting', (int) $row['element_id'], $value];
            }
        }
        foreach ($this->connection->fetchAllAssociative("SELECT id, link FROM s_cms_static WHERE link <> ''") as $row) {
            $links[] = ['shop-page', (int) $row['id'], (string) $row['link']];
        }
        $found = [];
        foreach ($links !== [] ? $ids : [] as $id) {
            $paths = $this->connection->fetchFirstColumn('SELECT DISTINCT path FROM s_core_rewrite_urls WHERE org_path LIKE ?', [$this->target . $id]);
            foreach ($links as [$type, $record, $address]) {
                if (self::leadsTo($address, $paths)) {
                    $found[] = [$id, $type, $record];
                }
            }
        }

        return $found;
    }

    /**
     * @param array<mixed> $paths SEO addresses of the page
     */
    private static function leadsTo(string $address, array $paths): bool
    {
        $address = mb_strtolower(rtrim((string) preg_replace('/[?#].*$/s', '', trim($address)), '/'));
        foreach ($paths as $path) {
            $path = mb_strtolower(trim((string) $path, '/'));
            if ($path !== '' && ($address === $path || str_ends_with($address, '/' . $path))) {
                return true;
            }
        }

        return false;
    }
}
