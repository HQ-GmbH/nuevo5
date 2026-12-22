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
use Nuevo5\AdminApi\ProductStream\ProductConditionCatalog;
use Nuevo5\AdminApi\ProductStream\ProductConditionPreview;
use Nuevo5\AdminApi\SearchSettings\ArticleFields;
use Nuevo5\AdminApi\SearchSettings\FacetDefinition;
use Nuevo5\AdminApi\SearchSettings\FacetInput;
use Nuevo5\AdminApi\SearchSettings\ListingElements;
use Nuevo5\AdminApi\SearchSettings\ListingPreview;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Shopware\Bundle\SearchBundle\Facet\CombinedConditionFacet;
use Shopware\Models\Search\CustomFacet;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Filters of categories and search (docs/backend/search-settings.md), form "CustomSearch" of the classic settings.
 * Rights of the resource "config" as there.
 */
final class SearchFacetController
{
    private const KIND = ListingElements::FACET;
    private const ID = ['id' => '[1-9][0-9]{0,9}'];
    private const FIELDS = ['name', 'active', 'displayInCategories', 'settings'];
    private const PREVIEW_ARTICLES = 5;

    public function __construct(
        private readonly Connection $connection,
        private readonly ListingElements $elements,
        private readonly FacetInput $input,
        private readonly ArticleFields $fields,
        private readonly ProductConditionCatalog $catalog,
        private readonly ListingPreview $preview,
        private readonly ProductConditionPreview $articles,
        private readonly UsageCheck $usages,
        private readonly ContentRefresh $refresh,
    ) {
    }

    /**
     * All filters in their order, as a whole because the order is set in this list.
     *
     * @return array{data: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/search-facets', methods: ['GET'], name: 'search_facets.list', acl: 'config:read')]
    public function list(Request $request, AdminApiContext $context): array
    {
        $categories = $this->elements->categoryCounts(self::KIND);
        $inSearch = $this->elements->inSearch(self::KIND);

        return ['data' => array_map(static function (array $row) use ($categories, $inSearch): array {
            $definition = FacetDefinition::read((string) $row['facet']);
            $settings = $definition->settings();

            return self::base($row, $definition) + [
                'label' => \is_string($settings['label'] ?? null) && $settings['label'] !== '' ? $settings['label'] : null,
                'field' => $settings['field'] ?? null,
                'mode' => $settings['mode'] ?? null,
                'categoryCount' => $categories[(int) $row['id']] ?? 0,
                'inSearch' => \in_array((int) $row['id'], $inSearch, true),
            ];
        }, $this->elements->rows(self::KIND))];
    }

    /**
     * Choices of the forms: free text fields with the ways to show them, conditions, variant groups, product streams,
     * currencies and customer groups of the preview.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/search-facets/form-options', methods: ['GET'], name: 'search_facets.form_options', acl: 'config:read')]
    public function formOptions(Request $request, AdminApiContext $context): array
    {
        $locale = $context->getIdentity()->locale ?? null;

        return [
            'attributeFields' => $this->fields->describe($locale),
            'conditions' => $this->catalog->describe($locale),
            'variantGroups' => $this->choices('SELECT id, name FROM s_article_configurator_groups ORDER BY position, name, id'),
            'streams' => $this->choices('SELECT id, name FROM s_product_streams ORDER BY name, id'),
        ] + self::previewOptions($this->connection);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/search-facets/{id}', methods: ['GET'], name: 'search_facets.detail', acl: 'config:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->present($this->elements->row(self::KIND, (int) $request->attributes->get('id')));
    }

    /**
     * New filter by a free text field ("attribute") or by conditions ("combined"), at the end of the list.
     */
    #[AdminRoute(path: '/search-facets', methods: ['POST'], name: 'search_facets.create', acl: 'config:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $definition = self::newDefinition($body['type'] ?? null);
        unset($body['type']);
        $id = $this->elements->transaction(function () use ($body, $definition): int {
            $facet = new CustomFacet();
            $facet->setDeletable(true);
            $facet->setUniqueKey(null);
            $facet->setPosition($this->elements->nextPosition(self::KIND));
            $this->apply($facet, $body + ['name' => null, 'active' => true, 'displayInCategories' => true, 'settings' => []], $definition, null);

            return (int) $facet->getId();
        });
        $this->refresh->everything();

        return ResponseFactory::json($this->present($this->elements->row(self::KIND, $id)), 201);
    }

    /**
     * Fields and settings that are not sent keep their value. The type of a filter cannot be changed.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/search-facets/{id}', methods: ['PUT'], name: 'search_facets.update', acl: 'config:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $this->elements->transaction(function () use ($id, $body): void {
            $row = $this->elements->row(self::KIND, $id, true);
            $body = ChangeGuard::check(self::fingerprint($row), $body);
            $this->apply($this->elements->model(CustomFacet::class, $id), $body, FacetDefinition::read((string) $row['facet']), $id);
        });
        $this->refresh->everything();

        return $this->present($this->elements->row(self::KIND, $id));
    }

    /**
     * Only filters somebody created; the delivered ones can be deactivated. With force=1 although categories or the
     * search show it.
     */
    #[AdminRoute(path: '/search-facets/{id}', methods: ['DELETE'], name: 'search_facets.delete', acl: 'config:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $force = self::force($request);
        $settingChanged = $this->elements->transaction(function () use ($id, $force, $context): bool {
            $row = $this->elements->row(self::KIND, $id, true);
            if (!(bool) $row['deletable']) {
                throw new ProblemException(409, 'Conflict', 'Delivered filters cannot be deleted, only deactivated.', extensions: ['code' => 'not_deletable']);
            }
            $this->usages->assertDeletable('facet', $id, $force, $context);
            $this->elements->remove($this->elements->model(CustomFacet::class, $id));

            return $this->elements->release(self::KIND, $id);
        });
        if ($settingChanged) {
            $this->elements->clearConfigCache();
        }
        $this->refresh->everything();

        return ResponseFactory::noContent();
    }

    /**
     * Order of all filters.
     */
    #[AdminRoute(path: '/search-facets/order', methods: ['PUT'], name: 'search_facets.order', acl: 'config:update')]
    public function order(Request $request, AdminApiContext $context): Response
    {
        $this->elements->order(self::KIND, JsonBody::decode($request)['ids'] ?? null);
        $this->refresh->everything();

        return ResponseFactory::noContent();
    }

    /**
     * What visitors of a shop see for a filter that need not be saved: the stored one ("id") with the given settings,
     * or a new one of a "type". For a combined filter also the first articles it finds.
     *
     * @return array{available: bool, facets: list<array<string, mixed>>, articles: array<string, mixed>|null}
     */
    #[AdminRoute(path: '/search-facets/preview', methods: ['POST'], name: 'search_facets.preview', acl: 'config:read')]
    public function preview(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $id = $body['id'] ?? null;
        if ($id !== null && (!\is_int($id) || $id < 1)) {
            throw ProblemException::badRequest('"id" must be a positive whole number.');
        }
        if ($id !== null) {
            $json = (string) $this->elements->row(self::KIND, $id)['facet'];
            $definition = FacetDefinition::read($json);
        } else {
            $definition = self::newDefinition($body['type'] ?? null);
            $json = $definition->with([]);
        }
        $checked = $this->input->check($body['settings'] ?? [], $definition, $id, $id === null, true);
        if ($checked['errors'] !== []) {
            throw ProblemException::invalidFields($checked['errors']);
        }
        if ($definition->type !== FacetDefinition::UNKNOWN) {
            $changes = $checked['changes'];
            if (\in_array($definition->type, FacetDefinition::CREATABLE, true)) {
                // Not needed to show the filter, and perhaps not typed yet
                $label = $body['settings']['label'] ?? null;
                $changes += ['parameter' => 'preview', 'label' => \is_string($label) ? $label : (string) ($definition->settings()['label'] ?? '')];
            }
            $json = $definition->with($changes);
        }
        $shopContext = $this->articles->context($body['shopId'] ?? null, $body['currencyId'] ?? null, $body['customerGroupKey'] ?? null);
        $facet = $this->preview->facet($json);
        if ($facet === null) {
            return ['available' => false, 'facets' => [], 'articles' => null];
        }

        return [
            'available' => true,
            'facets' => $this->preview->show($facet, $shopContext),
            'articles' => $facet instanceof CombinedConditionFacet
                ? $this->articles->find(array_values($facet->getConditions()), [], $shopContext, 1, self::PREVIEW_ARTICLES)
                : null,
        ];
    }

    /**
     * Currencies and customer groups for a preview.
     *
     * @return array{currencies: list<array<string, mixed>>, customerGroups: list<array<string, mixed>>}
     */
    public static function previewOptions(Connection $connection): array
    {
        return [
            'currencies' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name']],
                $connection->fetchAllAssociative('SELECT id, name FROM s_core_currencies ORDER BY standard DESC, position, id')
            ),
            'customerGroups' => array_map(
                static fn (array $row): array => ['key' => (string) $row['groupkey'], 'name' => (string) $row['description']],
                $connection->fetchAllAssociative("SELECT groupkey, description FROM s_core_customergroups ORDER BY groupkey = 'EK' DESC, description, id")
            ),
        ];
    }

    public static function force(Request $request): bool
    {
        $force = $request->query->get('force', '0');
        if (!\in_array($force, ['0', '1'], true)) {
            throw ProblemException::badRequest('"force" must be 0 or 1.');
        }

        return $force === '1';
    }

    private static function newDefinition(mixed $type): FacetDefinition
    {
        if (!\is_string($type) || !\in_array($type, FacetDefinition::CREATABLE, true)) {
            throw ProblemException::invalidFields([['field' => 'type', 'code' => $type === null ? 'required' : 'option']]);
        }

        return FacetDefinition::create($type);
    }

    /**
     * Checks the body and saves it; an unknown filter keeps its definition.
     *
     * @param array<string, mixed> $body
     */
    private function apply(CustomFacet $facet, array $body, FacetDefinition $definition, ?int $id): void
    {
        $fields = new BodyFields($body, self::FIELDS);
        if (\array_key_exists('name', $body)) {
            $name = $fields->text('name', 255);
            if (strip_tags($name) !== $name) {
                $fields->error('name', 'html');
            }
            $facet->setName($name);
        }
        if (\array_key_exists('active', $body)) {
            $facet->setActive($fields->flag('active'));
        }
        if (\array_key_exists('displayInCategories', $body)) {
            $facet->setDisplayInCategories($fields->flag('displayInCategories'));
        }
        $checked = \array_key_exists('settings', $body) || $id === null
            ? $this->input->check($body['settings'] ?? [], $definition, $id, $id === null)
            : ['changes' => [], 'errors' => []];
        $fields->assertValid($checked['errors']);
        if ($checked['changes'] !== []) {
            $facet->setFacet($definition->with($checked['changes']));
        }
        $this->elements->save($facet);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function present(array $row): array
    {
        $definition = FacetDefinition::read((string) $row['facet']);
        $settings = $definition->settings();
        if ($definition->type === FacetDefinition::COMBINED) {
            $conditions = $this->catalog->read((string) $settings['conditions']);
            $settings['conditions'] = $conditions['conditions'];
            $settings['unsupportedConditions'] = array_map('strval', array_keys($conditions['unsupported']));
        }

        return self::base($row, $definition) + [
            'changed' => self::fingerprint($row),
            'defaultLabel' => $definition->defaultLabel(),
            'settings' => (object) $settings,
        ];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function base(array $row, FacetDefinition $definition): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'active' => (bool) $row['active'],
            'displayInCategories' => (bool) $row['display_in_categories'],
            'deletable' => (bool) $row['deletable'],
            'type' => $definition->type,
            'className' => $definition->type === FacetDefinition::UNKNOWN ? $definition->className : null,
        ];
    }

    /**
     * Without the position, which has its own request.
     *
     * @param array<string, mixed> $row
     */
    private static function fingerprint(array $row): string
    {
        return ChangeGuard::fingerprint(array_map(static fn (mixed $value): string => (string) $value, array_diff_key($row, ['position' => true])));
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function choices(string $sql): array
    {
        return array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name']], $this->connection->fetchAllAssociative($sql));
    }
}
