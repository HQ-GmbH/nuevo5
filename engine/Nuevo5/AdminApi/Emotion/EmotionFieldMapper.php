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
use Nuevo5\AdminApi\Entity\ContentTypes;
use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\AdminApi\Form\ConfigValueFormat;
use Nuevo5\AdminApi\Form\FieldCondition;
use Nuevo5\AdminApi\Form\FieldValidator;
use Nuevo5\AdminApi\Translation\TranslationStore;

/**
 * Turns the fields of the elements of a shopping world into the field descriptions of the new backend (format of
 * ConfigFieldMapper) and checks raw values against them (docs/backend/emotion-elements-content.md).
 *
 * Core elements are recognized by x_type and their fields by name, never by id or label. Most presets of the core
 * exist in its Ext JS forms only, so they are here. Code of a form or a store is never run: what cannot be shown has
 * "form" null and a reason.
 *
 * @phpstan-import-type Component from ComponentLibrary
 * @phpstan-import-type Field from ComponentLibrary
 *
 * @phpstan-type Form array<string, mixed>
 */
final class EmotionFieldMapper
{
    /**
     * List of rows; the element has its own form for it, named by "format"
     */
    public const TYPE_JSON = 'json';

    public const REASON_UNKNOWN_TYPE = 'unknown_type';
    public const REASON_UNKNOWN_STORE = 'unknown_store';
    public const REASON_INVALID_STORE = 'invalid_store';
    /**
     * Another choice of the radio group that the first field of the same name describes
     */
    public const REASON_RADIO_GROUP = 'radio_group';

    /**
     * Limits of an element without a definition of its own
     */
    private const LIMITS = ['minCols' => 1, 'minRows' => 1, 'maxCols' => null, 'maxRows' => null, 'known' => false];

    private const TYPES = [
        'textfield' => ConfigFieldMapper::TYPE_TEXT,
        'nourl' => ConfigFieldMapper::TYPE_TEXT,
        'textarea' => ConfigFieldMapper::TYPE_TEXTAREA,
        'textareafield' => ConfigFieldMapper::TYPE_TEXTAREA,
        'codemirrorfield' => ConfigFieldMapper::TYPE_TEXTAREA,
        'htmleditor' => ConfigFieldMapper::TYPE_HTML,
        'tinymce' => ConfigFieldMapper::TYPE_HTML,
        // Elements of plugins may store decimals, the field has no setting for it
        'numberfield' => ConfigFieldMapper::TYPE_FLOAT,
        'checkbox' => ConfigFieldMapper::TYPE_BOOLEAN,
        'checkboxfield' => ConfigFieldMapper::TYPE_BOOLEAN,
        'datefield' => ConfigFieldMapper::TYPE_DATE,
        'timefield' => ConfigFieldMapper::TYPE_TIME,
        'mediaselectionfield' => ConfigFieldMapper::TYPE_MEDIA,
        'mediatextfield' => ConfigFieldMapper::TYPE_MEDIA,
        'mediafield' => ConfigFieldMapper::TYPE_MEDIA,
        'displayfield' => ConfigFieldMapper::TYPE_TEXT,
        'hidden' => ConfigFieldMapper::TYPE_TEXT,
        'hiddenfield' => ConfigFieldMapper::TYPE_TEXT,
    ];

    /**
     * Selection fields of the core that store records, also used by plugins: entity type and what is stored
     */
    private const ENTITIES = [
        'emotion-components-fields-article' => ['article', 'number'],
        'emotion-components-fields-variant' => ['variant', 'number'],
        'emotion-components-fields-category-selection' => ['category', 'id'],
        'productstreamselection' => ['product-stream', 'id'],
    ];

    /**
     * Selection fields of the core with fixed choices: value => [snippet file, snippet, text without snippet]
     */
    private const CHOICES = [
        'emotion-components-fields-article-type' => [
            'selected_article' => ['article', 'article/store/selected_article', 'Selected product'],
            'selected_variant' => ['article', 'article/store/selected_variant', 'Selected variant'],
            'newcomer' => [null, 'article_newcomer', 'Newcomer item'],
            'topseller' => [null, 'article_topseller', 'Top seller item'],
            'random_article' => [null, 'article_random', 'Random item'],
        ],
        'emotion-components-fields-article-slider-type' => [
            'selected_article' => ['article_slider_type', 'article_slider_type/store/selected_article', 'Selected products'],
            'selected_variant' => ['article_slider_type', 'article_slider_type/store/selected_variant', 'Selected variants'],
            'newcomer' => [null, 'articles_newcomer', 'Newer items'],
            'topseller' => [null, 'articles_topseller', 'Top selling items'],
            'price_asc' => ['article_slider_type', 'article_slider_type/store/price_asc', 'Price (low to high)'],
            'price_desc' => ['article_slider_type', 'article_slider_type/store/price_desc', 'Price (high to low)'],
            'product_stream' => ['article_slider_type', 'article_slider_type/store/product_stream', 'Product stream'],
            'random_product' => ['article_slider_type', 'article_slider_type/store/random_product', 'Random products'],
        ],
        'emotion-components-fields-category-image-type' => [
            'selected_image' => ['category_image_type', 'article/store/selected_image', 'Selected image'],
            'random_article_image' => [null, 'category_image_random', 'Random item'],
        ],
        'emotion-components-fields-manufacturer-type' => [
            'manufacturers_by_cat' => ['manufacturer_type', 'manufacturer_type/store/manufacturer_by_cat', 'Manufacturer by category'],
            'selected_manufacturers' => ['manufacturer_type', 'manufacturer_type/store/selected_manufacturers', 'Selected manufacturers'],
        ],
        'emotion-components-fields-video-mode' => [
            'scale' => ['video', 'video/store/scaleable', 'Scaleable'],
            'cover' => ['video', 'video/store/fill', 'Fill'],
            'stretch' => ['video', 'video/store/stretch', 'Stretch'],
        ],
        'emotion-components-fields-link-target' => [
            '_top' => ['banner', 'targetTop', 'Same window'],
            '_blank' => ['banner', 'targetBlank', 'New window'],
        ],
        'emotion-components-fields-category-slider-select' => [
            'horizontal' => ['slider_select', 'article/store/horizontal_slider', 'Horizontal slider'],
            'vertical' => ['slider_select', 'article/store/vertical_slider', 'Vertical slider'],
        ],
        self::CONTENT_TYPE_MODE => [
            '0' => ['content_type', 'mode/0', 'Newest first'],
            '1' => ['content_type', 'mode/1', 'Random'],
            '2' => ['content_type', 'mode/2', 'Selected'],
        ],
        self::BANNER_POSITION => [
            'top left' => [null, 'top_left', 'Top left'],
            'top center' => [null, 'top_center', 'Top centre'],
            'top right' => [null, 'top_right', 'Top right'],
            'center left' => [null, 'center_left', 'Centre left'],
            'center' => [null, 'center', 'Centre'],
            'center right' => [null, 'center_right', 'Centre right'],
            'bottom left' => [null, 'bottom_left', 'Bottom left'],
            'bottom center' => [null, 'bottom_center', 'Bottom centre'],
            'bottom right' => [null, 'bottom_right', 'Bottom right'],
            '' => [null, 'banner_position_none', 'None (vector graphics)'],
        ],
    ];

    private const CONTENT_TYPE_MODE = 'Shopware.apps.Emotion.store.ContentTypeMode';
    private const BANNER_POSITION = 'bannerPosition';
    private const CONTENT_TYPE_SELECTION = 'shopware-form-field-content-type-selection';

    /**
     * What the database does not say about the core elements, by x_type and field. "when" is a condition under which
     * the field is shown and required: [field, value or list of values]. "integer" replaces the general number type.
     */
    private const CORE = [
        'emotion-components-html-element' => [],
        'emotion-components-html-code' => [],
        'emotion-components-iframe' => [
            'iframe_url' => ['format' => 'url'],
        ],
        'emotion-components-youtube' => [
            'video_id' => ['format' => 'youtube-id'],
            'video_start' => ['integer' => true, 'min' => 0],
            'video_end' => ['integer' => true, 'min' => 0],
            // Only for new elements: the shop reads the stored value
            'load_video_on_confirmation' => ['default' => true],
            // Required in the database, but the template of the shop does without it
            'preview_image' => ['required' => false],
        ],
        'emotion-components-html-video' => [
            'scale' => ['default' => 1.0, 'min' => 0],
            'originLeft' => ['integer' => true, 'default' => 50, 'min' => 0, 'max' => 100],
            'originTop' => ['integer' => true, 'default' => 50, 'min' => 0, 'max' => 100],
            'overlay' => ['format' => 'css-color'],
        ],
        'emotion-components-banner' => [
            'file' => ['albumId' => -3],
            'bannerPosition' => ['choices' => self::BANNER_POSITION, 'default' => 'center', 'required' => false],
            'link' => ['format' => 'banner-link'],
            'bannerMapping' => ['format' => 'banner-areas', 'required' => false],
        ],
        'emotion-components-banner-slider' => [
            'banner_slider_scrollspeed' => ['integer' => true, 'default' => 500, 'min' => 0],
            'banner_slider_rotatespeed' => ['integer' => true, 'default' => 5000, 'min' => 0],
            'banner_slider' => ['format' => 'banner-slides'],
        ],
        'emotion-components-article' => [
            'article' => ['when' => ['article_type', 'selected_article']],
            'variant' => ['when' => ['article_type', 'selected_variant']],
            'article_category' => ['when' => ['article_type', ['newcomer', 'topseller', 'random_article']]],
        ],
        'emotion-components-article-slider' => [
            'selected_articles' => ['entities' => ['article', 'number'], 'when' => ['article_slider_type', 'selected_article']],
            'selected_variants' => ['entities' => ['variant', 'number'], 'when' => ['article_slider_type', 'selected_variant']],
            'article_slider_stream' => ['when' => ['article_slider_type', 'product_stream']],
            'article_slider_category' => ['when' => ['article_slider_type', ['newcomer', 'topseller', 'price_asc', 'price_desc', 'random_product']]],
            // Selected articles are all shown
            'article_slider_max_number' => ['integer' => true, 'default' => 25, 'min' => 1, 'when' => ['article_slider_type', ['newcomer', 'topseller', 'price_asc', 'price_desc', 'random_product', 'product_stream']]],
            'article_slider_scrollspeed' => ['integer' => true, 'default' => 500, 'min' => 0],
            'article_slider_rotatespeed' => ['integer' => true, 'default' => 5000, 'min' => 0],
        ],
        'emotion-components-category-teaser' => [
            'image' => ['when' => ['image_type', 'selected_image']],
        ],
        'emotion-components-manufacturer-slider' => [
            'manufacturer_category' => ['when' => ['manufacturer_type', 'manufacturers_by_cat']],
            'selected_manufacturers' => ['format' => 'manufacturers', 'when' => ['manufacturer_type', 'selected_manufacturers']],
            'manufacturer_slider_scrollspeed' => ['integer' => true, 'default' => 500, 'min' => 0],
            'manufacturer_slider_rotatespeed' => ['integer' => true, 'default' => 5000, 'min' => 0],
        ],
        'emotion-components-blog' => [
            'entry_amount' => ['integer' => true, 'default' => 1, 'min' => 1],
            'blog_entry_selection' => ['filter' => ['blog' => true]],
        ],
        'emotion-components-content-type' => [
            // The type of the records depends on the chosen content type, see resolve()
            'ids' => ['entities' => ['content-type', 'id'], 'entityTypeFrom' => 'content_type', 'when' => ['mode', '2']],
        ],
    ];

    public function __construct(private readonly ContentTypes $contentTypes)
    {
    }

    public static function isCore(string $xType): bool
    {
        return isset(self::CORE[$xType]);
    }

    /**
     * Description of a field without its type.
     *
     * @param Field $field
     *
     * @return Form
     */
    public static function base(array $field): array
    {
        return [
            'name' => $field['name'],
            'type' => null,
            'label' => ConfigFieldMapper::plainText($field['label']) ?? $field['name'],
            'help' => ConfigFieldMapper::plainText(implode("\n", array_filter([$field['supportText'], $field['helpText']], static fn (string $part): bool => trim($part) !== ''))),
            'required' => $field['required'],
            'scope' => 'record',
            'default' => null,
            'readOnly' => false,
            'translatable' => $field['translatable'],
        ];
    }

    /**
     * Adds "limits" to the element and "form" with "reason" to its fields.
     *
     * @param Component                               $component
     * @param Closure(string, string, string): string $text      text snippet by namespace, name and the text without one
     *
     * @return array<string, mixed>
     */
    public function describe(array $component, Closure $text): array
    {
        $fields = [];
        foreach ($component['fields'] as $field) {
            $fields[] = $field + $this->field($field, $component, $text);
        }

        return array_replace($component, ['limits' => self::LIMITS, 'fields' => $fields]);
    }

    /**
     * Value of the form for a stored raw value (as in the format of the API, JSON decoded). Values that the form
     * cannot show without changing them are not readable and must be kept.
     *
     * @param Form $form
     *
     * @return array{readable: bool, value: mixed}
     */
    public static function read(array $form, mixed $raw): array
    {
        $type = $form['type'];
        if ($type === self::TYPE_JSON) {
            return $raw === null ? self::value([]) : (\is_array($raw) && array_is_list($raw) ? self::value($raw) : self::unreadable());
        }
        if ($raw !== null && !\is_string($raw)) {
            return self::unreadable();
        }
        if ($type === ConfigFieldMapper::TYPE_BOOLEAN) {
            // The templates of the shop take any other text for true, also "false"
            return match ($raw) {
                '1', 'true' => self::value(true),
                null, '', '0' => self::value(false),
                default => self::unreadable(),
            };
        }
        if ($type === ConfigFieldMapper::TYPE_SELECT) {
            foreach (\is_array($form['options'] ?? null) ? $form['options'] : [] as $option) {
                if (\is_array($option) && ($option['value'] ?? null) === $raw) {
                    return self::value($raw);
                }
            }

            return $raw === null || $raw === '' ? self::value(null) : self::unreadable();
        }
        if ($type === ConfigFieldMapper::TYPE_TEXT || $type === ConfigFieldMapper::TYPE_TEXTAREA || $type === ConfigFieldMapper::TYPE_HTML) {
            return self::value($raw ?? '');
        }
        if ($raw === null || trim($raw) === '') {
            return self::value(($form['multiple'] ?? false) === true ? [] : null);
        }

        // The database has this preset for the preview image of videos, the Ext JS form stores it if nobody chooses one
        if ($type === ConfigFieldMapper::TYPE_MEDIA && trim($raw) === '0') {
            return self::value(null);
        }

        return match ($type) {
            ConfigFieldMapper::TYPE_INTEGER, ConfigFieldMapper::TYPE_FLOAT => self::number($raw),
            ConfigFieldMapper::TYPE_ENTITY, ConfigFieldMapper::TYPE_MEDIA => self::records($form, $raw),
            default => self::readable(ConfigValueFormat::toApi((string) $type, $raw)),
        };
    }

    /**
     * Error code of a raw value a client sends, null if it may be stored. An unchanged value is always allowed. Whether
     * a value is missing is checked with all fields together (missing()), whether a record exists by RecordFieldChecker.
     *
     * @param Form $form
     */
    public static function check(array $form, mixed $raw, mixed $stored = null): ?string
    {
        if ($raw === $stored || $raw === null || $raw === '') {
            return null;
        }
        $isJson = $form['type'] === self::TYPE_JSON;
        if ($isJson ? !\is_array($raw) || !array_is_list($raw) || array_filter($raw, \is_array(...)) !== $raw : !\is_string($raw)) {
            return 'type';
        }
        if (!TranslationStore::isStorable($raw)) {
            return 'characters';
        }
        // The column counts bytes and would cut the text without an error
        if (\strlen(EmotionValues::toStorage($raw, $isJson)) > ConfigFieldMapper::MAX_TEXT_LENGTH) {
            return 'length';
        }
        if (($form['readOnly'] ?? false) === true) {
            // Only a new element is sent with a value, the preset
            return $stored === null && $raw === ($form['default'] ?? null) ? null : 'readOnly';
        }
        // Longer lists of old elements stay, but do not grow
        $before = self::read($form, $stored)['value'];
        $maxItems = max(ConfigFieldMapper::MAX_ITEMS, \is_array($before) ? \count($before) : 0);
        if ($isJson) {
            return \is_array($raw) && \count($raw) > $maxItems ? 'too_many' : null;
        }
        $read = self::read($form, $raw);
        if (!$read['readable']) {
            return $form['type'] === ConfigFieldMapper::TYPE_SELECT ? 'option' : 'type';
        }
        if ($read['value'] === null) {
            return null;
        }
        $error = FieldValidator::validate(['maxItems' => $maxItems] + $form, $read['value'], false)['error'] ?? null;

        return $error ?? (self::hasFormat((string) ($form['format'] ?? ''), \is_string($raw) ? $raw : '') ? null : 'format');
    }

    /**
     * Names of the fields without a value that are required for these values. A value that cannot be read counts as one.
     *
     * @param list<Form>           $forms
     * @param array<string, mixed> $raw   raw values by field name
     *
     * @return list<string>
     */
    public static function missing(array $forms, array $raw): array
    {
        $values = [];
        foreach ($forms as $form) {
            $name = (string) $form['name'];
            $read = self::read($form, $raw[$name] ?? null);
            $values[$name] = $read['readable'] ? $read['value'] : $raw[$name];
        }

        return FieldCondition::missing($forms, $values);
    }

    /**
     * Completes the forms for the values of an element: the entries of a content type element have the entity type of the
     * chosen content type.
     *
     * @param list<Form>           $forms
     * @param array<string, mixed> $raw   raw values by field name
     *
     * @return list<Form>
     */
    public static function resolve(array $forms, array $raw): array
    {
        $byName = array_column($forms, null, 'name');
        foreach ($forms as $index => $form) {
            $source = $form['entityTypeFrom'] ?? null;
            if (!\is_string($source) || !\is_array($form['entity'] ?? null)) {
                continue;
            }
            foreach (\is_array($byName[$source]['options'] ?? null) ? $byName[$source]['options'] : [] as $option) {
                if (\is_array($option) && $option['value'] === ($raw[$source] ?? null)) {
                    $forms[$index]['entity']['type'] = $option['entityType'];
                }
            }
        }

        return $forms;
    }

    /**
     * @param Field                                   $field
     * @param Component                               $component
     * @param Closure(string, string, string): string $text
     *
     * @return array{form: Form|null, reason: string|null}
     */
    private function field(array $field, array $component, Closure $text): array
    {
        $core = self::CORE[$component['xType']] ?? null;
        $spec = $core[$field['name']] ?? [];
        $form = self::base($field);
        $default = $field['defaultValue'];

        if (EmotionValues::isJson($field['valueType'])) {
            if (!isset($spec['format'])) {
                return self::unsupported(self::REASON_UNKNOWN_TYPE);
            }
            $form['type'] = self::TYPE_JSON;
            $form['maxItems'] = ConfigFieldMapper::MAX_ITEMS;
        } elseif ($field['xType'] === 'radiofield') {
            $group = array_values(array_filter($component['fields'], static fn (array $other): bool => $other['name'] === $field['name'] && $other['xType'] === 'radiofield'));
            if ($group[0]['id'] !== $field['id']) {
                return self::unsupported(self::REASON_RADIO_GROUP);
            }
            $form = self::radioGroup($form, $group);
            // The Ext JS form of a new element has the first choice marked
            $default = $group[0]['defaultValue'];
        } else {
            $described = $this->type($field, $spec, $text);
            if (\is_string($described)) {
                return self::unsupported($described);
            }
            $form = array_replace($form, $described);
        }

        foreach (['format', 'entityTypeFrom'] as $key) {
            if (isset($spec[$key])) {
                $form[$key] = $spec[$key];
            }
        }
        if ($form['type'] === ConfigFieldMapper::TYPE_BOOLEAN || $field['xType'] === 'displayfield' || ($spec['required'] ?? null) === false) {
            $form['required'] = false;
        }
        if (isset($spec['when']) && \in_array($spec['when'][0], array_column($component['fields'], 'name'), true)) {
            [$target, $values] = $spec['when'];
            $condition = [['field' => $target, 'op' => \is_array($values) ? 'in' : 'eq', 'value' => $values]];
            $form = array_replace($form, ['required' => false, 'visibleWhen' => $condition, 'requiredWhen' => $condition]);
        }
        $form['default'] = $spec['default'] ?? self::read($form, EmotionValues::present($default, $form['type'] === self::TYPE_JSON)['value'])['value'];

        return ['form' => $form, 'reason' => null];
    }

    /**
     * Type of a field with the settings of the type, or the reason why there is none.
     *
     * @param Field                                   $field
     * @param array<string, mixed>                    $spec
     * @param Closure(string, string, string): string $text
     *
     * @return array<string, mixed>|string
     */
    private function type(array $field, array $spec, Closure $text): array|string
    {
        $xType = $field['xType'];
        $filter = \is_array($spec['filter'] ?? null) ? $spec['filter'] : [];
        if (\is_array($spec['entities'] ?? null)) {
            return ['type' => ConfigFieldMapper::TYPE_ENTITY] + ConfigFieldMapper::entity($spec['entities'][0], $spec['entities'][1], true, true);
        }
        if (isset(self::ENTITIES[$xType])) {
            return ['type' => ConfigFieldMapper::TYPE_ENTITY] + ConfigFieldMapper::entity(self::ENTITIES[$xType][0], self::ENTITIES[$xType][1], false, false, $filter);
        }
        $choices = self::CHOICES[$spec['choices'] ?? $xType] ?? ($xType === 'combobox' ? self::CHOICES[$field['store']] ?? null : null);
        if ($choices !== null) {
            return self::select(self::choices($choices, $text));
        }
        if ($xType === self::CONTENT_TYPE_SELECTION) {
            $options = [];
            foreach ($this->contentTypes->all() as $name => $type) {
                // The shop reads the internal name, the search of records has its own name for the type
                $options[] = ['value' => $type->getInternalName(), 'label' => $type->getName(), 'entityType' => $name];
            }

            return self::select($options);
        }
        if ($xType === 'combobox') {
            return self::combobox($field);
        }
        $type = self::TYPES[$xType] ?? null;
        if ($type === null) {
            return self::REASON_UNKNOWN_TYPE;
        }

        return ['type' => ($spec['integer'] ?? false) === true ? ConfigFieldMapper::TYPE_INTEGER : $type] + match ($type) {
            ConfigFieldMapper::TYPE_TEXT, ConfigFieldMapper::TYPE_TEXTAREA, ConfigFieldMapper::TYPE_HTML => ['maxLength' => ConfigFieldMapper::MAX_TEXT_LENGTH]
                + ($xType === 'codemirrorfield' ? ['code' => true] : [])
                + ($xType === 'displayfield' ? ['readOnly' => true] : [])
                + (\in_array($xType, ['hidden', 'hiddenfield'], true) ? ['readOnly' => true, 'hidden' => true] : []),
            ConfigFieldMapper::TYPE_FLOAT => array_map(floatval(...), array_intersect_key($spec, ['min' => true, 'max' => true])),
            // Any kind of medium: vector graphics are no images for the media manager
            ConfigFieldMapper::TYPE_MEDIA => ConfigFieldMapper::media('any', 'path', false, $spec['albumId'] ?? null, $xType !== 'mediaselectionfield'),
            default => [],
        };
    }

    /**
     * Only stores that the Ext JS backend shares between modules can be known here.
     *
     * @param Field $field
     *
     * @return array<string, mixed>|string
     */
    private static function combobox(array $field): array|string
    {
        if (preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/D', $field['store']) !== 1) {
            return self::REASON_INVALID_STORE;
        }
        $entity = ConfigFieldMapper::storeEntity($field['store'], $field['valueField'] !== '' ? $field['valueField'] : 'id');

        return $entity === null
            ? self::REASON_UNKNOWN_STORE
            : ['type' => ConfigFieldMapper::TYPE_ENTITY] + ConfigFieldMapper::entity($entity['type'], $entity['key'], false);
    }

    /**
     * Radio buttons are one row each with the same name. The value is the preset of the chosen row, and the Ext JS
     * backend stores the id of that row with it.
     *
     * @param Form                  $form
     * @param non-empty-list<Field> $group
     *
     * @return Form
     */
    private static function radioGroup(array $form, array $group): array
    {
        $options = [];
        foreach ($group as $choice) {
            $label = $choice['supportText'] !== '' ? $choice['supportText'] : $choice['label'];
            $options[] = ['value' => $choice['defaultValue'], 'label' => ConfigFieldMapper::plainText($label) ?? $choice['defaultValue'], 'fieldId' => $choice['id']];
        }

        return array_replace($form, ['help' => null, 'required' => \in_array(true, array_column($group, 'required'), true)], self::select($options));
    }

    /**
     * @param array<array-key, array{0: string|null, 1: string, 2: string}> $choices
     * @param Closure(string, string, string): string                       $text
     *
     * @return list<array{value: string, label: string}>
     */
    private static function choices(array $choices, Closure $text): array
    {
        $options = [];
        foreach ($choices as $value => [$file, $snippet, $default]) {
            $options[] = [
                'value' => (string) $value,
                'label' => $text($file === null ? 'backend/emotion/admin_api' : 'backend/emotion/view/components/' . $file, $snippet, $default),
            ];
        }

        return $options;
    }

    /**
     * @param list<array<string, mixed>> $options
     *
     * @return array{type: string, options: list<array<string, mixed>>, multiple: false}
     */
    private static function select(array $options): array
    {
        return ['type' => ConfigFieldMapper::TYPE_SELECT, 'options' => $options, 'multiple' => false];
    }

    /**
     * @return array{form: null, reason: string}
     */
    private static function unsupported(string $reason): array
    {
        return ['form' => null, 'reason' => $reason];
    }

    /**
     * @return array{readable: true, value: mixed}
     */
    private static function value(mixed $value): array
    {
        return ['readable' => true, 'value' => $value];
    }

    /**
     * @return array{readable: false, value: null}
     */
    private static function unreadable(): array
    {
        return ['readable' => false, 'value' => null];
    }

    /**
     * @return array{readable: bool, value: mixed}
     */
    private static function readable(mixed $value): array
    {
        return $value === null ? self::unreadable() : self::value($value);
    }

    /**
     * @return array{readable: bool, value: mixed}
     */
    private static function number(string $raw): array
    {
        $raw = trim($raw);
        if (preg_match('/^-?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)$/D', $raw) !== 1) {
            return self::unreadable();
        }
        $number = (float) $raw;

        return self::value(floor($number) === $number && abs($number) < 1e15 ? (int) $number : $number);
    }

    /**
     * @param Form $form
     *
     * @return array{readable: bool, value: mixed}
     */
    private static function records(array $form, string $raw): array
    {
        $isMedia = $form['type'] === ConfigFieldMapper::TYPE_MEDIA;
        $parts = array_filter(array_map(trim(...), ($form['multiple'] ?? false) === true ? explode('|', $raw) : [$raw]), static fn (string $part): bool => $part !== '');
        $isId = !$isMedia && \is_array($form['entity'] ?? null) && $form['entity']['key'] === 'id';
        foreach ($parts as $part) {
            // Some elements of plugins store the id of a medium, which is no path
            if (ctype_digit($part) ? $isMedia : $isId) {
                return self::unreadable();
            }
        }

        return self::value(ConfigValueFormat::records($raw, $form));
    }

    private static function hasFormat(string $format, string $raw): bool
    {
        return match ($format) {
            'url' => preg_match('#^(?:https?://|/)#i', trim($raw)) === 1,
            // The address of the video instead of its id
            'youtube-id' => preg_match('/^[A-Za-z0-9_-]+$/D', trim($raw)) === 1,
            'css-color' => preg_match('~^(?:\#[0-9a-f]{3,8}|[a-z]+|(?:rgb|hsl)a?\([0-9a-z.,%/\s+-]*\))$~iD', trim($raw)) === 1,
            'banner-link' => EmotionLists::isBannerLink($raw),
            default => true,
        };
    }
}
