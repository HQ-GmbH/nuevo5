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

namespace Nuevo5\AdminApi\Theme;

use Doctrine\DBAL\Connection;
use Enlight_Event_EventManager;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\Components\Theme\ContrastCheck;
use Shopware\Components\Theme\Service;
use Shopware\Components\Theme\Util;
use Shopware\Models\Shop\Shop;
use Shopware\Models\Shop\Template;

/**
 * The settings of a theme for a shop as a form: tabs with groups of fields, the saved values, colours as they appear.
 *
 * @phpstan-type FormField array{name: string, type: string, unit: string|null, label: string, support: string|null, help: string|null, required: bool, default: mixed, options: list<array{value: mixed, text: string}>, maxLength: int|null, min: int|float|null, max: int|float|null}
 * @phpstan-type FormGroup array{name: string, title: string|null, section: string|null, fields: list<FormField>}
 * @phpstan-type FormTab array{name: string, title: string|null, groups: list<FormGroup>}
 * @phpstan-type ContrastWarning array{foreground: string, background: string, foregroundColor: string, backgroundColor: string, ratio: float, minimum: float}
 * @phpstan-type ColorCheck array{colors: object, contrast: list<ContrastWarning>}
 */
class ThemeConfigForm
{
    private const FALLBACK_LOCALE = 'en_GB';

    public function __construct(
        private readonly Connection $connection,
        private readonly Service $service,
        private readonly Util $util,
        private readonly ThemeCatalog $catalog,
        private readonly Enlight_Event_EventManager $events,
    ) {
    }

    /**
     * @return array{tabs: list<FormTab>, values: object, info: string|null, hasConfigSets: bool, changed: string}
     */
    public function read(Template $template, Shop $shop, string $locale): array
    {
        $data = $this->events->filter('Shopware_Theme_Detail_Loaded', [
            'id' => $template->getId(),
            'template' => $template->getTemplate(),
            'name' => $template->getName(),
            'description' => $template->getDescription(),
            'author' => $template->getAuthor(),
            'license' => $template->getLicense(),
            'version' => $template->getVersion(),
            'parentId' => $template->getParent()?->getId(),
            'hasConfigSet' => $this->hasConfigSets($template),
            'configLayout' => $template->getLayouts()->isEmpty() ? [] : $this->service->getLayout($template, $shop),
            'themeInfo' => $this->info($template, $locale),
        ], ['shop' => $shop, 'template' => $template]);

        $values = [];
        $tabs = [];
        foreach ($data['configLayout'] as $container) {
            array_push($tabs, ...self::tabs($container, $values));
        }

        return [
            'tabs' => $tabs,
            'values' => (object) $values,
            'info' => \is_string($data['themeInfo']) && trim($data['themeInfo']) !== '' ? $data['themeInfo'] : null,
            'hasConfigSets' => (bool) $data['hasConfigSet'],
            'changed' => $this->changed((int) $template->getId(), (int) $shop->getId()),
        ];
    }

    /**
     * Fingerprint of the values saved for this theme and shop.
     */
    public function changed(int $themeId, int $shopId): string
    {
        return ChangeGuard::fingerprint(['values' => $this->connection->fetchAllAssociative(
            'SELECT e.name, v.value
               FROM s_core_templates_config_values v
               JOIN s_core_templates_config_elements e ON e.id = v.element_id
              WHERE e.template_id = ? AND v.shop_id = ?
              ORDER BY e.name, v.id',
            [$themeId, $shopId]
        )]);
    }

    /**
     * Colours the values stand for, and pairs of text and background that are hard to read.
     *
     * @param array<string, mixed> $changes name => value; null: the default
     *
     * @return ColorCheck
     */
    public function colors(Template $template, Shop $shop, array $changes = []): array
    {
        $values = [];
        foreach ($this->service->getConfig($template, $shop) as $element) {
            $name = (string) $element['name'];
            $saved = $element['values'][0]['value'] ?? null;
            $values[$name] = \array_key_exists($name, $changes) ? $changes[$name] ?? $element['defaultValue'] : $saved ?? $element['defaultValue'];
        }
        $check = new ContrastCheck();

        return ['colors' => (object) $check->colors($values), 'contrast' => $check->check($values)];
    }

    /**
     * Ready-made sets of values of the theme and of the themes it extends.
     *
     * @return list<array{theme: string, name: string, description: string, values: object, colors: list<string>}>
     */
    public function configSets(Template $template): array
    {
        $types = [];
        $defaults = [];
        foreach ($template->getElements() as $element) {
            $types[(string) $element->getName()] = ThemeConfigValue::type((string) $element->getType(), (array) $element->getAttributes(), $element->getDefaultValue());
            $defaults[(string) $element->getName()] = $element->getDefaultValue();
        }
        $sets = [];
        foreach ($this->service->getConfigSets($template) as $theme) {
            foreach ($theme['configSets'] as $set) {
                // Values without a field in this theme would be ignored when saving
                $values = array_intersect_key((array) $set['values'], $types);
                $resolved = (new ContrastCheck())->colors($values + $defaults);
                $colors = [];
                foreach (array_keys($values) as $name) {
                    if ($types[$name] === ThemeConfigValue::COLOR && isset($resolved[$name])) {
                        $colors[$resolved[$name]] = $resolved[$name];
                    }
                }
                $sets[] = [
                    'theme' => (string) $theme['name'],
                    'name' => (string) $set['name'],
                    'description' => (string) $set['description'],
                    'values' => (object) $values,
                    'colors' => array_values($colors),
                ];
            }
        }

        return $sets;
    }

    private function hasConfigSets(Template $template): bool
    {
        if ($template->getConfigSets()->count() > 0) {
            return true;
        }
        $parent = $template->getParent();

        return $parent instanceof Template && $this->util->getThemeByTemplate($template)->useInheritanceConfig() && $this->hasConfigSets($parent);
    }

    private function info(Template $template, string $locale): ?string
    {
        $directory = $this->catalog->directory($template);
        foreach ([$locale, self::FALLBACK_LOCALE] as $name) {
            $file = $directory . '/info/' . $name . '.html';
            if ($directory !== null && preg_match('/^[A-Za-z_]+$/D', $name) === 1 && is_file($file)) {
                $content = file_get_contents($file);

                return $content !== false ? mb_scrub($content) : null;
            }
        }

        return null;
    }

    /**
     * The main container of a theme holds tabs; fields and groups next to them get a tab without title.
     *
     * @param array<string, mixed> $main
     * @param array<string, mixed> $values saved values, filled while reading the fields
     *
     * @return list<FormTab>
     */
    private static function tabs(array $main, array &$values): array
    {
        $tabs = [];
        $loose = ['children' => [], 'title' => null] + $main;
        foreach ($main['children'] as $child) {
            if ($child['type'] !== 'theme-tab') {
                $loose['children'][] = $child;
                continue;
            }
            $groups = self::groups($child, null, $values, true);
            if ($groups !== []) {
                $tabs[] = ['name' => (string) $child['name'], 'title' => self::text($child['title'] ?? null), 'groups' => $groups];
            }
        }
        $groups = self::groups($loose, null, $values, true);
        if ($groups !== []) {
            array_unshift($tabs, ['name' => (string) $main['name'], 'title' => null, 'groups' => $groups]);
        }

        return $tabs;
    }

    /**
     * @param array<string, mixed> $container
     * @param array<string, mixed> $values
     *
     * @return list<FormGroup>
     */
    private static function groups(array $container, ?string $section, array &$values, bool $top = false): array
    {
        $groups = [];
        $fields = [];
        foreach ($container['elements'] as $element) {
            $field = self::field($element);
            if ($field !== null) {
                $fields[] = $field;
                $values[$field['name']] = $element['values'][0]['value'] ?? null;
            }
        }
        if ($fields !== []) {
            // The title of a tab is shown once
            $title = $top || $container['type'] === 'theme-tab' ? null : self::text($container['title'] ?? null);
            $groups[] = ['name' => (string) $container['name'], 'title' => $title, 'section' => $section, 'fields' => $fields];
        }
        foreach ($container['children'] as $child) {
            $inner = $child['type'] === 'theme-tab' ? self::text($child['title'] ?? null) ?? $section : $section;
            array_push($groups, ...self::groups($child, $inner, $values));
        }

        return $groups;
    }

    /**
     * @param array<string, mixed> $element
     *
     * @return FormField|null null for a field the classic form hides
     */
    private static function field(array $element): ?array
    {
        $attributes = \is_array($element['attributes']) ? $element['attributes'] : [];
        if (($attributes['hidden'] ?? false) === true || \in_array($attributes['xtype'] ?? null, ['hidden', 'hiddenfield'], true)) {
            return null;
        }
        $label = self::text($element['fieldLabel'] ?? null);
        $box = self::text($attributes['boxLabel'] ?? null);
        $support = self::text($element['supportText'] ?? null) ?? self::text($attributes['supportText'] ?? null);
        if ($label !== null && $box !== null) {
            $support = $support !== null && $support !== $box ? $box . ' ' . $support : $box;
        }
        $options = [];
        foreach (\is_array($element['selection']) ? $element['selection'] : [] as $option) {
            if (\is_array($option) && \array_key_exists('value', $option)) {
                $options[] = ['value' => $option['value'], 'text' => (string) (\is_scalar($option['text'] ?? null) ? $option['text'] : $option['value'])];
            }
        }
        $number = static fn (string $key): int|float|null => is_numeric($attributes[$key] ?? null) ? $attributes[$key] + 0 : null;
        $maxLength = $number('maxLength');

        return [
            'name' => (string) $element['name'],
            'type' => ThemeConfigValue::type((string) $element['type'], $attributes, $element['defaultValue']),
            'unit' => ThemeConfigValue::unit((string) $element['type']),
            'label' => $label ?? $box ?? (string) $element['name'],
            'support' => $support,
            'help' => self::text($attributes['helpText'] ?? null),
            'required' => !$element['allowBlank'],
            'default' => $element['defaultValue'],
            'options' => $options,
            'maxLength' => $maxLength !== null ? (int) $maxLength : null,
            'min' => $number('minValue'),
            'max' => $number('maxValue'),
        ];
    }

    /**
     * Labels may contain mark-up for the classic form.
     */
    private static function text(mixed $value): ?string
    {
        if (!\is_string($value)) {
            return null;
        }
        $value = trim(html_entity_decode(strip_tags((string) preg_replace('~<br\s*/?>~i', ' ', $value)), \ENT_QUOTES | \ENT_HTML5, 'UTF-8'));

        return $value !== '' ? $value : null;
    }
}
