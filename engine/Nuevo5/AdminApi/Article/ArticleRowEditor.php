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

namespace Nuevo5\AdminApi\Article;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Controller\ArticleChangeGuard;
use Nuevo5\AdminApi\Form\ArticlePriceRows;
use Nuevo5\AdminApi\Http\ProblemException;

/**
 * Row editing of the article overview (step C3c13, docs/BACKEND-ARCHITEKTUR.md), in place of "editSingleArticle" of
 * the Ext JS module (row editor of the list, Shopware_Controllers_Backend_ArticleList::saveSingleEntityAction,
 * MultiEdit\Resource\Product::save).
 *
 * The Ext JS module set the values directly on the Doctrine models (every field of article, variant and free text
 * fields except ids, manufacturer and tax) and stored the gross price of the customer group "EK" as net price from
 * quantity 1, without the checks of the article module. Here a row changes the fields of the list ({@see self::FIELDS})
 * and the free text fields of s_articles_attributes that the mass editing can change, with the checks of the article
 * page (ArticleInput: length, unique article number; prices as ArticlePriceInput), and saves through the REST
 * resources like the mass editing ({@see ArticleMassEditor::apply()}): events, cache, SEO and the price history (R7)
 * run as on the article page.
 *
 * Values: name (required), number (required), ean and supplierNumber (null empties), active, highlight (article),
 * variantActive, lastStock (booleans), inStock, stockMin (whole numbers), releaseDate ("YYYY-MM-DD" or null), price
 * and pseudoPrice (gross of the customer group "EK" from quantity 1, as the list shows them; for a group without tax
 * input converted to net; pseudoPrice null removes it), "attr.<column>" (free text fields; null empties).
 *
 * Errors are reported with the name of the value as field, so that a client can show them at the cell.
 */
final class ArticleRowEditor
{
    /**
     * Customer group of the price column, as in the Ext JS list (Price_price: pricegroup "EK", from 1).
     */
    public const CUSTOMER_GROUP = 'EK';

    /**
     * Fields of the row: name => [scope, type]. Text fields are checked by ArticleInput when saving, the others by
     * MassEditOperations::check() with the operator "set" (or "clear" for null).
     */
    public const FIELDS = [
        'name' => [MassEditOperations::SCOPE_ARTICLE, 'text'],
        'active' => [MassEditOperations::SCOPE_ARTICLE, 'boolean'],
        'highlight' => [MassEditOperations::SCOPE_ARTICLE, 'boolean'],
        'number' => [MassEditOperations::SCOPE_VARIANT, 'text'],
        'variantActive' => [MassEditOperations::SCOPE_VARIANT, 'boolean'],
        'inStock' => [MassEditOperations::SCOPE_VARIANT, 'integer'],
        'stockMin' => [MassEditOperations::SCOPE_VARIANT, 'integer'],
        'lastStock' => [MassEditOperations::SCOPE_VARIANT, 'boolean'],
        'releaseDate' => [MassEditOperations::SCOPE_VARIANT, 'date'],
        'ean' => [MassEditOperations::SCOPE_VARIANT, 'text'],
        'supplierNumber' => [MassEditOperations::SCOPE_VARIANT, 'text'],
        'price' => [MassEditOperations::SCOPE_PRICE, 'number'],
        'pseudoPrice' => [MassEditOperations::SCOPE_PRICE, 'number'],
    ];

    /**
     * Text fields that cannot be empty.
     */
    private const REQUIRED = ['name', 'number'];

    /**
     * Values of one request: the fields of the row and some free text fields.
     */
    private const MAX_VALUES = 60;

    public function __construct(
        private readonly Connection $connection,
        private readonly ArticleMassEditor $editor,
    ) {
    }

    /**
     * Checks the values of a row. Free text fields: the descriptions of AttributeForm::describe(); only those the
     * mass editing can change. $grossInput: whether the customer group "EK" enters gross prices.
     *
     * @param list<array<string, mixed>> $attributeFields
     *
     * @return array{operations: list<MassEditOperation>, errors: list<array{field: string, code: string}>}
     */
    public static function operations(mixed $values, array $attributeFields, bool $grossInput, float $taxRate): array
    {
        if (!\is_array($values) || $values === [] || array_is_list($values)) {
            return ['operations' => [], 'errors' => [['field' => 'values', 'code' => \is_array($values) && $values === [] ? 'required' : 'type']]];
        }
        if (\count($values) > self::MAX_VALUES) {
            return ['operations' => [], 'errors' => [['field' => 'values', 'code' => 'length']]];
        }

        $operations = [];
        $errors = [];
        $items = [];
        $names = [];
        foreach ($values as $name => $value) {
            $name = (string) $name;
            $field = self::FIELDS[$name] ?? null;
            if ($field === null && !str_starts_with($name, ArticleFilterFields::ATTRIBUTE_PREFIX)) {
                $errors[] = ['field' => $name, 'code' => 'unknown'];
                continue;
            }
            if ($field !== null && $field[1] === 'text') {
                if ($value === null) {
                    if (\in_array($name, self::REQUIRED, true)) {
                        $errors[] = ['field' => $name, 'code' => 'required'];
                    } else {
                        $operations[] = new MassEditOperation($name, 'clear', null, null, $field[0], 'text');
                    }
                    continue;
                }
                if (!\is_string($value)) {
                    $errors[] = ['field' => $name, 'code' => 'type'];
                    continue;
                }
                // Length and the unique article number are checked with the checks of the article page when saving
                $operations[] = new MassEditOperation($name, 'set', $value, null, $field[0], 'text');
                continue;
            }

            $item = ['field' => $name, 'operator' => 'set', 'value' => $value];
            if ($value === null) {
                if ($name === 'pseudoPrice') {
                    // "No pseudo price" is stored as 0, as the Ext JS backend does
                    $item['value'] = 0;
                } elseif ($field === null || $name === 'releaseDate') {
                    $item['operator'] = 'clear';
                } else {
                    $errors[] = ['field' => $name, 'code' => 'required'];
                    continue;
                }
            }
            if ($field !== null && $field[0] === MassEditOperations::SCOPE_PRICE) {
                $item['customerGroup'] = self::CUSTOMER_GROUP;
                if (!$grossInput && (\is_int($item['value']) || \is_float($item['value']))) {
                    // The list shows gross prices; the customer group enters net prices
                    $item['value'] = round((float) $item['value'] * 100 / (100 + $taxRate), 2);
                }
            }
            $items[] = $item;
            $names[] = $name;
        }

        if ($items !== []) {
            $checked = MassEditOperations::check($items, $attributeFields, [self::CUSTOMER_GROUP]);
            foreach ($checked['errors'] as $error) {
                $errors[] = self::rowError($error, $names);
            }
            if ($checked['errors'] === []) {
                $operations = array_merge($operations, $checked['operations']);
            }
        }

        return ['operations' => $errors === [] ? $operations : [], 'errors' => $errors];
    }

    /**
     * "changed" as stored ("YYYY-MM-DD HH:MM:SS"): the list gives it as ISO 8601 in the time zone of the server, the
     * article page as stored; both are accepted.
     */
    public static function changed(mixed $value): mixed
    {
        if (\is_string($value) && preg_match('/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}:\d{2})(?:[+-]\d{2}:\d{2}|Z)?$/', $value, $match) === 1) {
            return $match[1] . ' ' . $match[2];
        }

        return $value;
    }

    /**
     * Saves the values of one row (variant): "changed" of the last read of the list (409 with code "changed" if the
     * article was saved in the meantime, unless "force"), "values" as described above. Errors become 422 with one
     * entry per value.
     *
     * @param array<string, mixed> $body
     *
     * @return array{saved: bool, warnings: list<array{customerGroupKey: string, from: int, previousFrom: int, code: string}>}
     */
    public function save(int $variantId, array $body): array
    {
        foreach (array_keys($body) as $key) {
            if (!\in_array($key, ['changed', 'force', 'values'], true)) {
                throw ProblemException::invalidFields([['field' => (string) $key, 'code' => 'unknown']]);
            }
        }
        $row = $this->connection->fetchAssociative(
            'SELECT d.articleID, COALESCE(t.tax, 0) AS tax
             FROM s_articles_details d
             INNER JOIN s_articles a ON a.id = d.articleID
             LEFT JOIN s_core_tax t ON t.id = a.taxID
             WHERE d.id = ?',
            [$variantId]
        );
        if ($row === false) {
            throw ProblemException::notFound('Unknown variant.');
        }
        if (\array_key_exists('changed', $body)) {
            $body['changed'] = self::changed($body['changed']);
        }
        $body = ArticleChangeGuard::check($this->connection, (int) $row['articleID'], $body);

        $grossInput = ArticlePriceRows::taxInputs($this->connection)[self::CUSTOMER_GROUP] ?? true;
        $checked = self::operations($body['values'] ?? null, $this->editor->attributeFields(), $grossInput, (float) $row['tax']);
        if ($checked['errors'] !== []) {
            throw ProblemException::invalidFields($checked['errors']);
        }

        $result = $this->editor->apply($variantId, true, $checked['operations'], true);
        if ($result['state'] === 'failed') {
            if (\in_array('not_found', array_column($result['errors'], 'code'), true)) {
                throw ProblemException::notFound('Unknown variant.');
            }
            throw ProblemException::invalidFields($result['errors']);
        }

        return ['saved' => $result['state'] === 'done', 'warnings' => $result['warnings']];
    }

    /**
     * Error of MassEditOperations::check() ("operations.<index>.<key>") with the name of the value as field.
     *
     * @param array{field: string, code: string} $error
     * @param list<string>                       $names
     *
     * @return array{field: string, code: string}
     */
    private static function rowError(array $error, array $names): array
    {
        if (preg_match('/^operations\.(\d+)\.(\w+)/', $error['field'], $match) !== 1 || !isset($names[(int) $match[1]])) {
            return ['field' => 'values', 'code' => $error['code']];
        }
        $name = $names[(int) $match[1]];
        if ($match[2] === 'field') {
            return ['field' => $name, 'code' => 'unknown'];
        }
        // An empty value for a field without "clear" (e.g. a yes/no free text field)
        if ($match[2] === 'operator') {
            return ['field' => $name, 'code' => 'required'];
        }

        return ['field' => $name, 'code' => $error['code']];
    }
}
