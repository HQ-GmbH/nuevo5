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

namespace Nuevo5\AdminApi\Emotion;

use Closure;
use Doctrine\DBAL\Connection;
use Shopware\Models\Shop\Locale;
use Shopware_Components_Snippet_Manager;

/**
 * Elements a shopping world can contain (s_library_component) with the fields of their forms. Names come from the text
 * snippets of the Ext JS module, because the database has them in one language only; elements of plugins keep the names
 * the plugin has stored.
 *
 * @phpstan-type Field array{id: int, name: string, xType: string, valueType: string, label: string, supportText: string, helpTitle: string, helpText: string, defaultValue: string, required: bool, translatable: bool, position: int|null, store: string, displayField: string, valueField: string}
 * @phpstan-type Component array{id: int, xType: string, name: string, cls: string, plugin: array{name: string, label: string, active: bool}|null, fields: list<Field>}
 */
final class ComponentLibrary
{
    private const NAMESPACE = 'backend/emotion/view/components/';

    /**
     * Texts the Ext JS module does not have
     */
    private const OWN_NAMESPACE = 'backend/emotion/admin_api';

    private const NO_BORDER = [null, 'no_border'];

    /**
     * Snippets of the core elements by x_type and field: file, name of the label, name of the text below the field.
     * null: own text (OWN_NAMESPACE), where the classic module has none or one that explains too little.
     */
    private const SNIPPETS = [
        'emotion-components-html-element' => [
            'cms_title' => [null, 'text_title'],
            'text' => [null, 'text_text'],
            'needsNoStyling' => [null, 'text_plain', 'text_plain_support'],
        ],
        'emotion-components-banner' => [
            'file' => ['banner', 'file'],
            'link' => ['banner', 'link'],
            'title' => [null, 'banner_title', 'banner_title_support'],
            'banner_link_target' => [null, 'banner_link_target', 'banner_link_target_support'],
            'bannerMapping' => [null, 'banner_areas'],
            'bannerPosition' => [null, 'banner_position', 'banner_position_support'],
        ],
        'emotion-components-article' => [
            'article' => [null, 'article', 'article_support'],
            'variant' => [null, 'variant', 'article_support'],
            'article_type' => [null, 'article_type'],
            'article_category' => [null, 'category'],
            'productImageOnly' => [null, 'product_image_only'],
            'no_border' => self::NO_BORDER,
        ],
        'emotion-components-category-teaser' => [
            'image_type' => [null, 'category_image_type'],
            'image' => [null, 'category_image'],
            'category_selection' => [null, 'category'],
            'blog_category' => [null, 'blog_category', 'blog_category_support'],
        ],
        'emotion-components-blog' => [
            'entry_amount' => [null, 'blog_amount', 'blog_amount_support'],
            'blog_entry_selection' => [null, 'blog_entry_selection'],
        ],
        'emotion-components-banner-slider' => [
            'banner_slider_title' => ['banner_slider', 'banner_slider_title'],
            'banner_slider_arrows' => ['banner_slider', 'banner_slider_arrows'],
            'banner_slider_numbers' => ['banner_slider', 'banner_slider_numbers/label', 'banner_slider_numbers/support'],
            'banner_slider_scrollspeed' => [null, 'slider_scrollspeed', 'slider_milliseconds'],
            'banner_slider_rotation' => [null, 'slider_rotation'],
            'banner_slider_rotatespeed' => [null, 'slider_rotatespeed', 'slider_milliseconds'],
            'banner_slider' => [null, 'slider_pictures'],
        ],
        'emotion-components-youtube' => [
            'video_id' => [null, 'youtube_id', 'youtube_id_support'],
            'video_hd' => [null, 'youtube_hd'],
            'video_autoplay' => [null, 'youtube_autoplay'],
            'video_related' => [null, 'youtube_related'],
            'video_controls' => [null, 'youtube_controls'],
            'video_start' => [null, 'youtube_start', 'seconds'],
            'video_end' => [null, 'youtube_end', 'seconds'],
            'video_info' => [null, 'youtube_info'],
            'video_branding' => [null, 'youtube_branding'],
            'video_loop' => [null, 'video_loop', 'youtube_loop_support'],
            'load_video_on_confirmation' => [null, 'youtube_consent', 'youtube_consent_support'],
            'preview_image' => [null, 'video_picture', 'youtube_picture_support'],
        ],
        'emotion-components-manufacturer-slider' => [
            'manufacturer_type' => [null, 'manufacturer_type'],
            'manufacturer_category' => [null, 'category', 'manufacturer_category_support'],
            'selected_manufacturers' => [null, 'manufacturers'],
            'manufacturer_slider_title' => [null, 'slider_title'],
            'manufacturer_slider_arrows' => [null, 'slider_arrows'],
            'manufacturer_slider_scrollspeed' => [null, 'slider_scrollspeed', 'slider_milliseconds'],
            'manufacturer_slider_rotation' => [null, 'slider_rotation'],
            'manufacturer_slider_rotatespeed' => [null, 'slider_rotatespeed', 'slider_milliseconds'],
            'no_border' => self::NO_BORDER,
        ],
        'emotion-components-article-slider' => [
            'article_slider_type' => [null, 'article_slider_type'],
            'selected_articles' => [null, 'articles', 'article_support'],
            'selected_variants' => [null, 'variants', 'article_support'],
            'article_slider_category' => [null, 'category'],
            'article_slider_stream' => [null, 'product_stream'],
            'article_slider_max_number' => [null, 'article_slider_max_number', 'article_slider_max_number_support'],
            'article_slider_title' => [null, 'slider_title'],
            'article_slider_arrows' => [null, 'slider_arrows'],
            'article_slider_scrollspeed' => [null, 'slider_scrollspeed', 'slider_milliseconds'],
            'article_slider_rotation' => [null, 'slider_rotation'],
            'article_slider_rotatespeed' => [null, 'slider_rotatespeed', 'slider_milliseconds'],
            'no_border' => self::NO_BORDER,
        ],
        'emotion-components-html-video' => [
            'videoMode' => [null, 'video_mode', 'video_mode_support'],
            'webm_video' => [null, 'video_webm', 'video_file_support'],
            'ogg_video' => [null, 'video_ogg', 'video_file_support'],
            'h264_video' => [null, 'video_mp4', 'video_file_support'],
            'fallback_picture' => [null, 'video_picture', 'video_picture_support'],
            'html_text' => [null, 'video_text'],
            'autoplay' => [null, 'video_autoplay'],
            'autobuffer' => [null, 'video_preload', 'video_preload_support'],
            'controls' => [null, 'video_controls', 'video_controls_support'],
            'loop' => [null, 'video_loop'],
            'muted' => [null, 'video_muted'],
            'scale' => [null, 'video_zoom', 'video_zoom_support'],
            'overlay' => [null, 'video_overlay', 'video_overlay_support'],
            'originTop' => [null, 'video_origin_top', 'video_origin_top_support'],
            'originLeft' => [null, 'video_origin_left', 'video_origin_left_support'],
        ],
        'emotion-components-content-type' => [
            'content_type' => ['content_type', 'content_type'],
            'mode' => [null, 'content_type_mode', 'content_type_mode_support'],
            'ids' => [null, 'content_type_entries'],
        ],
        'emotion-components-iframe' => [
            'iframe_url' => [null, 'iframe_url', 'iframe_url_support'],
        ],
        'emotion-components-html-code' => [
            'javascript' => [null, 'code_javascript', 'code_support'],
            'smarty' => [null, 'code_smarty', 'code_support'],
        ],
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly Shopware_Components_Snippet_Manager $snippets,
        private readonly EmotionFieldMapper $mapper,
        private readonly ElementDefinitions $definitions,
    ) {
    }

    /**
     * All elements in the order of their installation, also those of inactive plugins: shopping worlds can contain them.
     *
     * @param mixed $locale locale of the backend user (identity of the session)
     *
     * @return list<array<string, mixed>> each with the form of its fields (EmotionFieldMapper) and what its plugin says about it (ElementDefinitions)
     */
    public function all(mixed $locale): array
    {
        $text = $this->texts($locale);
        $fields = [];
        foreach ($this->connection->fetchAllAssociative('SELECT * FROM s_library_component_field ORDER BY componentID, `position`, id') as $row) {
            $fields[(int) $row['componentID']][] = $row;
        }

        return array_map(
            fn (array $row): array => $this->definitions->describe($this->mapper->describe(self::present($row, $fields[(int) $row['id']] ?? [], $text), $text)),
            $this->connection->fetchAllAssociative(
                'SELECT c.id, c.name, c.x_type, c.cls, c.pluginID, p.name AS plugin_name, p.label AS plugin_label, p.active AS plugin_active
                 FROM s_library_component c LEFT JOIN s_core_plugins p ON p.id = c.pluginID ORDER BY c.id'
            )
        );
    }

    /**
     * @param array<string, mixed>                    $row
     * @param list<array<string, mixed>>              $fields
     * @param Closure(string, string, string): string $text   text snippet by namespace, name and the text without one
     *
     * @return Component
     */
    public static function present(array $row, array $fields, Closure $text): array
    {
        $xType = (string) $row['x_type'];
        $name = (string) $row['name'];
        $key = strtolower(str_replace(' ', '_', $name));

        return [
            'id' => (int) $row['id'],
            'xType' => $xType,
            // The core and plugins of older versions store the name of the snippet
            'name' => $text('backend/emotion/view/detail', $key, isset(self::SNIPPETS[$xType]) ? $text(self::OWN_NAMESPACE, $key, $name) : $name),
            'cls' => (string) $row['cls'],
            'plugin' => ($row['pluginID'] ?? null) === null ? null : [
                'name' => (string) ($row['plugin_name'] ?? ''),
                'label' => (string) ($row['plugin_label'] ?? ''),
                'active' => (bool) ($row['plugin_active'] ?? false),
            ],
            'fields' => array_map(static fn (array $field): array => self::field($field, self::SNIPPETS[$xType][(string) $field['name']] ?? null, $text), $fields),
        ];
    }

    /**
     * @param array<string, mixed>                              $row
     * @param array{0: string|null, 1: string, 2?: string}|null $snippet
     * @param Closure(string, string, string): string           $text
     *
     * @return Field
     */
    private static function field(array $row, ?array $snippet, Closure $text): array
    {
        $label = (string) $row['field_label'];
        $support = (string) $row['support_text'];
        $help = [(string) $row['help_title'], (string) $row['help_text']];
        if ($snippet !== null) {
            // Without a snippet the core has filler or a text in German only
            $help = ['', ''];
            $namespace = $snippet[0] === null ? self::OWN_NAMESPACE : self::NAMESPACE . $snippet[0];
            $label = $text($namespace, $snippet[1], $label !== '' ? $label : (string) $row['name']);
            $support = isset($snippet[2]) ? $text($namespace, $snippet[2], $support) : '';
        }

        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'xType' => (string) $row['x_type'],
            'valueType' => (string) $row['value_type'],
            'label' => $label !== '' ? $label : (string) $row['name'],
            'supportText' => $support,
            'helpTitle' => $help[0],
            'helpText' => $help[1],
            'defaultValue' => (string) $row['default_value'],
            'required' => (int) $row['allow_blank'] === 0,
            'translatable' => (bool) $row['translatable'],
            'position' => $row['position'] !== null ? (int) $row['position'] : null,
            'store' => (string) $row['store'],
            'displayField' => (string) $row['display_field'],
            'valueField' => (string) $row['value_field'],
        ];
    }

    /**
     * @return Closure(string, string, string): string
     */
    private function texts(mixed $locale): Closure
    {
        if ($locale instanceof Locale) {
            $this->snippets->setLocale($locale);
        }

        return function (string $namespace, string $name, string $default): string {
            $text = $this->snippets->getNamespace($namespace)->get($name);

            return \is_string($text) && $text !== '' ? $text : $default;
        };
    }
}
