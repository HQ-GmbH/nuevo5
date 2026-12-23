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

use Nuevo5\AdminApi\Emotion\ComponentLibrary;
use Nuevo5\AdminApi\Emotion\EmotionFieldMapper;
use Nuevo5\AdminApi\Entity\ContentTypes;
use Nuevo5\AdminApi\Form\FieldCondition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\ContentTypeBundle\Services\TypeProvider;
use Shopware\Bundle\ContentTypeBundle\Structs\Type;

/**
 * Forms of the elements of a shopping world (docs/backend/emotion-elements-content.md). The cases of
 * admin-app/tests/fixtures/shared/emotion-values.json are for the new backend as well.
 */
class EmotionFieldMapperTest extends TestCase
{
    private const DEFAULTS = [
        'emotion-components-banner' => ['bannerPosition' => 'center', 'bannerMapping' => [], 'file' => null, 'banner_link_target' => null],
        'emotion-components-article-slider' => ['article_slider_max_number' => 25, 'article_slider_scrollspeed' => 500, 'article_slider_rotatespeed' => 5000, 'selected_articles' => []],
        'emotion-components-manufacturer-slider' => ['manufacturer_slider_scrollspeed' => 500, 'manufacturer_slider_rotatespeed' => 5000],
        'emotion-components-banner-slider' => ['banner_slider_scrollspeed' => 500, 'banner_slider_rotatespeed' => 5000, 'banner_slider_arrows' => false],
        'emotion-components-blog' => ['entry_amount' => 1],
        'emotion-components-html-video' => ['scale' => 1.0, 'originLeft' => 50, 'originTop' => 50, 'overlay' => 'rgba(0, 0, 0, .2)', 'autoplay' => true, 'muted' => true],
        'emotion-components-youtube' => ['video_hd' => false, 'video_related' => false, 'video_start' => null, 'preview_image' => null],
    ];

    public function testEveryFieldOfTheCoreHasAForm(): void
    {
        $components = $this->core();
        static::assertCount(13, $components);
        foreach ($components as $xType => $component) {
            static::assertSame(['minCols' => 1, 'minRows' => 1, 'maxCols' => null, 'maxRows' => null, 'known' => false], $component['limits']);
            $forms = $this->forms($component);
            static::assertCount(\count($component['fields']), $forms, $xType);
            FieldCondition::assertValid($forms);
            foreach ($forms as $form) {
                static::assertNotSame('', $form['label']);
                static::assertTrue($form['type'] !== 'boolean' || $form['required'] === false, $form['name']);
            }
        }
    }

    public function testDefaultsOfTheExtJsForms(): void
    {
        $components = $this->core();
        foreach (self::DEFAULTS as $xType => $defaults) {
            $actual = array_column($this->forms($components[$xType]), 'default', 'name');
            foreach ($defaults as $name => $default) {
                static::assertSame($default, $actual[$name], $xType . ' ' . $name);
            }
        }
    }

    public function testTypesOfTheCore(): void
    {
        $components = $this->core();
        $banner = array_column($this->forms($components['emotion-components-banner']), null, 'name');
        static::assertSame(['accept' => 'any', 'albumId' => -3, 'store' => 'path', 'allowExternal' => false], $banner['file']['media']);
        static::assertSame(['json', 'banner-areas', false], [$banner['bannerMapping']['type'], $banner['bannerMapping']['format'], $banner['bannerMapping']['required']]);
        static::assertCount(10, $banner['bannerPosition']['options']);
        static::assertSame(['_top', '_blank'], array_column($banner['banner_link_target']['options'], 'value'));

        $slider = array_column($this->forms($components['emotion-components-article-slider']), null, 'name');
        static::assertSame(['article', 'number', true, true, 100], [$slider['selected_articles']['entity']['type'], $slider['selected_articles']['entity']['key'], $slider['selected_articles']['entity']['sortable'], $slider['selected_articles']['multiple'], $slider['selected_articles']['maxItems']]);
        static::assertSame('product-stream', $slider['article_slider_stream']['entity']['type']);

        $blog = array_column($this->forms($components['emotion-components-blog']), null, 'name');
        static::assertEquals((object) ['blog' => true], $blog['blog_entry_selection']['entity']['filter']);
        $teaser = array_column($this->forms($components['emotion-components-category-teaser']), null, 'name');
        static::assertEquals((object) [], $teaser['category_selection']['entity']['filter']);

        $code = $this->forms($components['emotion-components-html-code']);
        static::assertSame([['textarea', true], ['textarea', true]], array_map(static fn (array $form): array => [$form['type'], $form['code']], $code));
        $video = array_column($this->forms($components['emotion-components-html-video']), null, 'name');
        static::assertTrue($video['fallback_picture']['media']['allowExternal']);
        static::assertSame(['integer', 0.0, 100.0], [$video['originTop']['type'], $video['originTop']['min'], $video['originTop']['max']]);
        static::assertSame('float', $video['scale']['type']);

        // Preset for new elements, whereas the stored value of an element is read as it is
        $youtube = array_column($this->forms($components['emotion-components-youtube']), null, 'name');
        static::assertTrue($youtube['load_video_on_confirmation']['default']);
        static::assertFalse(EmotionFieldMapper::read($youtube['load_video_on_confirmation'], '0')['value']);
    }

    /**
     * @param array<string, mixed> $raw
     * @param list<string>         $missing
     */
    #[DataProvider('required')]
    public function testRequiredFields(string $xType, array $raw, array $missing): void
    {
        static::assertSame($missing, EmotionFieldMapper::missing($this->forms($this->core()[$xType]), $raw));
    }

    /**
     * @return iterable<string, array{0: string, 1: array<string, mixed>, 2: list<string>}>
     */
    public static function required(): iterable
    {
        yield 'article without a type' => ['emotion-components-article', [], ['article_type']];
        yield 'selected article' => ['emotion-components-article', ['article_type' => 'selected_article'], ['article']];
        yield 'selected variant' => ['emotion-components-article', ['article_type' => 'selected_variant', 'article' => 'N5-1'], ['variant']];
        yield 'newest article' => ['emotion-components-article', ['article_type' => 'newcomer'], ['article_category']];
        yield 'article with all values' => ['emotion-components-article', ['article_type' => 'topseller', 'article_category' => '3'], []];
        $speed = ['article_slider_max_number' => '25', 'article_slider_scrollspeed' => '500', 'article_slider_rotatespeed' => '5000'];
        yield 'slider with a stream' => ['emotion-components-article-slider', $speed + ['article_slider_type' => 'product_stream'], ['article_slider_stream']];
        yield 'slider with articles' => ['emotion-components-article-slider', $speed + ['article_slider_type' => 'selected_article', 'selected_articles' => ''], ['selected_articles']];
        yield 'slider with articles needs no number' => ['emotion-components-article-slider', ['article_slider_type' => 'selected_article', 'selected_articles' => '|N5-1|', 'article_slider_max_number' => ''] + $speed, []];
        yield 'slider without a number' => ['emotion-components-article-slider', ['article_slider_type' => 'newcomer', 'article_slider_category' => '3', 'article_slider_max_number' => ''] + $speed, ['article_slider_max_number']];
        yield 'teaser with an image' => ['emotion-components-category-teaser', ['image_type' => 'selected_image', 'category_selection' => '3'], ['image']];
        yield 'teaser with an image of an article' => ['emotion-components-category-teaser', ['image_type' => 'random_article_image', 'category_selection' => '3'], []];
        yield 'content type with a selection' => ['emotion-components-content-type', ['content_type' => 'recipe', 'mode' => '2'], ['ids']];
        yield 'content type, newest first' => ['emotion-components-content-type', ['content_type' => 'recipe', 'mode' => '0'], []];
        yield 'banner' => ['emotion-components-banner', ['bannerPosition' => ''], ['file']];
        yield 'value that cannot be read' => ['emotion-components-blog', ['entry_amount' => 'x', 'blog_entry_selection' => '3'], []];
        yield 'slider without images' => ['emotion-components-banner-slider', ['banner_slider' => [], 'banner_slider_scrollspeed' => '1', 'banner_slider_rotatespeed' => '1'], ['banner_slider']];
    }

    /**
     * @param array<string, mixed> $case
     */
    #[DataProvider('values')]
    public function testReadsRawValues(array $case): void
    {
        $form = ['name' => 'field'] + $case['form'];
        static::assertSame(['readable' => $case['readable'], 'value' => $case['value'] ?? null], EmotionFieldMapper::read($form, $case['raw']));
        if ($case['readable']) {
            // What the backend writes for the value means the same
            static::assertSame($case['value'], EmotionFieldMapper::read($form, $case['written'])['value']);
        } else {
            static::assertNotNull(EmotionFieldMapper::check($form, $case['raw']));
            static::assertNull(EmotionFieldMapper::check($form, $case['raw'], $case['raw']), 'an unchanged value stays');
        }
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>}>
     */
    public static function values(): iterable
    {
        $cases = json_decode((string) file_get_contents(__DIR__ . '/../../../../admin-app/tests/fixtures/shared/emotion-values.json'), true, 512, JSON_THROW_ON_ERROR);
        foreach (\is_array($cases) ? $cases : [] as $case) {
            yield $case['name'] => [$case];
        }
    }

    #[DataProvider('checks')]
    public function testChecksRawValues(string $xType, string $field, mixed $raw, ?string $error, mixed $stored = null): void
    {
        $forms = array_column($this->forms($this->core()[$xType]), null, 'name');
        static::assertSame($error, EmotionFieldMapper::check($forms[$field], $raw, $stored));
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: mixed, 3: string|null, 4?: mixed}>
     */
    public static function checks(): iterable
    {
        $rows = static fn (int $count): array => array_fill(0, $count, ['path' => 'media/image/a.jpg']);
        yield 'number instead of text' => ['emotion-components-blog', 'entry_amount', 5, 'type'];
        yield 'too small' => ['emotion-components-blog', 'entry_amount', '0', 'min'];
        yield 'too large' => ['emotion-components-html-video', 'originTop', '101', 'max'];
        yield 'fraction' => ['emotion-components-html-video', 'originTop', '50.5', 'type'];
        yield 'old fraction' => ['emotion-components-html-video', 'originTop', '50.5', null, '50.5'];
        yield 'decimal number' => ['emotion-components-html-video', 'scale', '1.25', null];
        yield 'choice' => ['emotion-components-article', 'article_type', 'other', 'option'];
        yield 'emoji' => ['emotion-components-html-element', 'text', "\u{1F600}", 'characters'];
        yield 'bytes, not characters' => ['emotion-components-html-element', 'text', str_repeat('ä', 40000), 'length'];
        yield 'long text' => ['emotion-components-html-element', 'text', str_repeat('a', 65535), null];
        yield 'address' => ['emotion-components-iframe', 'iframe_url', 'https://example.org/', null];
        yield 'path' => ['emotion-components-iframe', 'iframe_url', '/page', null];
        yield 'script as address' => ['emotion-components-iframe', 'iframe_url', 'javascript:alert(1)', 'format'];
        yield 'old address' => ['emotion-components-iframe', 'iframe_url', 'example.org', null, 'example.org'];
        yield 'link of a banner' => ['emotion-components-banner', 'link', '/angebote', null];
        yield 'banner without a link' => ['emotion-components-banner', 'link', '', null, '/angebote'];
        yield 'order number as link of a banner' => ['emotion-components-banner', 'link', 'SW1', 'format'];
        yield 'old link of a banner' => ['emotion-components-banner', 'link', 'SW1', null, 'SW1'];
        yield 'video' => ['emotion-components-youtube', 'video_id', 'aBc_d-12345', null];
        yield 'address of a video' => ['emotion-components-youtube', 'video_id', 'https://example.org/watch?v=aBc_d-12345', 'format'];
        yield 'color' => ['emotion-components-html-video', 'overlay', '#a1b2c3', null];
        yield 'color with a declaration' => ['emotion-components-html-video', 'overlay', 'red; position: fixed', 'format'];
        yield 'medium with a script' => ['emotion-components-html-video', 'webm_video', 'javascript:x', 'invalid'];
        yield 'empty value' => ['emotion-components-blog', 'entry_amount', null, null, '5'];
        yield 'rows as text' => ['emotion-components-banner-slider', 'banner_slider', '[]', 'type'];
        yield 'rows that are no objects' => ['emotion-components-banner-slider', 'banner_slider', ['a'], 'type'];
        yield 'many rows' => ['emotion-components-banner-slider', 'banner_slider', $rows(101), 'too_many'];
        yield 'old list with many rows, shorter now' => ['emotion-components-banner-slider', 'banner_slider', $rows(101), null, $rows(120)];
        yield 'many articles' => ['emotion-components-article-slider', 'selected_articles', '|' . implode('|', range(1, 101)) . '|', 'too_many'];
        yield 'article twice' => ['emotion-components-article-slider', 'selected_articles', '|N5-1|N5-1|', null];
    }

    public function testFieldsOfPlugins(): void
    {
        $component = $this->component('example-element', [
            ['headline', 'textfield'], ['size', 'numberfield', ['default_value' => '1.5']], ['day', 'datefield', ['default_value' => '2026-12-24']], ['hour', 'timefield', ['default_value' => '08:30']],
            ['picture', 'mediafield'], ['article', 'emotion-components-fields-article'], ['shop', 'combobox', ['store' => 'base.Shop']], ['group', 'combobox', ['store' => 'Shopware.apps.Base.store.CustomerGroup', 'value_field' => 'key']],
            ['own', 'combobox', ['store' => 'Shopware.apps.Example.store.Own']], ['none', 'combobox'], ['tree', 'example-tree'], ['rows', 'hidden', ['value_type' => 'json']],
            ['note', 'displayfield', ['default_value' => 'Text']], ['secret', 'hidden'],
            ['side', 'radiofield', ['default_value' => 'left', 'support_text' => 'Left']], ['side', 'radiofield', ['default_value' => 'right', 'support_text' => 'Right']],
        ]);
        $fields = $component['fields'];
        $byName = array_column(\array_slice($fields, 0, 15), null, 'name');
        foreach (['headline' => 'text', 'size' => 'float', 'day' => 'date', 'hour' => 'time', 'picture' => 'media', 'article' => 'entity', 'shop' => 'entity', 'group' => 'entity', 'note' => 'text', 'secret' => 'text', 'side' => 'select'] as $name => $type) {
            static::assertSame($type, $byName[$name]['form']['type'], $name);
            static::assertNull($byName[$name]['reason']);
        }
        static::assertSame([1.5, '2026-12-24', '08:30:00', 'Text'], [$byName['size']['form']['default'], $byName['day']['form']['default'], $byName['hour']['form']['default'], $byName['note']['form']['default']]);
        static::assertSame(['customer-group', 'number'], [$byName['group']['form']['entity']['type'], $byName['group']['form']['entity']['key']]);
        foreach (['own' => 'unknown_store', 'none' => 'invalid_store', 'tree' => 'unknown_type', 'rows' => 'unknown_type'] as $name => $reason) {
            static::assertSame([null, $reason], [$byName[$name]['form'], $byName[$name]['reason']], $name);
        }
        static::assertSame([true, false], [$byName['note']['form']['readOnly'], $byName['note']['form']['required']]);
        static::assertSame([true, true], [$byName['secret']['form']['readOnly'], $byName['secret']['form']['hidden']]);
        static::assertSame('readOnly', EmotionFieldMapper::check($byName['secret']['form'], 'new', 'old'));
        // A new element is sent with the presets of all its fields
        static::assertNull(EmotionFieldMapper::check($byName['note']['form'], 'Text'));
        static::assertSame('readOnly', EmotionFieldMapper::check($byName['note']['form'], 'Other'));
        static::assertSame('readOnly', EmotionFieldMapper::check($byName['note']['form'], 'Text', 'old'));

        static::assertSame([['value' => 'left', 'label' => 'Left', 'fieldId' => 15], ['value' => 'right', 'label' => 'Right', 'fieldId' => 16]], $byName['side']['form']['options']);
        static::assertSame('left', $byName['side']['form']['default']);
        static::assertSame([null, 'radio_group'], [$fields[15]['form'], $fields[15]['reason']]);
    }

    /**
     * A field of a plugin with a name of the core gets none of its rules.
     */
    public function testConditionsNeedTheirField(): void
    {
        $component = $this->component('emotion-components-article', [['article', 'emotion-components-fields-article']]);
        static::assertArrayNotHasKey('visibleWhen', $component['fields'][0]['form']);
        static::assertTrue($component['fields'][0]['form']['required']);
        $component = $this->component('example-element', [['article_type', 'textfield'], ['article', 'emotion-components-fields-article']]);
        static::assertArrayNotHasKey('visibleWhen', $component['fields'][1]['form']);
    }

    public function testEntriesOfTheChosenContentType(): void
    {
        $forms = $this->forms($this->core()['emotion-components-content-type']);
        $byName = array_column($forms, null, 'name');
        static::assertSame([['value' => 'store_event', 'label' => 'Events', 'entityType' => 'content-type-store-event']], $byName['content_type']['options']);
        $resolved = array_column(EmotionFieldMapper::resolve($forms, ['content_type' => 'store_event']), null, 'name');
        static::assertSame('content-type-store-event', $resolved['ids']['entity']['type']);
        static::assertSame($forms, EmotionFieldMapper::resolve($forms, ['content_type' => 'other']));
    }

    /**
     * The tests of the designer build on the element types of the core and the same example.
     */
    public function testFixturesOfTheNewBackend(): void
    {
        $file = (string) file_get_contents(__DIR__ . '/../../../../admin-app/tests/fixtures/shared/emotion-components.json');
        $now = json_encode(array_values($this->core()), JSON_THROW_ON_ERROR);
        static::assertSame(json_decode($now, true, 512, JSON_THROW_ON_ERROR), json_decode($file, true, 512, JSON_THROW_ON_ERROR));
        static::assertJsonFileEqualsJsonFile(__DIR__ . '/fixtures/emotion.json', __DIR__ . '/../../../../admin-app/tests/fixtures/shared/emotion.json');
    }

    /**
     * @return array<string, array<string, mixed>> by x_type
     */
    private function core(): array
    {
        $components = [];
        foreach (CoreComponents::all() as ['component' => $row, 'fields' => $fields]) {
            $components[(string) $row['x_type']] = $this->describe($row, $fields);
        }

        return $components;
    }

    /**
     * @param list<array{0: string, 1: string, 2?: array<string, mixed>}> $fields name, x_type and other columns
     *
     * @return array<string, mixed>
     */
    private function component(string $xType, array $fields): array
    {
        $rows = [];
        foreach ($fields as $index => $field) {
            $rows[] = ($field[2] ?? []) + [
                'id' => $index + 1, 'name' => $field[0], 'x_type' => $field[1], 'value_type' => '', 'field_label' => 'Label', 'support_text' => '', 'help_title' => '',
                'help_text' => '', 'default_value' => '', 'allow_blank' => 0, 'translatable' => 0, 'position' => $index, 'store' => '', 'display_field' => '', 'value_field' => '',
            ];
        }

        return $this->describe(['id' => 1, 'name' => 'Example', 'x_type' => $xType, 'cls' => '', 'pluginID' => 5, 'plugin_name' => 'Example', 'plugin_label' => 'Example', 'plugin_active' => 1], $rows);
    }

    /**
     * @param array<string, mixed>       $row
     * @param list<array<string, mixed>> $fields
     *
     * @return array<string, mixed>
     */
    private function describe(array $row, array $fields): array
    {
        $type = new Type();
        $type->setName('Events')->setInternalName('store_event');
        $types = static::createStub(TypeProvider::class);
        $types->method('getTypes')->willReturn([$type]);
        $text = static fn (string $namespace, string $name, string $default): string => $default;

        return (new EmotionFieldMapper(new ContentTypes($types)))->describe(ComponentLibrary::present($row, $fields, $text), $text);
    }

    /**
     * @param array<string, mixed> $component
     *
     * @return list<array<string, mixed>>
     */
    private function forms(array $component): array
    {
        return array_values(array_filter(array_column($component['fields'], 'form'), \is_array(...)));
    }
}
