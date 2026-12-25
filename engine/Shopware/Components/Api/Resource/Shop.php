<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Components\Api\Resource;

use Doctrine\ORM\Query;
use Exception;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Shop\ShopDeletion;
use Nuevo5\AdminApi\Usage\Usage;
use Nuevo5\Components\Api\RecordInUseException;
use Nuevo5\Components\Model\FieldNames;
use Nuevo5\Components\ResultLimit;
use RuntimeException;
use Shopware\Components\Api\Exception\CustomValidationException;
use Shopware\Components\Api\Exception\NotFoundException;
use Shopware\Components\Api\Exception\ParameterMissingException;
use Shopware\Components\Api\Exception\ValidationException;
use Shopware\Models\Category\Category;
use Shopware\Models\Customer\Group;
use Shopware\Models\Shop\Currency;
use Shopware\Models\Shop\Locale;
use Shopware\Models\Shop\Repository;
use Shopware\Models\Shop\Shop as ShopModel;
use Shopware\Models\Shop\Template;
use Shopware\Models\Site\Group as PageGroup;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shop API Resource
 */
class Shop extends Resource
{
    /**
     * @return Repository
     */
    public function getRepository()
    {
        return $this->getManager()->getRepository(ShopModel::class);
    }

    /**
     * @param int $id
     *
     * @throws NotFoundException
     * @throws ParameterMissingException
     *
     * @return array|ShopModel
     */
    public function getOne($id)
    {
        $this->checkPrivilege('read');

        if (empty($id)) {
            throw new ParameterMissingException('id');
        }

        $builder = $this->getRepository()->createQueryBuilder('shop')
                ->select('shop', 'currency')
                ->leftJoin('shop.currency', 'currency')
                ->where('shop.id = :id')
                ->setParameter('id', $id);

        $query = $builder->getQuery();
        $query->setHydrationMode($this->getResultMode());

        $shop = $query->getOneOrNullResult($this->getResultMode());

        if (!$shop) {
            throw new NotFoundException(sprintf('Shop by id %s not found', $id));
        }

        return \is_array($shop) ? $shop + $this->getAssignments((int) $id) : $shop;
    }

    /**
     * @param int $offset
     * @param int $limit
     *
     * @return array
     */
    public function getList($offset = 0, $limit = 25, array $criteria = [], array $orderBy = [])
    {
        $this->checkPrivilege('read');

        $builder = $this->getRepository()->createQueryBuilder('shop');

        $builder->addFilter($criteria)
                ->addOrderBy($orderBy)
                ->addTieBreaker('shop.id')
                ->setFirstResult((int) $offset)
                ->setMaxResults(ResultLimit::toNullableInt($limit));
        /** @var Query<ShopModel|array<string, mixed>> $query */
        $query = $builder->getQuery();
        $query->setHydrationMode($this->resultMode);

        $paginator = $this->getManager()->createPaginator($query);

        // returns the total count of the query
        $totalResult = $paginator->count();

        // returns the category data
        $shops = iterator_to_array($paginator);

        return ['data' => $shops, 'total' => $totalResult];
    }

    /**
     * @throws Exception
     * @throws ValidationException
     *
     * @return ShopModel
     */
    public function create(array $params)
    {
        $this->checkPrivilege('create');
        $params = FieldNames::canonical(ShopModel::class, $params);

        $params = $this->prepareShopData($params);

        $shop = new ShopModel();
        $shop->fromArray($params);

        $violations = $this->getManager()->validate($shop);
        if ($violations->count() > 0) {
            throw new ValidationException($violations);
        }

        $this->getManager()->persist($shop);
        $this->flush();

        return $shop;
    }

    /**
     * @param int $id
     *
     * @throws NotFoundException
     * @throws ParameterMissingException
     * @throws ValidationException
     *
     * @return ShopModel
     */
    public function update($id, array $params)
    {
        $this->checkPrivilege('update');
        $params = FieldNames::canonical(ShopModel::class, $params);

        if (empty($id)) {
            throw new ParameterMissingException('id');
        }

        $shop = $this->getRepository()->find($id);

        if (!$shop) {
            throw new NotFoundException(sprintf('Shop by id %s not found', $id));
        }

        $params = $this->prepareShopData($params, $shop);
        $shop->fromArray($params);

        $violations = $this->getManager()->validate($shop);
        if ($violations->count() > 0) {
            throw new ValidationException($violations);
        }

        $this->flush();

        return $shop;
    }

    /**
     * Deletes a shop with its settings, translations and texts, with the rules of the new backend (ShopDeletion).
     *
     * @param int $id
     *
     * @throws NotFoundException
     * @throws ParameterMissingException
     * @throws RecordInUseException      if it is the default shop, active or in use, e.g. by orders, customers or language shops
     *
     * @return ShopModel
     */
    public function delete($id)
    {
        $this->checkPrivilege('delete');

        if (empty($id)) {
            throw new ParameterMissingException('id');
        }

        $shop = $this->getRepository()->find($id);

        if (!$shop) {
            throw new NotFoundException(sprintf('Shop by id %s not found', $id));
        }

        try {
            $this->getContainer()->get(ShopDeletion::class)->delete((int) $shop->getId(), true);
        } catch (ProblemException $exception) {
            $problem = $exception->toArray();
            if ($exception->getStatus() !== Response::HTTP_CONFLICT) {
                throw new NotFoundException(sprintf('Shop by id %s not found', $id));
            }
            if (($problem['code'] ?? null) === 'default_shop') {
                throw new RecordInUseException('The default shop and the first shop cannot be deleted.');
            }
            if (($problem['code'] ?? null) === 'active') {
                throw new RecordInUseException('The shop is active. Deactivate it before you delete it.');
            }
            $usages = [];
            foreach ($problem['usages'] ?? [] as $usage) {
                if ($usage['effect'] === Usage::EFFECT_BLOCKS) {
                    $usages[(string) $usage['type']] = ($usages[(string) $usage['type']] ?? 0) + (int) $usage['count'];
                }
            }
            throw new RecordInUseException('The shop cannot be deleted. Deactivate it instead, or change what uses it.', $usages);
        }

        return $shop;
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function prepareShopData(array $params, ?ShopModel $shop = null): array
    {
        $requiredParams = ['name', 'localeId', 'currencyId', 'customerGroupId', 'categoryId'];
        foreach ($requiredParams as $param) {
            if (!$shop) {
                if (!isset($params[$param]) || empty($params[$param])) {
                    throw new ParameterMissingException($param);
                }
            } else {
                if (isset($params[$param]) && empty($params[$param])) {
                    throw new RuntimeException(sprintf('param %s may not be empty', $param));
                }
            }
        }

        if (isset($params['currencyId'])) {
            $currency = Shopware()->Models()->find(Currency::class, $params['currencyId']);
            if ($currency !== null) {
                $params['currency'] = $currency;
            } else {
                throw new RuntimeException(sprintf('%s is not a valid currency id', $params['currencyId']));
            }
        }

        if (isset($params['localeId'])) {
            $locale = Shopware()->Models()->find(Locale::class, $params['localeId']);
            if ($locale !== null) {
                $params['locale'] = $locale;
            } else {
                throw new RuntimeException(sprintf('%s is not a valid locale id', $params['localeId']));
            }
        }

        if (isset($params['customerGroupId'])) {
            $customerGroup = Shopware()->Models()->find(Group::class, $params['customerGroupId']);
            if ($customerGroup !== null) {
                $params['customerGroup'] = $customerGroup;
            } else {
                throw new RuntimeException(sprintf('%s is not a valid customerGroup id', $params['customerGroupId']));
            }
        }

        if (isset($params['mainId'])) {
            $shopModel = Shopware()->Models()->find(ShopModel::class, $params['mainId']);
            if ($shopModel instanceof ShopModel) {
                $params['main'] = $shopModel;
            } else {
                throw new RuntimeException(sprintf('%s is not a valid shop id', $params['mainId']));
            }
        }

        if (isset($params['templateId'])) {
            $template = Shopware()->Models()->find(Template::class, $params['templateId']);
            if ($template !== null) {
                $params['template'] = $template;
            } else {
                throw new RuntimeException(sprintf('%s is not a valid template id', $params['templateId']));
            }
        }

        if (isset($params['documentTemplateId'])) {
            $template = Shopware()->Models()->find(Template::class, $params['documentTemplateId']);
            if ($template !== null) {
                $params['documentTemplate'] = $template;
            } else {
                throw new RuntimeException(sprintf('%s is not a valid template id', $params['documentTemplateId']));
            }
        }

        if (isset($params['categoryId'])) {
            $category = Shopware()->Models()->find(Category::class, $params['categoryId']);
            if ($category !== null) {
                $params['category'] = $category;
            } else {
                throw new RuntimeException(sprintf('%s is not a valid category id', $params['categoryId']));
            }
        }

        if (\array_key_exists('fallbackId', $params)) {
            $params['fallback'] = $this->findFallback($params['fallbackId'], $shop);
        }

        if (isset($params['pages'])) {
            $params['pages'] = $this->findPageGroups($params['pages']);
        }

        return $params;
    }

    /**
     * Assignments that are not columns of the shop itself: the shop whose translations fill the gaps, and the page groups
     *
     * @return array{fallbackId: int|null, pages: list<array{id: int, name: string, key: string}>}
     */
    private function getAssignments(int $shopId): array
    {
        $connection = $this->getManager()->getConnection();
        $fallbackId = $connection->fetchOne('SELECT fallback_id FROM s_core_shops WHERE id = ?', [$shopId]);
        $pages = $connection->fetchAllAssociative(
            'SELECT g.id, g.name, g.`key` FROM s_core_shop_pages p JOIN s_cms_static_groups g ON g.id = p.group_id WHERE p.shop_id = ? ORDER BY g.id',
            [$shopId]
        );

        return [
            'fallbackId' => $fallbackId ? (int) $fallbackId : null,
            'pages' => array_map(static fn (array $page): array => ['id' => (int) $page['id'], 'name' => (string) $page['name'], 'key' => (string) $page['key']], $pages),
        ];
    }

    /**
     * @param mixed $fallbackId null: no fallback
     */
    private function findFallback($fallbackId, ?ShopModel $shop): ?ShopModel
    {
        if ($fallbackId === null || $fallbackId === '') {
            return null;
        }
        $fallback = is_numeric($fallbackId) ? $this->getManager()->find(ShopModel::class, (int) $fallbackId) : null;
        // A shop that has itself as fallback already can be sent back as it was read
        if (!$fallback instanceof ShopModel || ($fallback === $shop && $shop->getFallback() !== $shop)) {
            throw new CustomValidationException(sprintf('%s is not a valid fallback shop id', \is_scalar($fallbackId) ? $fallbackId : 'The value'));
        }

        return $fallback;
    }

    /**
     * @param mixed $pages IDs of page groups, or arrays with "id" or "key"
     *
     * @return list<PageGroup>
     */
    private function findPageGroups($pages): array
    {
        if (!\is_array($pages)) {
            throw new CustomValidationException('pages must be a list of page groups');
        }
        $repository = $this->getManager()->getRepository(PageGroup::class);
        $groups = [];
        foreach ($pages as $page) {
            $criteria = \is_array($page) ? array_intersect_key($page, ['id' => true]) ?: array_intersect_key($page, ['key' => true]) : ['id' => $page];
            $value = reset($criteria);
            $group = \is_scalar($value) ? $repository->findOneBy($criteria) : null;
            if (!$group instanceof PageGroup) {
                throw new CustomValidationException(sprintf('%s is not a valid page group', \is_scalar($value) ? $value : 'An entry of pages'));
            }
            $groups[(int) $group->getId()] = $group;
        }

        return array_values($groups);
    }
}
