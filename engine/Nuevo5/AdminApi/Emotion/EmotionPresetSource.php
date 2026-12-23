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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Emotion\AutofillTransfer;
use Shopware\Components\Emotion\Preset\EmotionToPresetDataTransformerInterface;

/**
 * Data of a preset from a shopping world: from the stored state with the service of the core, from an unsaved one here.
 * Both have the same form, and neither saves the shopping world.
 *
 * @phpstan-import-type Raw from EmotionFormat
 * @phpstan-import-type Plan from EmotionInput
 * @phpstan-import-type View from EmotionGrid
 *
 * @phpstan-type Source array{presetData: string, requiredPlugins: list<array<string, mixed>>}
 */
final class EmotionPresetSource
{
    /**
     * Columns of s_emotion by their name in the data
     */
    private const COLUMNS = [
        'active' => ['active', 'bool'],
        'showListing' => ['show_listing', 'bool'],
        'templateId' => ['template_id', 'int'],
        'position' => ['position', 'int'],
        'device' => ['device', 'string'],
        'fullscreen' => ['fullscreen', 'bool'],
        'isLandingPage' => ['is_landingpage', 'bool'],
        'seoTitle' => ['seo_title', 'string'],
        'seoKeywords' => ['seo_keywords', 'string'],
        'seoDescription' => ['seo_description', 'string'],
        'rows' => ['rows', 'int'],
        'cols' => ['cols', 'int'],
        'cellSpacing' => ['cell_spacing', 'int'],
        'cellHeight' => ['cell_height', 'int'],
        'articleHeight' => ['article_height', 'int'],
        'mode' => ['mode', 'string'],
        'listingVisibility' => ['listing_visibility', 'string'],
        'customerStreamIds' => ['customer_stream_ids', 'string'],
        'replacement' => ['replacement', 'string'],
    ];

    /**
     * Settings of the API by the name in the data, where the value is the same
     */
    private const SETTINGS = [
        'showListing' => 'showListing',
        'templateId' => 'templateId',
        'position' => 'position',
        'fullscreen' => 'fullscreen',
        'isLandingPage' => 'landingPage',
        'seoTitle' => 'seoTitle',
        'seoKeywords' => 'seoKeywords',
        'seoDescription' => 'seoDescription',
        'rows' => 'rows',
        'cols' => 'cols',
        'cellSpacing' => 'cellSpacing',
        'cellHeight' => 'cellHeight',
        'articleHeight' => 'articleHeight',
        'mode' => 'mode',
        'listingVisibility' => 'listingVisibility',
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly EmotionToPresetDataTransformerInterface $transformer,
        private readonly EmotionReader $reader,
        private readonly EmotionInput $input,
        private readonly ComponentLibrary $library,
        private readonly AutofillTransfer $autofill,
    ) {
    }

    /**
     * @param mixed $source {"emotionId": 5} for the saved state, with "draft" for an unsaved one
     *
     * @return Source
     */
    public function read(mixed $source, AdminApiContext $context): array
    {
        if (!\is_array($source) || array_diff(array_keys($source), ['emotionId', 'draft']) !== []) {
            throw ProblemException::invalidFields([['field' => 'source', 'code' => $source === null ? 'required' : 'type']]);
        }
        $id = $source['emotionId'] ?? null;
        if (!\is_int($id) || $id < 1) {
            throw ProblemException::invalidFields([['field' => 'source.emotionId', 'code' => $id === null ? 'required' : 'type']]);
        }
        try {
            $raw = $this->reader->raw($id);
        } catch (ProblemException) {
            throw ProblemException::invalidFields([['field' => 'source.emotionId', 'code' => 'not_found']]);
        }
        if (!\array_key_exists('draft', $source)) {
            $data = $this->transformer->transform($id);

            return ['presetData' => (string) $data['presetData'], 'requiredPlugins' => array_values($data['requiredPlugins'])];
        }
        $draft = $source['draft'];
        if (!\is_array($draft)) {
            throw ProblemException::invalidFields([['field' => 'source.draft', 'code' => 'type']]);
        }
        unset($draft['changed'], $draft['force']);
        $components = array_column($this->library->all($context->getIdentity()->locale ?? null), null, 'id');

        return $this->fromPlan($raw, $this->input->check($draft, $raw, $components, $context), $components, \array_key_exists('elements', $draft));
    }

    /**
     * What the plan of a save would make of the stored rows.
     *
     * @param Raw                              $raw
     * @param Plan                             $plan
     * @param array<int, array<string, mixed>> $components  by id
     * @param bool                             $hasElements whether the draft names the elements; else they stay
     *
     * @return Source
     */
    private function fromPlan(array $raw, array $plan, array $components, bool $hasElements): array
    {
        $row = $raw['emotion'];
        $data = [];
        foreach (self::COLUMNS as $name => [$column, $type]) {
            $value = $row[$column];
            $data[$name] = $value === null ? null : match ($type) {
                'bool' => (bool) $value,
                'int' => (int) $value,
                default => (string) $value,
            };
        }
        foreach (self::SETTINGS as $name => $setting) {
            if (\array_key_exists($setting, $plan['settings'])) {
                $data[$name] = $plan['settings'][$setting];
            }
        }
        if (isset($plan['settings']['devices'])) {
            $data['device'] = implode(',', $plan['settings']['devices']);
        }
        foreach (['customerStreamIds' => 'customerStreamIds', 'replacement' => 'replacementIds'] as $name => $setting) {
            if (isset($plan['settings'][$setting])) {
                $data[$name] = EmotionSettings::column($plan['settings'][$setting]);
            }
        }
        $data['active'] = false;
        $stored = \is_string($row['autofill'] ?? null) ? $row['autofill'] : null;
        $autofill = $this->autofill->describe($plan['autofill'] !== null ? $plan['autofill'][0] : $stored);
        if ($autofill !== null) {
            $data['autofill'] = $autofill;
        }

        $elements = $this->elements($raw, $plan, $hasElements);
        $data['elements'] = [];
        $plugins = [];
        foreach ($elements as $element) {
            $component = $components[$element['componentId']] ?? null;
            if (\is_array($component['plugin'] ?? null)) {
                $plugins[] = (string) $component['plugin']['name'];
            }
            $data['elements'][] = self::present($element, $component, (string) ($component['xType'] ?? $raw['xTypes'][$element['componentId']] ?? ''));
        }

        return ['presetData' => json_encode($data, \JSON_THROW_ON_ERROR), 'requiredPlugins' => $this->plugins(array_values(array_unique($plugins)))];
    }

    /**
     * Elements in the order in which they are (or would be) stored.
     *
     * @param Raw  $raw
     * @param Plan $plan
     *
     * @return list<array{componentId: int, cssClass: string|null, position: array<string, int>, viewports: list<array<string, mixed>>, values: list<array{fieldId: int, text: string|null}>}>
     */
    private function elements(array $raw, array $plan, bool $hasElements): array
    {
        $viewports = [];
        foreach ($raw['viewports'] as $row) {
            $viewports[(int) $row['elementID']][] = ['id' => (int) $row['id'], 'alias' => (string) $row['alias'], 'view' => EmotionFormat::view($row)];
        }
        $values = [];
        foreach ($raw['values'] as $row) {
            $values[(int) $row['elementID']][(int) $row['id']] = ['fieldId' => (int) $row['fieldID'], 'text' => \is_scalar($row['value']) ? (string) $row['value'] : null];
        }
        $plans = array_column(array_filter($plan['elements'], static fn (array $element): bool => $element['id'] !== null), null, 'id');
        $elements = [];
        foreach ($raw['elements'] as $row) {
            $id = (int) $row['id'];
            $change = $plans[$id] ?? null;
            if ($hasElements && $change === null) {
                continue;
            }
            $own = $values[$id] ?? [];
            foreach ($change['values'] ?? [] as $index => $value) {
                $own[$value['rowId'] ?? 'new' . $index] = ['fieldId' => $value['fieldId'], 'text' => $value['text']];
            }
            $elements[] = [
                'componentId' => (int) $row['componentID'],
                'cssClass' => $change !== null && $change['cssClass'] !== null ? $change['cssClass'][0] : ($row['css_class'] !== null ? (string) $row['css_class'] : null),
                'position' => $change['position'] ?? EmotionFormat::position($row),
                'viewports' => self::views($viewports[$id] ?? [], $change['viewports'] ?? []),
                'values' => array_values($own),
            ];
        }
        foreach ($plan['elements'] as $element) {
            if ($element['id'] === null) {
                $elements[] = [
                    'componentId' => $element['componentId'],
                    'cssClass' => $element['cssClass'][0] ?? null,
                    'position' => $element['position'] ?? ['startRow' => 1, 'startCol' => 1, 'endRow' => 1, 'endCol' => 1],
                    'viewports' => self::views([], $element['viewports']),
                    'values' => array_map(static fn (array $value): array => ['fieldId' => $value['fieldId'], 'text' => $value['text']], $element['values']),
                ];
            }
        }

        return $elements;
    }

    /**
     * @param list<array{id: int, alias: string, view: View}> $stored
     * @param array<string, View>                             $changed
     *
     * @return list<array<string, mixed>>
     */
    private static function views(array $stored, array $changed): array
    {
        $rows = [];
        foreach ($changed === [] ? [] : EmotionGrid::viewRows($stored, $changed) as $row) {
            $rows[$row['id'] ?? 'new' . $row['alias']] = ['alias' => $row['alias']] + $row['view'];
        }
        $views = [];
        foreach ($stored as $row) {
            $views[] = $rows[$row['id']] ?? ['alias' => $row['alias']] + $row['view'];
            unset($rows[$row['id']]);
        }

        return [...$views, ...array_values($rows)];
    }

    /**
     * @param array{componentId: int, cssClass: string|null, position: array<string, int>, viewports: list<array<string, mixed>>, values: list<array{fieldId: int, text: string|null}>} $element
     * @param array<string, mixed>|null                                                                                                                                                 $component
     *
     * @return array<string, mixed>
     */
    private static function present(array $element, ?array $component, string $xType): array
    {
        $fields = array_column($component['fields'] ?? [], null, 'id');
        $data = [];
        foreach ($element['values'] as $value) {
            $field = $fields[$value['fieldId']] ?? null;
            $data[] = $field !== null
                ? ['fieldId' => $field['name'], 'value' => $value['text'], 'componentId' => $xType, 'key' => $field['name'], 'valueType' => $field['valueType']]
                : ['fieldId' => $value['fieldId'], 'value' => $value['text'], 'componentId' => $element['componentId']];
        }

        return ['componentId' => $xType] + $element['position'] + [
            'cssClass' => $element['cssClass'],
            'data' => $data,
            'viewports' => $element['viewports'],
            'syncKey' => uniqid('preset-element-', true),
        ];
    }

    /**
     * @param list<string> $names
     *
     * @return list<array<string, mixed>>
     */
    private function plugins(array $names): array
    {
        return $names === [] ? [] : $this->connection->fetchAllAssociative(
            'SELECT name, version, label FROM s_core_plugins WHERE name IN (?) ORDER BY id',
            [$names],
            [ArrayParameterType::STRING]
        );
    }
}
