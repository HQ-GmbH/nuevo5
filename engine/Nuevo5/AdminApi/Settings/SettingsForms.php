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

namespace Nuevo5\AdminApi\Settings;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use LogicException;
use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\AdminApi\PluginConfig\PluginConfigService;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;

/**
 * Tree of the settings (s_core_config_forms), its search and the description of each form, as in the classic module
 * (Shopware_Controllers_Backend_Config::getNavigationAction and getFormAction), plus the pages of the modules
 * (SettingsPageProvider) and the descriptions of the forms (SettingsFormExtension).
 *
 * @phpstan-import-type FieldGroup from FormDescription
 * @phpstan-import-type Element from SettingsFieldFactory
 *
 * @phpstan-type Form array{id: int, name: string, label: string, group: string, groupLabel: string, kind: string, plugin: string|null}
 * @phpstan-type FormFields array{intro: string|null, groups: list<FieldGroup>, fields: list<array<string, mixed>>, locked: list<array<string, mixed>>, unsupported: list<array{name: string, label: string, reason: string}>, elementTypes: array<string, string>}
 * @phpstan-type TreeEntry array{name: string, label: string, description: string|null, kind: string, plugin: string|null, matches: list<array{name: string, label: string}>}
 */
final class SettingsForms
{
    /**
     * A form with fields, shown by the generic page
     */
    public const KIND_FORM = 'form';

    /**
     * An area with a page of its own: a page of a module, until then the classic backend
     */
    public const KIND_AREA = 'area';

    /**
     * The configuration of a plugin (GET /v1/plugins/{name}/config)
     */
    public const KIND_PLUGIN = 'plugin';

    /**
     * Areas that have an Ext JS view of their own in the classic module
     */
    private const AREAS = [
        'Country', 'CountryArea', 'CronJob', 'Currency', 'CustomerGroup', 'CustomSearch', 'Document', 'Locale', 'Number',
        'PageGroup', 'PriceGroup', 'Search', 'Shop', 'Tax', 'Unit',
    ];

    /**
     * Forms without content that remained from Shopware 5
     */
    private const OBSOLETE = ['CoreLicense', 'Sitemap', 'SwagUpdate'];

    /**
     * Longest search text
     */
    private const MAX_WORDS = 10;

    /**
     * @param iterable<SettingsPageProvider>  $pageProviders
     * @param iterable<SettingsFormExtension> $extensions
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly PluginConfigService $pluginConfig,
        private readonly SettingsFieldFactory $fieldFactory,
        private readonly iterable $pageProviders,
        private readonly iterable $extensions,
    ) {
    }

    /**
     * Groups with their entries; with a search text only the entries that contain all words, with the fields found.
     *
     * @return list<array{name: string, label: string, items: list<TreeEntry>}>
     */
    public function tree(string $language, AdminApiContext $context, string $search = ''): array
    {
        $words = \array_slice(array_values(array_filter(preg_split('/\s+/u', mb_strtolower(trim($search))) ?: [], static fn (string $word): bool => $word !== '')), 0, self::MAX_WORDS);
        $forms = $this->forms($language);
        $pages = $this->pages();
        $elements = $words === [] ? [] : $this->elementTexts(array_column($forms, 'id'), $language);

        $labels = $this->mainForms($language);
        /** @var array<string, list<TreeEntry>> $items */
        $items = array_fill_keys(array_keys($labels), []);
        $add = static function (string $group, array $entry) use (&$items): void {
            $items[isset($items[$group]) ? $group : 'Other'][] = $entry;
        };
        $index = str_starts_with($language, 'de') ? 'de' : 'en';

        foreach ($forms as $form) {
            $page = $pages[$form['name']] ?? null;
            unset($pages[$form['name']]);
            if ($page !== null && !RegisteredRights::isAllowed($context, $page->rights)) {
                continue;
            }
            $label = $page !== null ? $page->label[$index] : $form['label'];
            $description = $page !== null ? $page->description[$index] : $this->describe($form['name'], $language)->intro;
            $matches = [];
            if ($words !== []) {
                $own = implode(' ', [$label, $form['label'], $form['name'], $form['groupLabel'], $description, $page?->keywords[$index] ?? '']);
                // "registration title" finds the field "title" of the form "registration"
                $missing = array_values(array_filter($words, static fn (string $word): bool => !self::contains($own, [$word])));
                foreach ($elements[$form['id']] ?? [] as $element) {
                    if (self::contains($element['text'], $missing !== [] ? $missing : $words)) {
                        $matches[] = ['name' => $element['name'], 'label' => $element['label']];
                    }
                }
                if ($matches === [] && $missing !== []) {
                    continue;
                }
            }
            $add($form['group'], [
                'name' => $form['name'], 'label' => $label, 'description' => $description,
                'kind' => $page !== null ? self::KIND_AREA : $form['kind'], 'plugin' => $form['plugin'], 'matches' => $matches,
            ]);
        }
        foreach ($pages as $page) {
            if (!RegisteredRights::isAllowed($context, $page->rights)
                || ($words !== [] && !self::contains(implode(' ', [$page->label[$index], $page->name, $page->description[$index], $page->keywords[$index] ?? '']), $words))
            ) {
                continue;
            }
            $add($page->group, [
                'name' => $page->name, 'label' => $page->label[$index], 'description' => $page->description[$index],
                'kind' => self::KIND_AREA, 'plugin' => null, 'matches' => [],
            ]);
        }

        $tree = [];
        foreach ($labels as $name => $label) {
            $entries = $items[$name];
            if ($entries === []) {
                continue;
            }
            usort($entries, static fn (array $a, array $b): int => strnatcasecmp($a['label'], $b['label']));
            $tree[] = ['name' => $name, 'label' => $label, 'items' => $entries];
        }

        return $tree;
    }

    /**
     * @return Form|null
     */
    public function find(string $name, string $language): ?array
    {
        foreach ($this->forms($language) as $form) {
            if ($form['name'] === $name || (string) $form['id'] === $name) {
                return $form;
            }
        }

        return null;
    }

    /**
     * Fields of a form without values; "locked" are shown only, "unsupported" stay with the classic backend.
     *
     * @param Form                 $form
     * @param AdminApiContext|null $context whose rights decide about fields with "rights"; null: these are locked
     *
     * @return FormFields
     */
    public function fields(array $form, string $language, ?AdminApiContext $context = null): array
    {
        $description = $this->describe($form['name'], $language);
        $fields = [];
        $locked = [];
        $unsupported = [];
        $elementTypes = [];
        foreach ($this->pluginConfig->elements($form['id'], $language) as $element) {
            $texts = $description->fields[$element['name']] ?? [];
            $created = $this->fieldFactory->create($element, $texts, $language);
            if ($created === null) {
                continue;
            }
            $elementTypes[$element['name']] = $element['type'];
            if (!isset($created['field'])) {
                $unsupported[] = $created['unsupported'];
            } elseif (($texts['locked'] ?? false) === true || (isset($texts['rights']) && ($context === null || !RegisteredRights::isAllowed($context, $texts['rights'])))) {
                $locked[] = $created['field'];
            } else {
                $fields[] = $created['field'];
            }
        }
        $names = array_column($fields, 'name');
        foreach ($fields as $index => $field) {
            // A condition on a field that this shop does not have (e.g. removed by an update) must not hide anything
            foreach (['visibleWhen', 'requiredWhen'] as $key) {
                foreach ($field[$key] ?? [] as $condition) {
                    if (!\in_array($condition['field'] ?? null, $names, true)) {
                        unset($fields[$index][$key]);
                        break;
                    }
                }
            }
        }

        return [
            'intro' => $description->intro,
            'groups' => $description->groups,
            'fields' => $this->sort($fields, $description),
            'locked' => $locked,
            'unsupported' => $unsupported,
            'elementTypes' => $elementTypes,
        ];
    }

    /**
     * Keys of the description of a field that only the server uses ("pattern", "format").
     *
     * @return array<string, mixed>
     */
    public function rules(string $form, string $element, string $language): array
    {
        return array_intersect_key($this->describe($form, $language)->fields[$element] ?? [], ['pattern' => true, 'format' => true]);
    }

    /**
     * Described fields in the order of the description, the others after them in the order of the form.
     *
     * @param list<array<string, mixed>> $fields
     *
     * @return list<array<string, mixed>>
     */
    private function sort(array $fields, FormDescription $description): array
    {
        $order = array_flip(array_keys($description->fields));
        usort($fields, static fn (array $a, array $b): int => ($order[$a['name']] ?? \PHP_INT_MAX) <=> ($order[$b['name']] ?? \PHP_INT_MAX));

        return $fields;
    }

    private function describe(string $form, string $language): FormDescription
    {
        $description = new FormDescription();
        foreach ($this->extensions as $extension) {
            $own = $extension->describe($form, $language);
            if ($own !== null) {
                $description = $description->merge($own);
            }
        }

        return $description;
    }

    /**
     * @return array<string, SettingsPage> by name
     */
    private function pages(): array
    {
        $pages = [];
        foreach ($this->pageProviders as $provider) {
            foreach ($provider->pages() as $page) {
                if (isset($pages[$page->name])) {
                    throw new LogicException(sprintf('The settings page "%s" is registered twice, second by %s.', $page->name, $provider::class));
                }
                $pages[$page->name] = $page;
            }
        }

        return $pages;
    }

    /**
     * Main forms with their labels, in the order of the classic backend.
     *
     * @return array<string, string>
     */
    private function mainForms(string $language): array
    {
        $labels = [];
        foreach ($this->rows($language) as $row) {
            if ($row['parent_id'] === null) {
                $labels[(string) $row['name']] = self::label($row, $language);
            }
        }
        $labels['Other'] ??= str_starts_with($language, 'de') ? 'Weitere Einstellungen' : 'Further settings';

        return $labels;
    }

    /**
     * All forms below the main forms.
     *
     * @return list<Form>
     */
    private function forms(string $language): array
    {
        $rows = [];
        foreach ($this->rows($language) as $row) {
            $rows[(int) $row['id']] = $row;
        }
        $parents = array_filter(array_map(static fn (array $row): int => (int) $row['parent_id'], $rows));

        $forms = [];
        foreach ($rows as $id => $row) {
            $name = (string) $row['name'];
            if ($row['parent_id'] === null || \in_array($id, $parents, true)) {
                continue;
            }
            // Plugins may nest their forms deeper; the tree has two levels
            $main = $row;
            $seen = [];
            while ($main['parent_id'] !== null && isset($rows[(int) $main['parent_id']]) && !isset($seen[(int) $main['id']])) {
                $seen[(int) $main['id']] = true;
                $main = $rows[(int) $main['parent_id']];
            }
            // Plugins delivered with the core (statistics, HTTP cache …) belong to the settings of the shop
            $plugin = $row['plugin_name'] !== null && $row['plugin_source'] !== 'Default' ? (string) $row['plugin_name'] : null;
            $hasElements = (int) $row['elements'] > 0;
            if ($plugin !== null && $row['plugin_installed'] === null) {
                continue;
            }
            if (!$hasElements && \in_array($name, self::OBSOLETE, true)) {
                continue;
            }
            $kind = match (true) {
                $plugin !== null && $hasElements => self::KIND_PLUGIN,
                $hasElements && !\in_array($name, self::AREAS, true) => self::KIND_FORM,
                default => self::KIND_AREA,
            };
            $forms[] = [
                'id' => $id,
                'name' => $name,
                'label' => self::label($row, $language),
                'group' => (string) $main['name'],
                'groupLabel' => self::label($main, $language),
                'kind' => $kind,
                'plugin' => $row['plugin_name'] !== null ? (string) $row['plugin_name'] : null,
            ];
        }

        return $forms;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(string $language): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT f.id, f.parent_id, f.name, f.label, tu.label AS user_label, tf.label AS fallback_label,
                    p.name AS plugin_name, p.source AS plugin_source, p.installation_date AS plugin_installed, p.translations AS plugin_translations,
                    (SELECT COUNT(*) FROM s_core_config_elements e WHERE e.form_id = f.id) AS elements
               FROM s_core_config_forms f
               LEFT JOIN s_core_config_form_translations tu ON tu.form_id = f.id AND tu.locale_id = (SELECT id FROM s_core_locales WHERE locale = :language)
               LEFT JOIN s_core_config_form_translations tf ON tf.form_id = f.id AND tf.locale_id = (SELECT id FROM s_core_locales WHERE locale = :fallback)
               LEFT JOIN s_core_plugins p ON p.id = f.plugin_id
              ORDER BY f.position, f.id',
            ['language' => $language, 'fallback' => PluginConfigService::fallbackLocale($language)]
        );
    }

    /**
     * Labels and all texts of the elements, for the search.
     *
     * @param list<int> $formIds
     *
     * @return array<int, list<array{name: string, label: string, text: string}>> by form id
     */
    private function elementTexts(array $formIds, string $language): array
    {
        if ($formIds === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT e.form_id, f.name AS form_name, e.name, e.label, e.description, e.options, tu.label AS user_label, tu.description AS user_description, tf.label AS fallback_label
               FROM s_core_config_elements e
               JOIN s_core_config_forms f ON f.id = e.form_id
               LEFT JOIN s_core_config_element_translations tu ON tu.element_id = e.id AND tu.locale_id = (SELECT id FROM s_core_locales WHERE locale = :language)
               LEFT JOIN s_core_config_element_translations tf ON tf.element_id = e.id AND tf.locale_id = (SELECT id FROM s_core_locales WHERE locale = :fallback)
              WHERE e.form_id IN (:forms)
              ORDER BY e.position, e.id',
            ['language' => $language, 'fallback' => PluginConfigService::fallbackLocale($language), 'forms' => $formIds],
            ['forms' => ArrayParameterType::INTEGER]
        );
        $descriptions = [];
        $texts = [];
        foreach ($rows as $row) {
            $options = \is_string($row['options']) ? @unserialize($row['options'], ['allowed_classes' => false]) : null;
            if (\is_array($options) && SettingsFieldFactory::isHidden($options)) {
                continue;
            }
            $form = (string) $row['form_name'];
            $descriptions[$form] ??= $this->describe($form, $language);
            $field = $descriptions[$form]->fields[(string) $row['name']] ?? [];
            $stored = self::firstText($row['user_label'], $row['fallback_label'], $row['label'], $row['name']);
            $label = ConfigFieldMapper::plainText(\is_string($field['label'] ?? null) ? $field['label'] : $stored) ?? (string) $row['name'];
            $texts[(int) $row['form_id']][] = [
                'name' => (string) $row['name'],
                'label' => $label,
                'text' => implode(' ', [$label, $stored, $row['name'], $field['help'] ?? '', $row['user_description'] ?? '', $row['description'] ?? '']),
            ];
        }

        return $texts;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function label(array $row, string $language): string
    {
        $label = self::firstText($row['user_label'], $row['fallback_label'], $row['label'], $row['name']);
        if ($row['plugin_name'] !== null) {
            $label = PluginConfigService::pluginLabel($label, $row['plugin_translations'], $language);
        }

        return ConfigFieldMapper::plainText($label) ?? (string) $row['name'];
    }

    private static function firstText(mixed ...$candidates): string
    {
        foreach ($candidates as $candidate) {
            if (\is_string($candidate) && $candidate !== '') {
                return $candidate;
            }
        }

        return '';
    }

    /**
     * @param list<string> $words lower case
     */
    private static function contains(string $text, array $words): bool
    {
        $text = mb_strtolower($text);
        foreach ($words as $word) {
            if (!str_contains($text, $word)) {
                return false;
            }
        }

        return true;
    }
}
