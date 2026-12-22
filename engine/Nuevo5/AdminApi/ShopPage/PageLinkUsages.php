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

namespace Nuevo5\AdminApi\ShopPage;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Usage\Usage;
use Nuevo5\AdminApi\Usage\UsageProvider;

/**
 * Texts and settings that link to a shop page. The core names the legal pages by their id in snippets, e.g. the terms in
 * the checkout ({url controller=custom sCustom=4}); without the page these links lead nowhere.
 *
 * Not searched: descriptions of articles (too many texts for a question before deleting), free text fields and templates of
 * the theme.
 */
final class PageLinkUsages implements UsageProvider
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
        'emotion' => ['SELECT emotionID AS id, value AS text FROM s_emotion_element_value WHERE value'],
        'setting' => ['SELECT element_id AS id, value AS text FROM s_core_config_values WHERE value'],
        'theme-setting' => ['SELECT element_id AS id, value AS text FROM s_core_templates_config_values WHERE value'],
        'translation' => ["SELECT id, objectdata AS text FROM s_core_translations WHERE objecttype IN ('page', 'category', 'blog', 'forms', 'config_mails', 'supplier', 'config_payment', 'config_dispatch') AND objectdata"],
    ];

    public function __construct(private readonly Connection $connection)
    {
    }

    public function recordType(): string
    {
        return 'shop-page';
    }

    public function usages(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $found = [];
        foreach (self::TEXTS as $type => $queries) {
            foreach ($queries as $query) {
                foreach ($this->connection->iterateAssociative($query . ' REGEXP ?', ['sCustom[=/][\'"]?(' . implode('|', array_map(intval(...), $ids)) . ')([^0-9]|$)']) as $row) {
                    foreach (self::linkedPages((string) $row['text']) as $page) {
                        // A page that links to itself is no reason
                        if ($type !== 'shop-page' || $page !== (int) $row['id']) {
                            $found[$page][$type][(int) $row['id']] = true;
                        }
                    }
                }
            }
        }
        foreach ($this->linkSettings($ids) as [$page, $element]) {
            $found[$page]['setting'][$element] = true;
        }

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
    public static function linkedPages(string $text): array
    {
        preg_match_all('~sCustom[=/][\'"]?(\d{1,10})(?!\d)~i', $text, $matches);

        return array_values(array_unique(array_map(intval(...), $matches[1])));
    }

    /**
     * Settings for a link name the page by its SEO address, e.g. the privacy policy of the cookie notice.
     *
     * @param list<int> $ids
     *
     * @return list<array{0: int, 1: int}> page and element of the setting
     */
    private function linkSettings(array $ids): array
    {
        $values = $this->connection->fetchAllAssociative(
            "SELECT v.element_id, v.value FROM s_core_config_values v INNER JOIN s_core_config_elements e ON e.id = v.element_id WHERE e.name LIKE '%link%' AND v.value <> ''"
        );
        $found = [];
        foreach ($values !== [] ? $ids : [] as $id) {
            $paths = $this->connection->fetchFirstColumn('SELECT DISTINCT path FROM s_core_rewrite_urls WHERE org_path = ?', ['sViewport=custom&sCustom=' . $id]);
            foreach ($values as $row) {
                $value = @unserialize((string) $row['value'], ['allowed_classes' => false]);
                if (\is_string($value) && self::leadsTo($value, $paths)) {
                    $found[] = [$id, (int) $row['element_id']];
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
