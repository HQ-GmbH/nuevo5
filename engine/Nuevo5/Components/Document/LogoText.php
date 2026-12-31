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

namespace Nuevo5\Components\Document;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * What a screen reader reads for the logo of the documents: the basic setting of the shop, otherwise its name. Applies
 * while a document is made and only if the logo has no text of its own; stored texts and templates stay as they are.
 */
final class LogoText
{
    public const SETTING = 'nuevo5DocumentLogoText';

    public const MAX_LENGTH = 255;

    private const DEFAULT_SHOP_ID = 1;

    private const IMAGE = '/<img\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * The text of the setting, may be empty.
     */
    public function setting(int $shopId): string
    {
        return $this->read(self::SETTING, $shopId);
    }

    public function shopName(int $shopId): string
    {
        // As Shopware_Components_Config::setShop()
        $title = $this->connection->fetchOne('SELECT title FROM s_core_shops WHERE id = ?', [$shopId]);

        return \is_string($title) && trim($title) !== '' ? trim($title) : $this->read('shopName', $shopId);
    }

    public function forShop(int $shopId): string
    {
        $text = $this->setting($shopId);

        return $text !== '' ? $text : $this->shopName($shopId);
    }

    /**
     * Gives the first picture the text. Unchanged if the area has a text to read already, of a picture or beside it, or
     * if it is marked as decoration.
     */
    public static function apply(string $html, string $text): string
    {
        if ($text === '' || preg_match_all(self::IMAGE, $html, $images, \PREG_OFFSET_CAPTURE) < 1) {
            return $html;
        }
        $beside = html_entity_decode(strip_tags((string) preg_replace('#<!--.*?-->|<style\b.*?</style>#is', '', $html)), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        if (preg_match('/[^\s\x{A0}]/u', $beside) !== 0 || preg_match('/\saria-hidden\s*=\s*["\']?true/i', $html) === 1) {
            return $html;
        }
        foreach ($images[0] as [$tag]) {
            $attributes = self::attributes($tag);
            if (($attributes['alt']['value'] ?? '') !== '' || isset($attributes['aria-label']) || isset($attributes['aria-labelledby'])
                || \in_array(strtolower($attributes['role']['value'] ?? ''), ['none', 'presentation'], true)) {
                return $html;
            }
        }

        [$tag, $offset] = $images[0][0];
        $alt = 'alt="' . htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8') . '"';
        $old = self::attributes($tag)['alt'] ?? null;
        $new = $old !== null ? substr_replace($tag, $alt, $old['offset'], $old['length']) : substr_replace($tag, ' ' . $alt, 4, 0);

        return substr_replace($html, $new, $offset, \strlen($tag));
    }

    /**
     * @return array<string, array{value: string, offset: int, length: int}> by name in lower case
     */
    private static function attributes(string $tag): array
    {
        preg_match_all('/([^\s=\/>"\']+)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'>]+))?/', $tag, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE, 4);
        $attributes = [];
        foreach ($matches as $match) {
            $attributes[strtolower($match[1][0])] ??= [
                'value' => trim(html_entity_decode(trim($match[2][0] ?? '', '"\''), \ENT_QUOTES | \ENT_HTML5, 'UTF-8')),
                'offset' => $match[0][1],
                'length' => \strlen($match[0][0]),
            ];
        }

        return $attributes;
    }

    /**
     * With the inheritance of the basic settings: the shop, its main shop, the default shop, the default of the setting.
     */
    private function read(string $setting, int $shopId): string
    {
        $mainId = (int) $this->connection->fetchOne('SELECT main_id FROM s_core_shops WHERE id = ?', [$shopId]);
        $order = array_values(array_unique([$shopId, $mainId ?: self::DEFAULT_SHOP_ID, self::DEFAULT_SHOP_ID]));
        $values = $this->connection->fetchAllKeyValue(
            'SELECT v.shop_id, v.value FROM s_core_config_values v INNER JOIN s_core_config_elements e ON e.id = v.element_id WHERE e.name = ? AND v.shop_id IN (?)',
            [$setting, $order],
            [1 => ArrayParameterType::INTEGER]
        );
        $value = null;
        foreach ($order as $id) {
            if (isset($values[$id])) {
                $value = $values[$id];
                break;
            }
        }
        $value ??= $this->connection->fetchOne('SELECT value FROM s_core_config_elements WHERE name = ?', [$setting]);
        $text = \is_string($value) ? @unserialize($value, ['allowed_classes' => false]) : '';

        return \is_scalar($text) ? trim((string) $text) : '';
    }
}
