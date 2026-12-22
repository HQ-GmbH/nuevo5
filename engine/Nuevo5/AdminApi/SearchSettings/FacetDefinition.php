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

use InvalidArgumentException;
use Shopware\Bundle\SearchBundle\Facet as F;
use Shopware\Bundle\StoreFrontBundle\Gateway\DBAL\Hydrator\CustomListingHydrator;

/**
 * Definition of a filter as stored in s_search_custom_facet.facet: {"class name": {named constructor arguments}}.
 * The Admin API speaks of types and settings; class names never come from a client.
 *
 * Classes of plugins have the type "unknown" and stay as they are. The same goes for stored arguments this class does
 * not know and for further classes behind the first, which the shop ignores.
 *
 * @phpstan-type FacetSettings array<string, string|int|list<int>|null>
 */
final class FacetDefinition
{
    public const UNKNOWN = 'unknown';
    public const CATEGORY = 'category';
    public const VARIANT = 'variant';
    public const ATTRIBUTE = 'attribute';
    public const COMBINED = 'combined';

    /**
     * Types a user can create; the others exist once each.
     */
    public const CREATABLE = [self::ATTRIBUTE, self::COMBINED];

    public const MODES = [
        F\ProductAttributeFacet::MODE_VALUE_LIST_RESULT,
        F\ProductAttributeFacet::MODE_RADIO_LIST_RESULT,
        F\ProductAttributeFacet::MODE_BOOLEAN_RESULT,
        F\ProductAttributeFacet::MODE_RANGE_RESULT,
    ];

    private const LABEL = ['label' => ['label', 'text']];
    private const RANGE = self::LABEL + ['suffix' => ['suffix', 'text'], 'digits' => ['digits', 'number']];

    /**
     * Type => class and settings, setting => stored name and kind
     */
    private const TYPES = [
        self::CATEGORY => [F\CategoryFacet::class, self::LABEL + ['depth' => ['depth', 'number']]],
        'manufacturer' => [F\ManufacturerFacet::class, self::LABEL],
        'price' => [F\PriceFacet::class, self::LABEL],
        'shippingFree' => [F\ShippingFreeFacet::class, self::LABEL],
        'immediateDelivery' => [F\ImmediateDeliveryFacet::class, self::LABEL],
        'voteAverage' => [F\VoteAverageFacet::class, self::LABEL],
        'property' => [F\PropertyFacet::class, []],
        self::VARIANT => [F\VariantFacet::class, ['groupIds' => ['groupIds', 'ids'], 'expandGroupIds' => ['expandGroupIds', 'ids']]],
        'weight' => [F\WeightFacet::class, self::RANGE],
        'length' => [F\LengthFacet::class, self::RANGE],
        'height' => [F\HeightFacet::class, self::RANGE],
        'width' => [F\WidthFacet::class, self::RANGE],
        self::ATTRIBUTE => [F\ProductAttributeFacet::class, self::RANGE + [
            'field' => ['field', 'text'],
            'mode' => ['mode', 'text'],
            'parameter' => ['formFieldName', 'text'],
            'template' => ['template', 'nullable'],
        ]],
        self::COMBINED => [F\CombinedConditionFacet::class, self::LABEL + [
            'parameter' => ['requestParameter', 'text'],
            'streamId' => ['streamId', 'id'],
            // JSON within the JSON, as the shop expects it
            'conditions' => ['conditions', 'json'],
        ]],
    ];

    /**
     * @param array<array-key, mixed> $stored
     */
    private function __construct(
        public readonly string $type,
        public readonly string $className,
        private readonly array $stored,
    ) {
    }

    public static function read(?string $json): self
    {
        $stored = json_decode((string) $json, true);
        $stored = \is_array($stored) ? $stored : [];
        $className = (string) array_key_first($stored);
        foreach (self::TYPES as $type => [$class]) {
            if (strcasecmp($class, ltrim($className, '\\')) === 0) {
                return new self($type, $className, $stored);
            }
        }

        return new self(self::UNKNOWN, $className, $stored);
    }

    public static function create(string $type): self
    {
        if (!\in_array($type, self::CREATABLE, true)) {
            throw new InvalidArgumentException(sprintf('Filters of the type "%s" cannot be created.', $type));
        }

        return new self($type, self::TYPES[$type][0], [self::TYPES[$type][0] => []]);
    }

    /**
     * Names of the settings of the type, empty for "unknown".
     *
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys(self::TYPES[$this->type][1] ?? []);
    }

    /**
     * Every setting of the type; "conditions" as JSON text.
     *
     * @return FacetSettings
     */
    public function settings(): array
    {
        $arguments = $this->arguments();
        $settings = [];
        foreach (self::TYPES[$this->type][1] ?? [] as $name => [$key, $kind]) {
            $value = $arguments[$key] ?? null;
            $settings[$name] = match ($kind) {
                'number' => is_numeric($value) ? (int) $value : null,
                'id' => is_numeric($value) && (int) $value > 0 ? (int) $value : null,
                'ids' => self::ids($value),
                'json' => \is_array($value) ? (string) json_encode($value) : (\is_string($value) ? $value : ''),
                'nullable' => \is_scalar($value) && (string) $value !== '' ? (string) $value : null,
                default => \is_scalar($value) ? (string) $value : '',
            };
        }

        return $settings;
    }

    /**
     * JSON with the given settings changed and everything else as it was.
     *
     * @param FacetSettings $changes
     */
    public function with(array $changes): string
    {
        if ($this->type === self::UNKNOWN) {
            throw new InvalidArgumentException('An unknown filter cannot be changed.');
        }
        $arguments = $this->arguments();
        foreach ($changes as $name => $value) {
            [$key, $kind] = self::TYPES[$this->type][1][$name] ?? throw new InvalidArgumentException(sprintf('Unknown setting "%s".', $name));
            if ($kind === 'id' && $value === null) {
                // The shop looks up the stream as soon as the key exists
                unset($arguments[$key]);
                continue;
            }
            $arguments[$key] = $kind === 'ids' && \is_array($value) ? ($value === [] ? '' : '|' . implode('|', $value) . '|') : $value;
        }

        return json_encode([$this->className => $arguments] + $this->stored, JSON_THROW_ON_ERROR);
    }

    /**
     * Setting of a kind that is text; the settings also hold numbers and lists.
     */
    public static function text(mixed $setting): string
    {
        return \is_string($setting) ? $setting : '';
    }

    /**
     * Label the shop shows in the language of each shop as long as nobody changes it.
     */
    public function defaultLabel(): ?string
    {
        return CustomListingHydrator::DEFAULT_FACET_LABELS[self::TYPES[$this->type][0] ?? ''][0] ?? null;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function arguments(): array
    {
        $arguments = $this->stored[$this->className] ?? null;

        return \is_array($arguments) ? $arguments : [];
    }

    /**
     * @return list<int>
     */
    private static function ids(mixed $value): array
    {
        $ids = [];
        foreach (\is_array($value) ? $value : explode('|', \is_scalar($value) ? (string) $value : '') as $id) {
            if (is_numeric($id) && (int) $id > 0) {
                $ids[(int) $id] = (int) $id;
            }
        }

        return array_values($ids);
    }
}
