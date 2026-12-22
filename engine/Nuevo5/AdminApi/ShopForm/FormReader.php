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

namespace Nuevo5\AdminApi\ShopForm;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Listing\ListQuery;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Shop\PageAddresses;
use Shopware\Components\Model\ModelManager;
use Symfony\Component\HttpFoundation\Request;

/**
 * Reads the forms of the shop for list and form page.
 */
final class FormReader
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly AttributeForm $attributes,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'f.id', ListColumn::TYPE_INTEGER),
            new ListColumn('name', 'f.name', searchable: true),
            new ListColumn('email', 'f.email', searchable: true),
            new ListColumn('active', 'f.active', ListColumn::TYPE_BOOLEAN),
            new ListColumn('fieldCount', '(SELECT COUNT(*) FROM s_cms_support_fields c WHERE c.supportID = f.id)', ListColumn::TYPE_INTEGER, slowSort: true),
            // Forms without a selection of shops belong to every shop
            new ListColumn('shopId', 's.id', ListColumn::TYPE_INTEGER, sortable: false, operators: ['eq', 'in'], exists: "FROM s_core_shops s WHERE (COALESCE(f.shop_ids, '') = '' OR LOCATE(CONCAT('|', s.id, '|'), f.shop_ids) > 0)"),
        ], 'name', 'f.id');
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    public function list(ListQuery $query): array
    {
        $builder = $this->connection->createQueryBuilder()
            ->select('f.id', 'f.name', 'f.email', 'f.active', 'f.shop_ids', '(SELECT COUNT(*) FROM s_cms_support_fields c WHERE c.supportID = f.id) AS field_count')
            ->from('s_cms_support', 'f');
        $total = self::definition()->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        $shops = $this->connection->fetchAllKeyValue('SELECT id, name FROM s_core_shops');

        return ListDefinition::result(array_map(static function (array $row) use ($shops): array {
            $shopIds = FormInput::shopIds($row['shop_ids']);

            return [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'email' => (string) $row['email'],
                'active' => (int) $row['active'] === 1,
                'fieldCount' => (int) $row['field_count'],
                'shopIds' => $shopIds,
                'shops' => array_map(static fn (int $id): string => (string) ($shops[$id] ?? '#' . $id), $shopIds),
            ];
        }, $rows), $total, $query, $rows);
    }

    /**
     * @return array<string, mixed>|null row of s_cms_support
     */
    public function row(int $id, bool $lock = false): ?array
    {
        return $this->connection->fetchAssociative('SELECT * FROM s_cms_support WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]) ?: null;
    }

    /**
     * @return list<array<string, mixed>> rows of s_cms_support_fields in the order of the shop
     */
    public function fieldRows(int $formId): array
    {
        return $this->connection->fetchAllAssociative('SELECT * FROM s_cms_support_fields WHERE supportID = ? ORDER BY position, id', [$formId]);
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(int $id, Request $request, AdminApiContext $context): array
    {
        $row = $this->row($id) ?? throw ProblemException::notFound('Unknown form.');
        $fields = $this->fieldRows($id);
        $names = self::inputNames($fields);

        return [
            'id' => $id,
            'name' => (string) $row['name'],
            'active' => (int) $row['active'] === 1,
            'email' => (string) $row['email'],
            'emailSubject' => (string) $row['email_subject'],
            'emailTemplate' => (string) $row['email_template'],
            'text' => (string) $row['text'],
            'text2' => (string) $row['text2'],
            'metaTitle' => (string) $row['meta_title'],
            'metaKeywords' => (string) $row['meta_keywords'],
            'metaDescription' => (string) $row['meta_description'],
            'shopIds' => FormInput::shopIds($row['shop_ids']),
            'attributes' => (object) $this->attributes->values(FormInput::ATTRIBUTE_TABLE, $id, $this->attributeFields($context)),
            'fields' => array_map(self::field(...), $fields),
            'mailProblems' => [
                ...Placeholders::problems('emailSubject', (string) $row['email_subject'], $names),
                ...Placeholders::problems('emailTemplate', (string) $row['email_template'], $names),
            ],
            'addresses' => (int) $row['active'] !== 1 ? [] : (new PageAddresses($this->connection, $this->models))
                ->find('sViewport=forms&sFid=' . $id, 'forms/index/sFid/' . $id, FormInput::shopIds($row['shop_ids']), $request->getSchemeAndHttpHost()),
            'changed' => $this->changed($row),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function attributeFields(AdminApiContext $context): array
    {
        return $this->attributes->describe(FormInput::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null)['fields'];
    }

    /**
     * The table has no time of the last change.
     *
     * @param array<string, mixed> $row
     */
    public function changed(array $row): string
    {
        $attributes = $this->connection->fetchAssociative('SELECT * FROM s_cms_support_attributes WHERE cmsSupportID = ?', [$row['id']]) ?: [];
        // Saving creates the row, which is no change
        unset($attributes['id'], $attributes['cmsSupportID']);

        return ChangeGuard::fingerprint(['form' => array_map(self::text(...), $row), 'attributes' => array_filter(array_map(self::text(...), $attributes), static fn (string $value): bool => $value !== '')]);
    }

    /**
     * Without the position, which has a request of its own.
     *
     * @param array<string, mixed> $row
     */
    public static function fieldChanged(array $row): string
    {
        unset($row['position'], $row['added']);

        return ChangeGuard::fingerprint(array_map(self::text(...), $row));
    }

    /**
     * Names of all inputs, in the order of the fields.
     *
     * @param list<array<string, mixed>> $fields rows
     *
     * @return list<string>
     */
    public static function inputNames(array $fields): array
    {
        return array_merge(...array_map(static fn (array $field): array => Placeholders::names((string) $field['typ'], (string) $field['name']), $fields));
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function field(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'label' => (string) $row['label'],
            'type' => (string) $row['typ'],
            'class' => (string) $row['class'],
            'value' => (string) $row['value'],
            'note' => (string) $row['note'],
            'errorMessage' => (string) $row['error_msg'],
            'required' => (int) $row['required'] === 1,
            'position' => (int) $row['position'],
            'changed' => self::fieldChanged($row),
        ];
    }

    private static function text(mixed $value): string
    {
        return (string) $value;
    }
}
