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

namespace Shopware\Tests\Unit\AdminApi\Emotion;

use Nuevo5\AdminApi\Emotion\EmotionFormat;

/**
 * Stored rows of an invented shopping world with the cases the format has to show, the source of fixtures/emotion.json.
 *
 * @phpstan-import-type Raw from EmotionFormat
 */
final class EmotionRows
{
    /**
     * @return Raw
     */
    public static function raw(): array
    {
        $viewports = [];
        $positions = [
            101 => ['xs' => [1, 1, 1, 4], 's' => [1, 1, 2, 4], 'm' => [1, 1, 2, 4], 'l' => [1, 1, 2, 4], 'xl' => [1, 1, 2, 4]],
            102 => ['xs' => [2, 1, 3, 4], 's' => [3, 1, 3, 4], 'm' => [3, 1, 3, 2], 'l' => [3, 1, 3, 2], 'xl' => [3, 1, 3, 2]],
            103 => ['xs' => [4, 1, 5, 4], 's' => [4, 1, 5, 4], 'm' => [3, 3, 4, 4], 'l' => [3, 3, 4, 4], 'xl' => [3, 3, 4, 4]],
            // Not shown on narrow screens
            104 => ['xs' => [1, 1, 1, 1, 0], 's' => [1, 1, 1, 1, 0], 'm' => [5, 1, 6, 4], 'l' => [5, 1, 6, 4], 'xl' => [5, 1, 6, 4]],
            // Old element with one view only
            105 => ['xl' => [7, 1, 7, 2]],
        ];
        foreach ($positions as $elementId => $views) {
            foreach ($views as $alias => $view) {
                $viewports[] = self::viewport(\count($viewports) + 1, $elementId, $alias, $view);
            }
        }
        // A second row of the same view: the first one applies
        $viewports[] = self::viewport(\count($viewports) + 1, 105, 'xl', [9, 1, 9, 4]);

        $slides = [
            ['position' => 0, 'path' => 'media/image/example-spring.jpg', 'mediaId' => 41, 'link' => '/spring', 'altText' => 'Blooming meadow', 'title' => 'Spring'],
            ['position' => 1, 'path' => 'media/image/example-summer.jpg', 'mediaId' => 42, 'link' => '', 'altText' => '', 'title' => '', 'pluginKey' => ['kept' => true]],
        ];
        $area = ['x' => 20, 'y' => '40', 'width' => 100, 'height' => 100, 'link' => '/offers', 'resizerIndex' => 0, 'linkLocation' => 'internal', 'title' => 'Offers', 'as_tooltip' => 0];
        $values = [];
        foreach ([
            [101, 3, 3, 'media/image/example-start.jpg'],
            [101, 3, 65, 'center'],
            [101, 3, 7, (string) json_encode([$area])],
            [101, 3, 47, '/offers'],
            [101, 3, 85, null],
            [102, 2, 4, "<h2>Welcome</h2>\r\n<p>{\$text}</p>"],
            [102, 2, 6, ''],
            [102, 2, 84, '1'],
            [103, 7, 20, (string) json_encode($slides)],
            [103, 7, 17, '500'],
            [103, 7, 15, 'false'],
            [104, 11, 36, 'selected_article'],
            [104, 11, 37, '|N5-1001|N5-1002|'],
            [104, 11, 38, '25'],
            [105, 10, 25, 'selected_manufacturers'],
            // Stored by an old version
            [105, 10, 27, 'null'],
            [106, 21, 501, 'First'],
            // The same field twice: the shop takes the last row
            [106, 21, 501, 'Countdown'],
            [106, 21, 502, '{broken'],
            [106, 21, 599, 'field that does not exist any more'],
            [107, 99, 700, 'x'],
        ] as $index => [$elementId, $componentId, $fieldId, $value]) {
            $values[] = ['id' => $index + 1, 'emotionID' => 12, 'elementID' => $elementId, 'componentID' => $componentId, 'fieldID' => $fieldId, 'value' => $value];
        }

        return [
            'emotion' => [
                'id' => 12, 'parent_id' => null, 'active' => 1, 'name' => 'Example start page', 'cols' => 4, 'cell_spacing' => 10,
                'cell_height' => 185, 'article_height' => 2, 'rows' => 20, 'valid_from' => '2026-12-01 00:00:00', 'valid_to' => null,
                'userID' => 1, 'show_listing' => 0, 'is_landingpage' => 0, 'seo_title' => '', 'seo_keywords' => '', 'seo_description' => '',
                'create_date' => '2026-12-01 09:00:00', 'modified' => '2026-12-22 10:00:00', 'template_id' => 1, 'device' => '0,1,2,3,4',
                'fullscreen' => 0, 'mode' => 'fluid', 'position' => 1, 'preview_id' => null, 'preview_secret' => null,
                'customer_stream_ids' => '|4|', 'replacement' => null, 'listing_visibility' => 'only_start',
            ],
            'elements' => [
                self::element(101, 3, [1, 1, 2, 4], 'example-class'),
                self::element(102, 2, [3, 1, 3, 2]),
                self::element(103, 7, [3, 3, 4, 4], ''),
                self::element(104, 11, [5, 1, 6, 4]),
                self::element(105, 10, [7, 1, 7, 2]),
                self::element(106, 21, [7, 3, 7, 4]),
                // Its component was removed with a plugin
                self::element(107, 99, [6, 1, 6, 1]),
            ],
            'viewports' => $viewports,
            'values' => $values,
            'categoryIds' => [3],
            'shopIds' => [],
            'attributes' => ['id' => 1, 'emotionID' => 12, 'example_text' => null],
            'xTypes' => [
                2 => 'emotion-components-html-element', 3 => 'emotion-components-banner', 7 => 'emotion-components-banner-slider',
                10 => 'emotion-components-manufacturer-slider', 11 => 'emotion-components-article-slider', 21 => 'example-countdown',
            ],
            'fields' => [
                3 => self::field('file', 'mediaselectionfield', 3),
                4 => self::field('text', 'tinymce', 4),
                6 => self::field('cms_title', 'textfield', 6),
                7 => self::field('bannerMapping', 'hidden', 7, true),
                15 => self::field('banner_slider_arrows', 'checkbox', 15),
                17 => self::field('banner_slider_scrollspeed', 'numberfield', 17),
                20 => self::field('banner_slider', 'hidden', 20, true),
                25 => self::field('manufacturer_type', 'emotion-components-fields-manufacturer-type', 25),
                27 => self::field('selected_manufacturers', 'hidden', 27, true),
                36 => self::field('article_slider_type', 'emotion-components-fields-article-slider-type', 36),
                37 => self::field('selected_articles', 'hidden', 100),
                38 => self::field('article_slider_max_number', 'numberfield', 39),
                47 => self::field('link', 'textfield', 47),
                65 => self::field('bannerPosition', 'hidden', null),
                84 => self::field('needsNoStyling', 'checkbox', 10),
                85 => self::field('title', 'textfield', 50),
                501 => self::field('headline', 'textfield', 1),
                502 => self::field('steps', 'hidden', 2, true),
            ],
        ];
    }

    /**
     * @return array<int, list<int>>
     */
    public static function translatedShops(): array
    {
        return [102 => [2]];
    }

    /**
     * @param array{int, int, int, int} $place
     *
     * @return array<string, mixed>
     */
    private static function element(int $id, int $componentId, array $place, ?string $cssClass = null): array
    {
        return [
            'id' => $id, 'emotionID' => 12, 'componentID' => $componentId, 'start_row' => $place[0], 'start_col' => $place[1],
            'end_row' => $place[2], 'end_col' => $place[3], 'css_class' => $cssClass,
        ];
    }

    /**
     * @param array{0: int, 1: int, 2: int, 3: int, 4?: int} $view
     *
     * @return array<string, mixed>
     */
    private static function viewport(int $id, int $elementId, string $alias, array $view): array
    {
        return [
            'id' => $id, 'elementID' => $elementId, 'emotionID' => 12, 'alias' => $alias, 'start_row' => $view[0], 'start_col' => $view[1],
            'end_row' => $view[2], 'end_col' => $view[3], 'visible' => $view[4] ?? 1,
        ];
    }

    /**
     * @return array{name: string, xType: string, json: bool, position: int|null}
     */
    private static function field(string $name, string $xType, ?int $position, bool $json = false): array
    {
        return ['name' => $name, 'xType' => $xType, 'json' => $json, 'position' => $position];
    }
}
