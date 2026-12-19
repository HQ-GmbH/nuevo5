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

namespace Nuevo5\AdminApi\Form;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use RuntimeException;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\OrderNumberValidator\Exception\InvalidOrderNumberException;
use Shopware\Components\OrderNumberValidator\OrderNumberValidatorInterface;
use Shopware\Models\Article\Article as Product;
use Shopware\Models\Article\Repository as ProductRepository;
use Shopware_Components_Config;

/**
 * Master data of an article and its main variant (step C3c2, docs/BACKEND-ARCHITEKTUR.md): checks the fields of the
 * detail window of the Ext JS article module ("Stammdaten", "Einstellungen", "Grundpreisberechnung", "Beschreibung",
 * "Meta-Informationen") on the server and turns them into parameters of the article resource of the REST API.
 *
 * The article number is checked as in the Ext JS backend: unique over all variants (Article\Repository::
 * getValidateNumberQuery, used by Shopware_Controllers_Backend_Article::validateNumberAction) and with the pattern
 * of the core (OrderNumberValidatorInterface, setting shopware.product.orderNumberRegex), which the model checks
 * again when saving. HTML of the description is stored as it is, like TinyMCE in the Ext JS backend and the REST API.
 *
 * Error codes: "type", "required", "length", "min", "max", "option", "format" (article number pattern), "taken"
 * (article number of another variant), "unknown".
 */
final class ArticleInput
{
    public const MAX_HTML_LENGTH = 1000000;

    public const MAX_TEXT_LENGTH = 65535;

    public const ARTICLE_FIELDS = [
        'name', 'supplierId', 'supplierName', 'taxId', 'active', 'highlight', 'description', 'descriptionLong', 'keywords',
        'metaTitle', 'added', 'pseudoSales', 'notification', 'template', 'priceGroupId', 'priceGroupActive',
        'hiddenForCustomerGroups', 'mainVariant', 'attributes', 'prices',
    ];

    public const VARIANT_FIELDS = [
        'number', 'additionalText', 'inStock', 'stockMin', 'lastStock', 'shippingTime', 'releaseDate', 'weight', 'width',
        'height', 'length', 'ean', 'supplierNumber', 'purchasePrice', 'unitId', 'purchaseUnit', 'referenceUnit',
        'packUnit', 'minPurchase', 'purchaseSteps', 'maxPurchase', 'shippingFree',
    ];

    private const MAX_INT = 2147483647;

    /**
     * Columns decimal(10,3) of s_articles_details (weight, width, height, length, reference unit)
     */
    private const MAX_DECIMAL = 9999999.999;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly OrderNumberValidatorInterface $numberValidator,
        private readonly Shopware_Components_Config $config,
    ) {
    }

    /**
     * Templates of the setting "detailTemplates" ("file:Name;…"), as Shopware_Controllers_Backend_Article::getTemplates.
     *
     * @return list<array{value: string, label: string}>
     */
    public function templates(): array
    {
        $templates = [];
        foreach (explode(';', (string) $this->config->get('detailTemplates')) as $entry) {
            if (trim($entry) === '') {
                continue;
            }
            $parts = explode(':', $entry, 2);
            $templates[] = ['value' => trim($parts[0]), 'label' => trim($parts[1] ?? $parts[0])];
        }

        return $templates;
    }

    /**
     * Suggestion for the number of a new article, as Shopware_Controllers_Backend_Article::getNewArticleData: the
     * prefix of the setting "backendAutoOrderNumberPrefix" and the next free number of the range "articleordernumber".
     * The range is advanced only when an article is saved with the suggested number ({@see self::advanceNumberRange()}).
     *
     * @return array{number: string, autoNumber: int|null}
     */
    public function numberSuggestion(): array
    {
        $prefix = (string) $this->config->get('backendAutoOrderNumberPrefix');
        $number = $this->connection->fetchOne("SELECT number FROM s_order_number WHERE name = 'articleordernumber'");
        if ($number === false || !is_numeric($number)) {
            return ['number' => '', 'autoNumber' => null];
        }
        $number = (int) $number;
        do {
            ++$number;
        } while ($this->connection->fetchOne('SELECT id FROM s_articles_details WHERE ordernumber = ?', [$prefix . $number]) !== false);

        return ['number' => $prefix . $number, 'autoNumber' => $number];
    }

    /**
     * Advances the number range "articleordernumber" after an article was saved with a suggested number, as
     * Shopware_Controllers_Backend_Article::increaseAutoNumber. Unlike there, the range never goes back.
     */
    public function advanceNumberRange(string $savedNumber): void
    {
        $prefix = (string) $this->config->get('backendAutoOrderNumberPrefix');
        if ($prefix !== '' && !str_starts_with($savedNumber, $prefix)) {
            return;
        }
        $number = substr($savedNumber, \strlen($prefix));
        if (!ctype_digit($number) || \strlen($number) > 9) {
            return;
        }
        $this->connection->executeStatement(
            "UPDATE s_order_number SET number = ? WHERE name = 'articleordernumber' AND number < ?",
            [(int) $number, (int) $number]
        );
    }

    /**
     * Error code for an article number, or null if it may be used by the variant (null for a new variant).
     */
    public function numberError(mixed $number, ?int $variantId): ?string
    {
        if (!\is_string($number)) {
            return 'type';
        }
        if (trim($number) === '') {
            return 'required';
        }
        if (mb_strlen($number) > 255) {
            return 'length';
        }
        try {
            $this->numberValidator->validate($number);
        } catch (InvalidOrderNumberException) {
            return 'format';
        }
        $repository = $this->models->getRepository(Product::class);
        if (!$repository instanceof ProductRepository) {
            throw new RuntimeException('The article repository is not available.');
        }
        if ($repository->getValidateNumberQuery($number, $variantId ?? 0)->getArrayResult() !== []) {
            return 'taken';
        }

        return null;
    }

    /**
     * Checks the master data sent by a client. Only fields that are sent are changed; when creating, name, tax,
     * manufacturer and article number are required.
     *
     * @param array<string, mixed> $body
     * @param int|null             $variantId the main variant, null when creating
     * @param string|null          $template  the stored template, which stays allowed even if it is no longer configured
     *
     * @return array{article: array<string, mixed>, variant: array<string, mixed>, errors: list<array{field: string, code: string}>}
     */
    public function check(array $body, ?int $variantId, ?string $template = null): array
    {
        $creating = $variantId === null;
        $errors = [];
        $article = [];
        $variant = [];

        foreach (array_keys($body) as $name) {
            if (!\in_array($name, self::ARTICLE_FIELDS, true)) {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        $variantBody = $body['mainVariant'] ?? [];
        if (!\is_array($variantBody) || ($variantBody !== [] && array_is_list($variantBody))) {
            $errors[] = ['field' => 'mainVariant', 'code' => 'type'];
            $variantBody = [];
        }
        foreach (array_keys($variantBody) as $name) {
            if (!\in_array($name, self::VARIANT_FIELDS, true)) {
                $errors[] = ['field' => 'mainVariant.' . $name, 'code' => 'unknown'];
            }
        }
        if ($creating) {
            foreach (['name', 'taxId'] as $name) {
                if (!\array_key_exists($name, $body)) {
                    $errors[] = ['field' => $name, 'code' => 'required'];
                }
            }
            if (!\array_key_exists('supplierId', $body) && !\array_key_exists('supplierName', $body)) {
                $errors[] = ['field' => 'supplierId', 'code' => 'required'];
            }
            if (!\array_key_exists('number', $variantBody)) {
                $errors[] = ['field' => 'mainVariant.number', 'code' => 'required'];
            }
        }

        // Article (s_articles)
        $this->text($body, 'name', 100, true, $article, $errors);
        $this->text($body, 'description', self::MAX_TEXT_LENGTH, false, $article, $errors);
        $this->text($body, 'descriptionLong', self::MAX_HTML_LENGTH, false, $article, $errors, false);
        $this->text($body, 'keywords', 255, false, $article, $errors);
        $this->text($body, 'metaTitle', 255, false, $article, $errors);
        foreach (['active', 'highlight', 'notification', 'priceGroupActive'] as $name) {
            $this->boolean($body, $name, $article, $errors);
        }
        $this->integer($body, 'pseudoSales', 0, self::MAX_INT, false, $article, $errors);
        if (\array_key_exists('added', $body)) {
            // The model sets "now" for an empty date; the Ext JS form required one
            $added = $body['added'];
            if (!\is_string($added) || !self::isDate($added)) {
                $errors[] = ['field' => 'added', 'code' => $added === null || $added === '' ? 'required' : 'type'];
            } else {
                $article['added'] = $added;
            }
        }
        if (\array_key_exists('template', $body)) {
            $value = $body['template'];
            $allowed = array_merge([''], array_column($this->templates(), 'value'), $template !== null ? [$template] : []);
            if (!\is_string($value) || !\in_array($value, $allowed, true)) {
                $errors[] = ['field' => 'template', 'code' => 'option'];
            } else {
                $article['template'] = $value;
            }
        }
        if (\array_key_exists('taxId', $body)) {
            $taxId = $body['taxId'];
            if (!\is_int($taxId) || $this->connection->fetchOne('SELECT 1 FROM s_core_tax WHERE id = ?', [$taxId]) === false) {
                $errors[] = ['field' => 'taxId', 'code' => 'option'];
            } else {
                $article['taxId'] = $taxId;
            }
        }
        if (\array_key_exists('supplierId', $body) && $body['supplierId'] !== null) {
            $supplierId = $body['supplierId'];
            if (!\is_int($supplierId) || $this->connection->fetchOne('SELECT 1 FROM s_articles_supplier WHERE id = ?', [$supplierId]) === false) {
                $errors[] = ['field' => 'supplierId', 'code' => 'option'];
            } else {
                $article['supplierId'] = $supplierId;
            }
        } elseif (\array_key_exists('supplierName', $body)) {
            // A new manufacturer by name, as the manufacturer field of the Ext JS module; an existing one with the
            // same name is used (resource: Article::prepareArticleAssociatedData)
            $name = [];
            $this->text($body, 'supplierName', 100, true, $name, $errors);
            if (isset($name['supplierName'])) {
                $article['supplier'] = $name['supplierName'];
            }
        } elseif (\array_key_exists('supplierId', $body)) {
            $errors[] = ['field' => 'supplierId', 'code' => 'required'];
        }
        if (\array_key_exists('priceGroupId', $body)) {
            $priceGroupId = $body['priceGroupId'];
            if ($priceGroupId === null) {
                // The resource only clears the association with both keys
                $article['priceGroupId'] = 0;
                $article['priceGroup'] = null;
            } elseif (!\is_int($priceGroupId) || $this->connection->fetchOne('SELECT 1 FROM s_core_pricegroups WHERE id = ?', [$priceGroupId]) === false) {
                $errors[] = ['field' => 'priceGroupId', 'code' => 'option'];
            } else {
                $article['priceGroupId'] = $priceGroupId;
            }
        }
        if (\array_key_exists('hiddenForCustomerGroups', $body)) {
            $keys = $body['hiddenForCustomerGroups'];
            $ids = \is_array($keys) && array_is_list($keys) && $keys !== [] && array_filter($keys, 'is_string') === $keys
                ? $this->connection->fetchAllKeyValue('SELECT groupkey, id FROM s_core_customergroups WHERE groupkey IN (?)', [$keys], [ArrayParameterType::STRING])
                : [];
            if (!\is_array($keys) || !array_is_list($keys) || \count($ids) !== \count(array_unique($keys))) {
                $errors[] = ['field' => 'hiddenForCustomerGroups', 'code' => 'option'];
            } else {
                $article['customerGroups'] = array_map(static fn (mixed $id): array => ['id' => (int) $id], array_values($ids));
            }
        }

        // Main variant (s_articles_details)
        if (\array_key_exists('number', $variantBody)) {
            $code = $this->numberError($variantBody['number'], $variantId);
            if ($code !== null) {
                $errors[] = ['field' => 'mainVariant.number', 'code' => $code];
            } else {
                $variant['number'] = $variantBody['number'];
            }
        }
        $prefixed = [];
        $this->text($variantBody, 'additionalText', 255, false, $variant, $prefixed);
        $this->text($variantBody, 'shippingTime', 11, false, $variant, $prefixed);
        $this->text($variantBody, 'ean', 255, false, $variant, $prefixed);
        $this->text($variantBody, 'supplierNumber', 255, false, $variant, $prefixed);
        $this->text($variantBody, 'packUnit', 255, false, $variant, $prefixed);
        $this->integer($variantBody, 'inStock', -self::MAX_INT - 1, self::MAX_INT, false, $variant, $prefixed);
        $this->integer($variantBody, 'stockMin', 0, self::MAX_INT, true, $variant, $prefixed);
        $this->integer($variantBody, 'minPurchase', 1, self::MAX_INT, false, $variant, $prefixed);
        $this->integer($variantBody, 'purchaseSteps', 0, self::MAX_INT, true, $variant, $prefixed);
        $this->integer($variantBody, 'maxPurchase', 0, self::MAX_INT, true, $variant, $prefixed);
        foreach (['lastStock', 'shippingFree'] as $name) {
            $this->boolean($variantBody, $name, $variant, $prefixed);
        }
        foreach (['weight', 'width', 'height', 'length', 'referenceUnit'] as $name) {
            $this->decimal($variantBody, $name, self::MAX_DECIMAL, true, $variant, $prefixed);
        }
        $this->decimal($variantBody, 'purchaseUnit', 9999999.9999, true, $variant, $prefixed);
        $this->decimal($variantBody, 'purchasePrice', ArticlePriceInput::MAX_AMOUNT, false, $variant, $prefixed);
        if (\array_key_exists('releaseDate', $variantBody)) {
            $date = $variantBody['releaseDate'];
            if ($date !== null && (!\is_string($date) || !self::isDate($date))) {
                $prefixed[] = ['field' => 'releaseDate', 'code' => 'type'];
            } else {
                $variant['releaseDate'] = $date;
            }
        }
        if (\array_key_exists('unitId', $variantBody)) {
            $unitId = $variantBody['unitId'];
            if ($unitId === null) {
                // The resource only clears the association with the key "unit"
                $variant['unit'] = null;
            } elseif (!\is_int($unitId) || $this->connection->fetchOne('SELECT 1 FROM s_core_units WHERE id = ?', [$unitId]) === false) {
                $prefixed[] = ['field' => 'unitId', 'code' => 'option'];
            } else {
                $variant['unitId'] = $unitId;
            }
        }
        // Maximum purchase below the minimum would make the article unbuyable (not checked by the Ext JS module)
        $min = $variant['minPurchase'] ?? null;
        $max = $variant['maxPurchase'] ?? null;
        if (\is_int($min) && \is_int($max) && $max > 0 && $max < $min) {
            $prefixed[] = ['field' => 'maxPurchase', 'code' => 'min'];
        }
        // The model has "len" for the column "length"
        if (\array_key_exists('length', $variant)) {
            $variant['len'] = $variant['length'];
            unset($variant['length']);
        }
        foreach ($prefixed as $error) {
            $errors[] = ['field' => 'mainVariant.' . $error['field'], 'code' => $error['code']];
        }

        return ['article' => $article, 'variant' => $variant, 'errors' => $errors];
    }

    private static function isDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    /**
     * @param array<string, mixed>                     $body
     * @param array<string, mixed>                     $target
     * @param list<array{field: string, code: string}> $errors
     */
    private function text(array $body, string $name, int $maxLength, bool $required, array &$target, array &$errors, bool $trim = true): void
    {
        if (!\array_key_exists($name, $body)) {
            return;
        }
        $value = $body[$name];
        if ($value === null && !$required) {
            $target[$name] = null;

            return;
        }
        if (!\is_string($value)) {
            $errors[] = ['field' => $name, 'code' => $value === null ? 'required' : 'type'];

            return;
        }
        if ($trim) {
            $value = trim($value);
        }
        if ($required && trim($value) === '') {
            $errors[] = ['field' => $name, 'code' => 'required'];

            return;
        }
        if (mb_strlen($value) > $maxLength) {
            $errors[] = ['field' => $name, 'code' => 'length'];

            return;
        }
        $target[$name] = $value === '' && !$required ? null : $value;
    }

    /**
     * @param array<string, mixed>                     $body
     * @param array<string, mixed>                     $target
     * @param list<array{field: string, code: string}> $errors
     */
    private function boolean(array $body, string $name, array &$target, array &$errors): void
    {
        if (!\array_key_exists($name, $body)) {
            return;
        }
        if (!\is_bool($body[$name])) {
            $errors[] = ['field' => $name, 'code' => 'type'];

            return;
        }
        $target[$name] = $body[$name];
    }

    /**
     * @param array<string, mixed>                     $body
     * @param array<string, mixed>                     $target
     * @param list<array{field: string, code: string}> $errors
     */
    private function integer(array $body, string $name, int $min, int $max, bool $nullable, array &$target, array &$errors): void
    {
        if (!\array_key_exists($name, $body)) {
            return;
        }
        $value = $body[$name];
        if ($value === null && $nullable) {
            $target[$name] = null;

            return;
        }
        if (!\is_int($value)) {
            $errors[] = ['field' => $name, 'code' => $value === null ? 'required' : 'type'];

            return;
        }
        if ($value < $min) {
            $errors[] = ['field' => $name, 'code' => 'min'];

            return;
        }
        if ($value > $max) {
            $errors[] = ['field' => $name, 'code' => 'max'];

            return;
        }
        $target[$name] = $value;
    }

    /**
     * @param array<string, mixed>                     $body
     * @param array<string, mixed>                     $target
     * @param list<array{field: string, code: string}> $errors
     */
    private function decimal(array $body, string $name, float $max, bool $nullable, array &$target, array &$errors): void
    {
        if (!\array_key_exists($name, $body)) {
            return;
        }
        $value = $body[$name];
        if ($value === null && $nullable) {
            $target[$name] = null;

            return;
        }
        if ((!\is_int($value) && !\is_float($value)) || !is_finite((float) $value)) {
            $errors[] = ['field' => $name, 'code' => $value === null ? 'required' : 'type'];

            return;
        }
        if ($value < 0) {
            $errors[] = ['field' => $name, 'code' => 'min'];

            return;
        }
        if ($value > $max) {
            $errors[] = ['field' => $name, 'code' => 'max'];

            return;
        }
        $target[$name] = (float) $value;
    }
}
