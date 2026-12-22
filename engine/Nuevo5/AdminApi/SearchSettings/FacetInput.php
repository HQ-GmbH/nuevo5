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

namespace Nuevo5\AdminApi\SearchSettings;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\ProductStream\ProductConditionCatalog;
use Shopware_Components_Config;

/**
 * Checks the settings of a filter (docs/admin-api/search-settings.md). A setting that keeps its stored value is always
 * accepted, so that a filter can be saved although e.g. a variant group is gone.
 *
 * @phpstan-import-type FacetSettings from FacetDefinition
 *
 * @phpstan-type FieldError array{field: string, code: string}
 */
final class FacetInput
{
    /**
     * Parameters the listing and the search already use, besides the short names of the basic setting "seoQueryAlias"
     */
    private const RESERVED = [
        'action', 'atom', 'category', 'controller', 'max', 'min', 'module', 'numbers', 'page', 'partner', 'price', 'rating', 'rss', 'search',
        'sort', 'template', 'variants',
    ];

    private const PARAMETER = '/^[a-z][a-z0-9_]+$/D';
    private const TEMPLATE = '~^frontend/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+\.tpl$~D';
    private const MAX_TEXT = 255;
    private const MAX_PARAMETER = 100;
    private const MAX_DIGITS = 3;
    private const MAX_DEPTH = 20;

    public function __construct(
        private readonly Connection $connection,
        private readonly ArticleFields $fields,
        private readonly ProductConditionCatalog $catalog,
        private readonly Shopware_Components_Config $config,
    ) {
    }

    /**
     * Settings of a request as changes for FacetDefinition::with(). For a new filter ($new) the necessary ones must be
     * there; a preview does not need the texts and the parameter.
     *
     * @param int|null $id filter that is changed, for the check whether a parameter is taken
     *
     * @return array{changes: FacetSettings, errors: list<FieldError>}
     */
    public function check(mixed $input, FacetDefinition $definition, ?int $id, bool $new, bool $preview = false): array
    {
        if ($input === null) {
            $input = [];
        }
        if (!\is_array($input) || ($input !== [] && array_is_list($input))) {
            return ['changes' => [], 'errors' => [['field' => 'settings', 'code' => 'type']]];
        }
        $names = $definition->names();
        $combined = $definition->type === FacetDefinition::COMBINED;
        $allowed = $combined ? [...$names, 'unsupportedConditions'] : $names;
        $errors = [];
        foreach (array_diff(array_map('strval', array_keys($input)), $allowed) as $name) {
            $errors[] = ['field' => 'settings.' . $name, 'code' => 'unknown'];
        }
        $stored = $definition->settings();
        $changes = [];
        foreach ($names as $name) {
            if ($name === 'conditions' || $name === 'streamId') {
                continue;
            }
            if (!\array_key_exists($name, $input) && !$new) {
                continue;
            }
            $value = $input[$name] ?? null;
            if (!$new && $value === $stored[$name]) {
                continue;
            }
            if ($preview && \in_array($name, ['label', 'parameter'], true)) {
                continue;
            }
            $checked = $this->setting($name, $value, $definition->type, $id);
            if (isset($checked['error'])) {
                $errors[] = ['field' => 'settings.' . $name, 'code' => $checked['error']];
            } else {
                $changes[$name] = $checked['value'];
            }
        }
        $result = $changes + $stored;
        if ($definition->type === FacetDefinition::ATTRIBUTE && (isset($changes['field']) || isset($changes['mode'])) && !\in_array($result['mode'], $this->fields->modes((string) $result['field']), true)) {
            $errors[] = ['field' => 'settings.mode', 'code' => 'option'];
        }
        if ($definition->type === FacetDefinition::VARIANT && (isset($changes['groupIds']) || isset($changes['expandGroupIds']))) {
            if (array_diff((array) $result['expandGroupIds'], (array) $result['groupIds']) !== []) {
                $errors[] = ['field' => 'settings.expandGroupIds', 'code' => 'option'];
            }
        }
        if ($combined) {
            $checked = $this->conditions($input, $stored, $new);
            $changes += $checked['changes'];
            array_push($errors, ...$checked['errors']);
        }

        return ['changes' => $changes, 'errors' => $errors];
    }

    /**
     * Whether a parameter is already used by the listing itself.
     */
    public function isReserved(string $parameter): bool
    {
        $aliases = [];
        foreach (explode(',', (string) $this->config->get('seoQueryAlias', '')) as $alias) {
            $aliases[] = strtolower(trim(explode('=', $alias)[1] ?? ''));
        }

        return \in_array($parameter, self::RESERVED, true) || \in_array($parameter, $aliases, true);
    }

    /**
     * @return array{value: string|int|list<int>|null, error?: string}
     */
    private function setting(string $name, mixed $value, string $type, ?int $id): array
    {
        return match ($name) {
            'label' => self::text($value, true),
            'suffix' => self::text($value ?? '', false),
            'digits' => self::number($value ?? 2, 0, self::MAX_DIGITS),
            'depth' => self::number($value, 1, self::MAX_DEPTH),
            'field' => $this->field($value),
            'mode' => ['value' => \is_string($value) ? $value : ''] + (\in_array($value, FacetDefinition::MODES, true) ? [] : ['error' => $value === null ? 'required' : 'option']),
            'parameter' => $this->parameter($value, $id),
            'template' => $value === null || $value === '' ? ['value' => null] : (
                \is_string($value) && mb_strlen($value) <= self::MAX_TEXT && preg_match(self::TEMPLATE, $value) === 1 ? ['value' => $value] : ['value' => null, 'error' => 'template']
            ),
            'groupIds', 'expandGroupIds' => $this->groups($value ?? []),
            default => ['value' => null, 'error' => 'unknown'],
        };
    }

    /**
     * @return array{value: string, error?: string}
     */
    private static function text(mixed $value, bool $required): array
    {
        if (!\is_string($value)) {
            return ['value' => '', 'error' => $value === null ? 'required' : 'type'];
        }
        $value = trim($value);

        return ['value' => $value] + match (true) {
            $value === '' && $required => ['error' => 'required'],
            mb_strlen($value) > self::MAX_TEXT => ['error' => 'length'],
            strip_tags($value) !== $value => ['error' => 'html'],
            default => [],
        };
    }

    /**
     * @return array{value: int, error?: string}
     */
    private static function number(mixed $value, int $min, int $max): array
    {
        if (!\is_int($value)) {
            return ['value' => $min, 'error' => $value === null ? 'required' : 'type'];
        }

        return ['value' => $value] + ($value < $min ? ['error' => 'min'] : ($value > $max ? ['error' => 'max'] : []));
    }

    /**
     * @return array{value: string, error?: string}
     */
    private function field(mixed $value): array
    {
        $name = \is_string($value) ? $this->fields->names()[strtolower($value)] ?? null : null;

        return $name !== null ? ['value' => $name] : ['value' => '', 'error' => $value === null || $value === '' ? 'required' : 'option'];
    }

    /**
     * @return array{value: string, error?: string}
     */
    private function parameter(mixed $value, ?int $id): array
    {
        if (!\is_string($value) || $value === '') {
            return ['value' => '', 'error' => $value === null || $value === '' ? 'required' : 'type'];
        }

        return ['value' => $value] + match (true) {
            \strlen($value) > self::MAX_PARAMETER => ['error' => 'length'],
            preg_match(self::PARAMETER, $value) !== 1 => ['error' => 'parameter'],
            $this->isReserved($value) => ['error' => 'reserved'],
            $this->isTaken($value, $id) => ['error' => 'taken'],
            default => [],
        };
    }

    private function isTaken(string $parameter, ?int $id): bool
    {
        foreach ($this->connection->fetchFirstColumn('SELECT facet FROM s_search_custom_facet WHERE id <> ?', [$id ?? 0]) as $json) {
            if ((FacetDefinition::read((string) $json)->settings()['parameter'] ?? null) === $parameter) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{value: list<int>, error?: string}
     */
    private function groups(mixed $value): array
    {
        if (!\is_array($value) || !array_is_list($value) || array_filter($value, static fn (mixed $id): bool => !\is_int($id) || $id < 1) !== []) {
            return ['value' => [], 'error' => 'type'];
        }
        $ids = array_values(array_unique($value));
        $found = $ids === [] ? [] : $this->connection->fetchFirstColumn('SELECT id FROM s_article_configurator_groups WHERE id IN (?)', [$ids], [ArrayParameterType::INTEGER]);

        return ['value' => $ids] + (array_diff($ids, array_map('intval', $found)) !== [] ? ['error' => 'not_found'] : []);
    }

    /**
     * Either a product stream or conditions of the filter itself; choosing a stream removes the conditions, as in the
     * Ext JS backend.
     *
     * @param array<array-key, mixed> $input
     * @param FacetSettings           $stored
     *
     * @return array{changes: FacetSettings, errors: list<FieldError>}
     */
    private function conditions(array $input, array $stored, bool $new): array
    {
        $streamId = \array_key_exists('streamId', $input) ? $input['streamId'] : $stored['streamId'] ?? null;
        $changed = array_intersect_key($input, ['streamId' => 1, 'conditions' => 1, 'unsupportedConditions' => 1]) !== [];
        if (!$changed && !$new) {
            return ['changes' => [], 'errors' => []];
        }
        if ($streamId !== null) {
            if (!\is_int($streamId) || $streamId < 1) {
                return ['changes' => [], 'errors' => [['field' => 'settings.streamId', 'code' => 'type']]];
            }
            if ($streamId !== ($stored['streamId'] ?? null) && $this->connection->fetchOne('SELECT 1 FROM s_product_streams WHERE id = ?', [$streamId]) === false) {
                return ['changes' => [], 'errors' => [['field' => 'settings.streamId', 'code' => 'not_found']]];
            }

            return ['changes' => ['streamId' => $streamId, 'conditions' => '{}'], 'errors' => []];
        }
        $current = $this->catalog->read(\is_string($stored['conditions'] ?? null) ? $stored['conditions'] : null);
        $kept = $current['unsupported'];
        $errors = [];
        $keys = $input['unsupportedConditions'] ?? null;
        if ($keys !== null) {
            if (!\is_array($keys) || !array_is_list($keys) || array_filter($keys, static fn (mixed $key): bool => !\is_string($key) || !\array_key_exists($key, $kept)) !== []) {
                $errors[] = ['field' => 'settings.unsupportedConditions', 'code' => 'option'];
            } else {
                $kept = array_intersect_key($kept, array_flip($keys));
            }
        }
        $checked = \array_key_exists('conditions', $input)
            ? $this->catalog->check($input['conditions'], $current['conditions'], 'settings.conditions')
            : ['conditions' => $current['conditions'], 'errors' => []];
        array_push($errors, ...$checked['errors']);
        $json = $errors === [] ? $this->catalog->toStored($checked['conditions'], $kept) : null;
        if ($errors === [] && $json === null) {
            $errors[] = ['field' => 'settings.conditions', 'code' => 'required'];
        }

        return ['changes' => ['streamId' => null, 'conditions' => $json ?? '{}'], 'errors' => $errors];
    }
}
