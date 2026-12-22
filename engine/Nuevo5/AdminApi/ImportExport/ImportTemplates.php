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

namespace Nuevo5\AdminApi\ImportExport;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Nuevo5\AdminApi\Http\ProblemException;

/**
 * Templates of the article import (s_nuevo5_article_import_templates, migration 3180): the assignment of the columns
 * of a file to the fields (field => column header) with the options, under a name, for all users with the privilege
 * to import. Also the example file of a template or of the default columns ({@see self::example()}).
 */
final class ImportTemplates
{
    public const TABLE = 's_nuevo5_article_import_templates';

    public const MAX_TEMPLATES = 200;

    /**
     * Columns of the example file without a template.
     */
    public const EXAMPLE_FIELDS = ['number', 'name', 'active', 'supplier', 'tax', 'description', 'categories', 'inStock', 'shippingTime', 'ean', 'unit', 'purchaseUnit', 'referenceUnit'];

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return list<array{id: int, name: string, mapping: array<mixed>, options: array<mixed>, userName: string, changedAt: string|null}>
     */
    public function list(): array
    {
        return array_map(self::present(...), $this->connection->fetchAllAssociative('SELECT * FROM ' . self::TABLE . ' ORDER BY name'));
    }

    /**
     * @return array{id: int, name: string, mapping: array<mixed>, options: array<mixed>, userName: string, changedAt: string|null}
     */
    public function get(int $id): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM ' . self::TABLE . ' WHERE id = ?', [$id]);
        if ($row === false) {
            throw ProblemException::notFound('Unknown template.');
        }

        return self::present($row);
    }

    /**
     * Creates ($id null) or changes a template. Body: name, mapping (field => column header), options.
     *
     * @param array<string, mixed>                $body
     * @param array<string, array<string, mixed>> $fields
     */
    public function save(?int $id, array $body, array $fields, string $userName): int
    {
        $errors = [];
        foreach (array_keys($body) as $key) {
            if (!\in_array($key, ['name', 'mapping', 'options'], true)) {
                $errors[] = ['field' => (string) $key, 'code' => 'unknown'];
            }
        }
        $name = $body['name'] ?? null;
        if (!\is_string($name) || trim($name) === '' || mb_strlen(trim($name)) > 100) {
            $errors[] = ['field' => 'name', 'code' => \is_string($name) && trim($name) !== '' ? 'length' : 'required'];
        }
        $mapping = $body['mapping'] ?? null;
        if (!\is_array($mapping) || $mapping === [] || array_is_list($mapping)) {
            $errors[] = ['field' => 'mapping', 'code' => 'type'];
        } else {
            foreach ($mapping as $field => $header) {
                if (!isset($fields[(string) $field])) {
                    $errors[] = ['field' => 'mapping.' . $field, 'code' => 'unknown'];
                } elseif (!\is_string($header) || trim($header) === '' || mb_strlen($header) > 255) {
                    $errors[] = ['field' => 'mapping.' . $field, 'code' => 'type'];
                }
            }
            if (!isset($mapping[ArticleTableFields::KEY])) {
                $errors[] = ['field' => 'mapping.' . ArticleTableFields::KEY, 'code' => 'required'];
            }
        }
        $options = $body['options'] ?? [];
        if (!\is_array($options)) {
            $errors[] = ['field' => 'options', 'code' => 'type'];
            $options = [];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        $options = array_diff_key(ArticleImportRuns::options($options, 'csv', array_keys(ArticleImportRuns::DEFAULT_OPTIONS)), ['format' => true]);
        \assert(\is_string($name) && \is_array($mapping));

        $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');
        $data = [
            'name' => trim($name),
            'mapping' => RunStore::json(array_map(static fn (mixed $header): string => trim((string) $header), $mapping)),
            'options' => RunStore::json($options),
            'user_name' => mb_substr($userName, 0, 255),
            'changed_at' => $now,
        ];
        try {
            if ($id === null) {
                if ((int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::TABLE) >= self::MAX_TEMPLATES) {
                    throw RunStore::conflict('Too many templates; delete old ones first.', 'too_many');
                }
                $this->connection->insert(self::TABLE, $data + ['created_at' => $now]);

                return (int) $this->connection->lastInsertId();
            }
            $this->get($id);
            $this->connection->update(self::TABLE, $data, ['id' => $id]);
        } catch (UniqueConstraintViolationException) {
            throw ProblemException::invalidFields([['field' => 'name', 'code' => 'taken']]);
        }

        return $id;
    }

    public function delete(int $id): void
    {
        $this->get($id);
        $this->connection->delete(self::TABLE, ['id' => $id]);
    }

    /**
     * Header and two example rows: the columns of a template, or the default columns with the price of every customer
     * group of the shops. The first row has one price, the second graduated prices.
     *
     * @param array<string, array<string, mixed>> $fields
     * @param array<string, string>|null          $mapping     field => column header of a template
     * @param list<string>                        $priceGroups customer groups with a price column (without template)
     * @param string|null                         $unit        a unit of the shop; without one the base price stays empty
     *
     * @return array{header: list<string>, rows: list<list<string|int|float|null>>}
     */
    public static function example(array $fields, ?array $mapping, float $taxRate, array $priceGroups, string $decimal, ?string $unit = null): array
    {
        if ($mapping === null) {
            $names = self::EXAMPLE_FIELDS;
            foreach ($priceGroups as $group) {
                $names[] = ArticleTableFields::PRICE_PREFIX . $group;
            }
            $mapping = array_combine($names, $names);
        }
        $header = [];
        $rows = [[], []];
        foreach ($mapping as $name => $column) {
            $field = $fields[$name] ?? null;
            if ($field === null) {
                continue;
            }
            $header[] = $column;
            foreach ([0, 1] as $index) {
                $rows[$index][] = self::exampleValue((string) $name, $field, $index, $taxRate, $decimal, $unit);
            }
        }

        return ['header' => $header, 'rows' => $rows];
    }

    /**
     * @param array<string, mixed> $field
     */
    private static function exampleValue(string $name, array $field, int $index, float $taxRate, string $decimal, ?string $unit): string|int|float|null
    {
        $value = match ($name) {
            'number' => 'BEISPIEL-' . ($index + 1),
            'name' => $index === 0 ? 'Beispielartikel' : 'Beispielartikel mit Staffelpreisen',
            'supplier' => 'Beispiel-Hersteller',
            'tax' => $taxRate,
            'description' => 'Kurzbeschreibung des Artikels',
            'descriptionLong' => '<p>Beschreibung des Artikels</p>',
            'shippingTime' => '3',
            'ean' => $index === 0 ? '4006381333931' : null,
            'categories' => null,
            'unit' => $unit,
            'purchaseUnit' => $unit !== null ? 0.75 : null,
            'referenceUnit' => $unit !== null ? 1.0 : null,
            'width' => 20.0,
            'height' => 10.0,
            'length' => 30.0,
            default => null,
        };
        if ($value !== null || \in_array($name, ['ean', 'categories', ...ImportUnits::BASE_PRICE_FIELDS], true)) {
            return \is_float($value) ? TableValues::format('number', $value, $decimal) : $value;
        }

        return match ((string) $field['type']) {
            'boolean' => 1,
            'integer' => 10,
            'number' => str_starts_with($name, ArticleTableFields::PSEUDO_PRICE_PREFIX) ? null : 1.5,
            'date' => '2027-01-31',
            'datetime' => '2027-01-31 12:00:00',
            'prices' => $index === 0 ? TableValues::formatPrices([['from' => 1, 'price' => 19.99]], $decimal) : TableValues::formatPrices([['from' => 1, 'price' => 19.99], ['from' => 10, 'price' => 17.99]], $decimal),
            'select' => \is_array($field['options'] ?? null) && \is_array($field['options'][0] ?? null) && \is_scalar($field['options'][0]['value'] ?? null) ? (string) $field['options'][0]['value'] : null,
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{id: int, name: string, mapping: array<mixed>, options: array<mixed>, userName: string, changedAt: string|null}
     */
    private static function present(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'mapping' => RunStore::decode($row['mapping']),
            'options' => RunStore::decode($row['options']),
            'userName' => (string) $row['user_name'],
            'changedAt' => RunStore::dateTime($row['changed_at']),
        ];
    }
}
