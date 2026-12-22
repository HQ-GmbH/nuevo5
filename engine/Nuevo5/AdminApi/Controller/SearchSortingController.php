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

namespace Nuevo5\AdminApi\Controller;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\ProductStream\ProductConditionPreview;
use Nuevo5\AdminApi\SearchSettings\ArticleFields;
use Nuevo5\AdminApi\SearchSettings\ListingElements;
use Nuevo5\AdminApi\SearchSettings\ListingPreview;
use Nuevo5\AdminApi\SearchSettings\SortingDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Shopware\Bundle\SearchBundle\Condition\SearchTermCondition;
use Shopware\Bundle\StoreFrontBundle\Gateway\DBAL\Hydrator\CustomListingHydrator;
use Shopware\Models\Search\CustomSorting;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sortings of categories and search (docs/backend/search-settings.md), form "CustomSearch" of the classic settings.
 * Rights of the resource "config" as there.
 */
final class SearchSortingController
{
    private const KIND = ListingElements::SORTING;
    private const ID = ['id' => '[1-9][0-9]{0,9}'];
    private const FIELDS = ['label', 'active', 'displayInCategories', 'criteria', 'removeUnsupported'];
    private const PREVIEW_ARTICLES = 10;
    private const MAX_TERM = 100;

    public function __construct(
        private readonly Connection $connection,
        private readonly ListingElements $elements,
        private readonly ArticleFields $fields,
        private readonly ListingPreview $preview,
        private readonly ProductConditionPreview $articles,
        private readonly UsageCheck $usages,
        private readonly ContentRefresh $refresh,
    ) {
    }

    /**
     * All sortings in their order, as a whole because the order is set in this list.
     *
     * @return array{data: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/search-sortings', methods: ['GET'], name: 'search_sortings.list', acl: 'config:read')]
    public function list(Request $request, AdminApiContext $context): array
    {
        $categories = $this->elements->categoryCounts(self::KIND);
        $inSearch = $this->elements->inSearch(self::KIND);

        return ['data' => array_map(static fn (array $row): array => self::base($row) + [
            'categoryCount' => $categories[(int) $row['id']] ?? 0,
            'inSearch' => \in_array((int) $row['id'], $inSearch, true),
        ], $this->elements->rows(self::KIND))];
    }

    /**
     * Choices of the forms: kinds of criteria, free text fields, currencies and customer groups of the preview.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/search-sortings/form-options', methods: ['GET'], name: 'search_sortings.form_options', acl: 'config:read')]
    public function formOptions(Request $request, AdminApiContext $context): array
    {
        return [
            'criteria' => SortingDefinition::describe(),
            'attributeFields' => $this->fields->describe($context->getIdentity()->locale ?? null),
        ] + SearchFacetController::previewOptions($this->connection);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/search-sortings/{id}', methods: ['GET'], name: 'search_sortings.detail', acl: 'config:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->present($this->elements->row(self::KIND, (int) $request->attributes->get('id')));
    }

    /**
     * New sorting at the end of the list.
     */
    #[AdminRoute(path: '/search-sortings', methods: ['POST'], name: 'search_sortings.create', acl: 'config:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $id = $this->elements->transaction(function () use ($body): int {
            $sorting = new CustomSorting();
            $sorting->setPosition($this->elements->nextPosition(self::KIND));
            $this->apply($sorting, $body + ['label' => null, 'active' => true, 'displayInCategories' => true, 'criteria' => null], null);

            return (int) $sorting->getId();
        });
        $this->refresh->everything();

        return ResponseFactory::json($this->present($this->elements->row(self::KIND, $id)), 201);
    }

    /**
     * Fields that are not sent keep their value.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/search-sortings/{id}', methods: ['PUT'], name: 'search_sortings.update', acl: 'config:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $this->elements->transaction(function () use ($id, $body): void {
            $row = $this->elements->row(self::KIND, $id, true);
            $body = ChangeGuard::check(self::fingerprint($row), $body);
            $this->apply($this->elements->model(CustomSorting::class, $id), $body, (string) $row['sortings']);
        });
        $this->refresh->everything();

        return $this->present($this->elements->row(self::KIND, $id));
    }

    /**
     * Not possible for the sorting all listings start with. With force=1 although categories, the search or product
     * streams use it; streams keep the order as their own.
     */
    #[AdminRoute(path: '/search-sortings/{id}', methods: ['DELETE'], name: 'search_sortings.delete', acl: 'config:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $force = SearchFacetController::force($request);
        $settingChanged = $this->elements->transaction(function () use ($id, $force, $context): bool {
            $row = $this->elements->row(self::KIND, $id, true);
            $this->usages->assertDeletable('sorting', $id, $force, $context);
            $this->elements->remove($this->elements->model(CustomSorting::class, $id));
            $this->connection->update('s_product_streams', ['sorting_id' => null, 'sorting' => (string) $row['sortings']], ['sorting_id' => $id]);

            return $this->elements->release(self::KIND, $id);
        });
        if ($settingChanged) {
            $this->elements->clearConfigCache();
        }
        $this->refresh->everything();

        return ResponseFactory::noContent();
    }

    /**
     * Order of all sortings.
     */
    #[AdminRoute(path: '/search-sortings/order', methods: ['PUT'], name: 'search_sortings.order', acl: 'config:update')]
    public function order(Request $request, AdminApiContext $context): Response
    {
        $this->elements->order(self::KIND, JsonBody::decode($request)['ids'] ?? null);
        $this->refresh->everything();

        return ResponseFactory::noContent();
    }

    /**
     * First articles of a shop in the order of the criteria, which need not be saved. With "id" the criteria may name
     * stored ones the API does not know. "term": as in the search for this text; only there the relevance counts.
     *
     * @return array{items: list<array<string, mixed>>, total: int, currency: string}
     */
    #[AdminRoute(path: '/search-sortings/preview', methods: ['POST'], name: 'search_sortings.preview', acl: 'config:read')]
    public function preview(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $id = $body['id'] ?? null;
        if ($id !== null && (!\is_int($id) || $id < 1)) {
            throw ProblemException::badRequest('"id" must be a positive whole number.');
        }
        $term = $body['term'] ?? '';
        if (!\is_string($term) || mb_strlen($term) > self::MAX_TERM) {
            throw ProblemException::badRequest(sprintf('"term" must be text of at most %d characters.', self::MAX_TERM));
        }
        $stored = $id !== null ? (string) $this->elements->row(self::KIND, $id)['sortings'] : null;
        $checked = SortingDefinition::check($body['criteria'] ?? null, $this->fields->names(), $stored, self::removed($body));
        if ($checked['errors'] !== []) {
            throw ProblemException::invalidFields($checked['errors']);
        }
        $shopContext = $this->articles->context($body['shopId'] ?? null, $body['currencyId'] ?? null, $body['customerGroupKey'] ?? null);

        return $this->articles->find(
            trim($term) !== '' ? [new SearchTermCondition(trim($term))] : [],
            $this->preview->sortings(SortingDefinition::toStored($checked['criteria'], $stored)),
            $shopContext,
            1,
            self::PREVIEW_ARTICLES
        );
    }

    /**
     * @param array<string, mixed> $body
     */
    private function apply(CustomSorting $sorting, array $body, ?string $stored): void
    {
        $fields = new BodyFields($body, self::FIELDS);
        if (\array_key_exists('label', $body)) {
            $label = $fields->text('label', 255);
            // The shop shows the label without escaping it
            if (strip_tags($label) !== $label || preg_match('/[<>"]/', $label) === 1) {
                $fields->error('label', 'html');
            }
            $sorting->setLabel($label);
        }
        if (\array_key_exists('active', $body)) {
            $sorting->setActive($fields->flag('active'));
        }
        if (\array_key_exists('displayInCategories', $body)) {
            $sorting->setDisplayInCategories($fields->flag('displayInCategories'));
        }
        $errors = [];
        if (\array_key_exists('criteria', $body) || \array_key_exists('removeUnsupported', $body)) {
            $checked = SortingDefinition::check(
                \array_key_exists('criteria', $body) ? $body['criteria'] : self::withoutKeys(SortingDefinition::read($stored), self::removed($body)),
                $this->fields->names(),
                $stored,
                self::removed($body)
            );
            $errors = $checked['errors'];
            if ($errors === []) {
                $sorting->setSortings(SortingDefinition::toStored($checked['criteria'], $stored, $this->fields->labels()));
            }
        }
        $fields->assertValid($errors);
        $this->elements->save($sorting);
    }

    /**
     * @param list<array<string, string>> $criteria
     * @param list<string>                $keys
     *
     * @return list<array<string, string>>
     */
    private static function withoutKeys(array $criteria, array $keys): array
    {
        return array_values(array_filter($criteria, static fn (array $criterion): bool => !\in_array($criterion['key'] ?? null, $keys, true)));
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return list<string>
     */
    private static function removed(array $body): array
    {
        $keys = $body['removeUnsupported'] ?? [];
        if (!\is_array($keys) || !array_is_list($keys) || array_filter($keys, static fn (mixed $key): bool => !\is_string($key)) !== []) {
            throw ProblemException::invalidFields([['field' => 'removeUnsupported', 'code' => 'type']]);
        }

        return $keys;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function present(array $row): array
    {
        return self::base($row) + [
            'changed' => self::fingerprint($row),
            'streamCount' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_product_streams WHERE sorting_id = ?', [$row['id']]),
        ];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function base(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'label' => (string) $row['label'],
            // The shop shows an unchanged delivered label in the language of each shop
            'defaultLabel' => isset(CustomListingHydrator::DEFAULT_SORTING_LABELS[(string) $row['label']]),
            'active' => (bool) $row['active'],
            'displayInCategories' => (bool) $row['display_in_categories'],
            'criteria' => SortingDefinition::read((string) $row['sortings']),
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function fingerprint(array $row): string
    {
        return ChangeGuard::fingerprint(array_map(static fn (mixed $value): string => (string) $value, array_diff_key($row, ['position' => true])));
    }
}
