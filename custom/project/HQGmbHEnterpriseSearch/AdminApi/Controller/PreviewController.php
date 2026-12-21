<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) HQ GmbH and contributors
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

namespace HQGmbHEnterpriseSearch\AdminApi\Controller;

use HQGmbHEnterpriseSearch\AdminApi\ElasticsearchGate;
use HQGmbHEnterpriseSearch\AdminApi\Lookup;
use HQGmbHEnterpriseSearch\AdminApi\Preview\Explanation;
use HQGmbHEnterpriseSearch\Bundle\SearchBundle\Condition\DebugSearchTermCondition;
use HQGmbHEnterpriseSearch\Bundle\SearchBundle\Facet\DebugFacet;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Psr\Log\LoggerInterface;
use Shopware\Bundle\SearchBundle\Condition\CategoryCondition;
use Shopware\Bundle\SearchBundle\Condition\CustomerGroupCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\ProductNumberSearchInterface;
use Shopware\Bundle\SearchBundle\Sorting\SearchRankingSorting;
use Shopware\Bundle\SearchBundle\SortingInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\Attribute;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Shop;
use Symfony\Component\HttpFoundation\Request;
use Throwable;

/**
 * Search preview (tab "Vorschau" of the Ext JS module, controller HQGmbHEnterpriseSearchPreview): the products the
 * storefront search of a shop finds for a term, ordered by relevance, with the score of Elasticsearch and its
 * explanation ("explain"), so the effect of relevance entries, boosts and synonyms can be checked.
 *
 * Needs a usable Elasticsearch server (503 with code "es_unavailable" otherwise). Uses the ES product number search
 * directly with the search condition of the Ext JS preview (DebugSearchTermCondition).
 */
final class PreviewController
{
    public const MAX_LIMIT = 100;
    public const MAX_TERM = 100;

    public function __construct(
        private readonly ElasticsearchGate $elasticsearch,
        private readonly Lookup $lookup,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugins/hq-enterprise-search/preview', methods: ['GET'], name: 'plugin.hq_enterprise_search.preview', acl: 'hq_enterprise_search:read', query: ['limit', 'page', 'q', 'shopId'])]
    public function preview(Request $request, AdminApiContext $context): array
    {
        $shopId = $this->lookup->shopFromQuery($request);
        $term = self::term($request->query->get('q'));
        $limit = self::number($request->query->get('limit'), 'limit', 20, self::MAX_LIMIT);
        $page = self::number($request->query->get('page'), 'page', 1, 1000);
        $this->elasticsearch->requireUsable();

        $models = $this->elasticsearch->service('models');
        $shop = $models instanceof ModelManager ? $models->getRepository(Shop::class)->getActiveById($shopId) : null;
        if (!$shop instanceof Shop) {
            throw ProblemException::notFound('The shop is not active.');
        }

        try {
            $registration = $this->elasticsearch->service(ShopRegistrationServiceInterface::class);
            $contextService = $this->elasticsearch->service('shopware_storefront.context_service');
            $search = $this->elasticsearch->service('shopware_search_es.product_number_search');
            if (!$registration instanceof ShopRegistrationServiceInterface || !$contextService instanceof ContextServiceInterface || !$search instanceof ProductNumberSearchInterface) {
                throw new ProblemException(500, 'Internal Server Error');
            }
            $registration->registerShop($shop);
            $shopContext = $contextService->getShopContext();

            $criteria = new Criteria();
            $criteria->offset(($page - 1) * $limit);
            $criteria->limit($limit);
            $criteria->addBaseCondition(new CustomerGroupCondition([$shopContext->getCurrentCustomerGroup()->getId()]));
            $criteria->addBaseCondition(new CategoryCondition([$shopContext->getShop()->getCategory()->getId()]));
            $criteria->addBaseCondition(new DebugSearchTermCondition($term));
            $criteria->addSorting(new SearchRankingSorting(SortingInterface::SORT_DESC));
            // Lets the DebugFacetHandler switch on "explain" and attach the explanation to each product
            $criteria->addFacet(new DebugFacet());

            $result = $search->search($criteria, $shopContext);
        } catch (ProblemException $problem) {
            throw $problem;
        } catch (Throwable $exception) {
            $this->logger->error('HQ Enterprise Search: preview failed', ['exception' => $exception]);
            throw new ProblemException(502, 'Bad Gateway', 'The search failed. Details are in the log of the shop.', 'about:blank', [], null, ['code' => 'search_failed']);
        }

        $data = [];
        foreach ($result->getProducts() as $product) {
            $source = $product->getAttribute('elastic_search');
            $explanation = $product->getAttribute('explanation');
            $score = $source instanceof Attribute ? $source->get('score') : null;
            $name = $source instanceof Attribute ? $source->get('name') : null;
            $data[] = [
                'id' => $product->getId(),
                'variantId' => $product->getVariantId(),
                'number' => $product->getNumber(),
                'name' => \is_string($name) ? $name : null,
                'score' => \is_int($score) || \is_float($score) ? (float) $score : null,
                'topSeller' => $source instanceof Attribute && $source->get('highlight') === true,
                'explanation' => $explanation instanceof Attribute ? Explanation::normalize($explanation->toArray()) : null,
            ];
        }
        $maxScore = $result->getAttribute('elastic_search');

        return [
            'shopId' => $shopId,
            'term' => $term,
            'data' => $data,
            'meta' => ['total' => $result->getTotalCount(), 'page' => $page, 'limit' => $limit],
            'maxScore' => $maxScore instanceof Attribute && is_numeric($maxScore->get('max_score')) ? (float) $maxScore->get('max_score') : null,
        ];
    }

    private static function term(mixed $value): string
    {
        if (!\is_string($value) || trim($value) === '') {
            throw ProblemException::invalidFields([['field' => 'q', 'code' => 'required']]);
        }
        $term = trim($value);
        if (mb_strlen($term) > self::MAX_TERM) {
            throw ProblemException::invalidFields([['field' => 'q', 'code' => 'length']]);
        }

        return $term;
    }

    private static function number(mixed $value, string $name, int $default, int $max): int
    {
        if ($value === null || $value === '') {
            return $default;
        }
        if (!\is_string($value) || !ctype_digit($value) || (int) $value < 1 || (int) $value > $max) {
            throw ProblemException::badRequest(sprintf('"%s" must be a number from 1 to %d.', $name, $max));
        }

        return (int) $value;
    }
}
