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
 * since 2026-12-21; see CHANGELOG.md and the Git history for details.
 */

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\AbstractQuery;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Shipping\OwnSql;
use Nuevo5\AdminApi\Sql\SqlTrial;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Nuevo5\Components\Backend\InvalidRecordException;
use Nuevo5\Components\Backend\RecordLookup;
use Nuevo5\Components\Model\FieldNames;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Category\Category;
use Shopware\Models\Country\Country;
use Shopware\Models\Customer\Group;
use Shopware\Models\Dispatch\Dispatch;
use Shopware\Models\Dispatch\Holiday;
use Shopware\Models\Dispatch\Repository;
use Shopware\Models\Dispatch\ShippingCost;
use Shopware\Models\Payment\Payment;
use Shopware\Models\Shop\Shop;
use Shopware\Models\Tax\Tax;

class Shopware_Controllers_Backend_Shipping extends Shopware_Controllers_Backend_ExtJs
{
    private const UNKNOWN_DISPATCH = 'The shipping method does not exist.';

    /**
     * Wrapper method to create a new dispatch entry
     *
     * @return void
     */
    public function createDispatchAction()
    {
        $this->saveDispatch();
    }

    /**
     * Wrapper method to update an existing dispatch entry
     *
     * @return void
     */
    public function updateDispatchAction()
    {
        // The module saves the copy of a dispatch with an empty id
        $id = $this->Request()->getParam('id');
        if ($id !== '' && RecordLookup::isNew($id)) {
            $this->assignError(new InvalidRecordException('unknown_dispatch', self::UNKNOWN_DISPATCH));

            return;
        }
        $this->saveDispatch();
    }

    /**
     * Returns all Shipping Costs
     *
     * @return void
     */
    public function getShippingCostsAction()
    {
        $dispatchID = $this->Request()->getParam('dispatchID');
        $limit = $this->Request()->getParam('limit', 20);
        $offset = $this->Request()->getParam('start', 0);
        $sort = $this->Request()->getParam('sort', [['property' => 'dispatch.name', 'direction' => 'ASC']]);

        $filter = $this->Request()->getParam('filter');
        if (\is_array($filter) && isset($filter[0]['value'])) {
            $filter = $filter[0]['value'];
        }

        if ($dispatchID === null) {
            $dispatchID = $this->Request()->getParam('id');
        }
        if (!RecordLookup::isNew($dispatchID) && RecordLookup::id($dispatchID) === null) {
            $this->assignError(new InvalidRecordException('unknown_dispatch', self::UNKNOWN_DISPATCH));

            return;
        }

        $query = $this->getRepository()->getShippingCostsQuery($dispatchID, $filter, $sort, $limit, $offset);
        $query->setHydrationMode(AbstractQuery::HYDRATE_ARRAY);

        $paginator = $this->getModelManager()->createPaginator($query);
        // Returns the total count of the query
        $totalResult = $paginator->count();
        $shippingCosts = iterator_to_array($paginator);
        $shippingCosts = $this->convertShippingCostsDates($shippingCosts);

        if ($totalResult > 0) {
            $shippingCosts = $this->translateDispatchMethods($shippingCosts);
        }

        $this->View()->assign(['success' => true, 'data' => $shippingCosts, 'total' => $totalResult]);
    }

    /**
     * Returns all Shipping Costs with basic data
     *
     * @return void
     */
    public function getListAction()
    {
        $limit = $this->Request()->getParam('limit', 20);
        $offset = $this->Request()->getParam('start', 0);
        $sort = $this->Request()->getParam('sort', [['property' => 'dispatch.name', 'direction' => 'ASC']]);

        $filter = $this->Request()->getParam('filter');
        if (\is_array($filter) && isset($filter[0]['value'])) {
            $filter = $filter[0]['value'];
        }

        $query = $this->getRepository()->getListQuery($filter, $sort, $limit, $offset);
        $query->setHydrationMode(AbstractQuery::HYDRATE_ARRAY);

        $paginator = $this->getModelManager()->createPaginator($query);
        // Returns the total count of the query
        $totalResult = $paginator->count();
        $shippingCosts = iterator_to_array($paginator);
        $shippingCosts = $this->convertShippingCostsDates($shippingCosts);

        if ($totalResult > 0) {
            $shippingCosts = $this->translateDispatchMethods($shippingCosts);
        }

        $this->View()->assign(['success' => true, 'data' => $shippingCosts, 'total' => $totalResult]);
    }

    /**
     * Returns all entries based on a given dispatch ID.
     *
     * @return void
     */
    public function getCostsMatrixAction()
    {
        // Process the parameters
        $minChange = $this->Request()->getParam('minChange');
        $dispatchId = $this->Request()->getParam('dispatchId');
        $filter = $this->Request()->getParam('filter', []);

        // A new dispatch has an empty id and no costs yet
        if ($dispatchId === null || !RecordLookup::isNew($dispatchId)) {
            try {
                $this->findDispatch($dispatchId);
            } catch (InvalidRecordException $e) {
                $this->assignError($e);

                return;
            }
        }
        if (!is_numeric($minChange)) {
            $minChange = null;
        }

        if (\is_array($filter) && isset($filter[0]['value'])) {
            $filter = $filter[0]['value'];
        }
        $query = $this->getRepository()->getShippingCostsMatrixQuery($dispatchId, $filter);
        $result = $query->getArrayResult();

        // If minChange was not passed, get it in order to show a proper cost matrix
        if ($minChange === null) {
            $dispatch = $this->getRepository()->getShippingCostsQuery($dispatchId)->getArrayResult();
            if ($dispatch) {
                $config = $this->getCalculationConfig(isset($dispatch[0]['calculation']) ? (int) $dispatch[0]['calculation'] : 0);
                $minChange = $config['minChange'];
            }
        }

        $i = 0;
        $nodes = [];

        foreach ($result as $node) {
            if ($i) {
                $nodes[$i - 1]['to'] = $node['from'] - $minChange;
            }
            if (empty($node['to'])) {
                $node['to'] = '';
            }
            if (empty($node['value'])) {
                $node['value'] = '';
            }
            if (empty($node['factor'])) {
                $node['factor'] = '';
            }
            $nodes[$i] = $node;
            ++$i;
        }

        $totalResult = $this->getModelManager()->getQueryCount($query);
        $this->View()->assign(['success' => true, 'data' => $nodes, 'total' => $totalResult]);
    }

    /**
     * This method is used to delete one single matrix entry. This data set is addressed through a given ID.
     *
     * @return void
     */
    public function deleteCostsMatrixEntryAction()
    {
        $costsId = $this->Request()->getParam('id');
        $rows = $this->Request()->getParam('costMatrix');
        if ($costsId === null && !\is_array($rows)) {
            $this->View()->assign(['success' => false, 'errorMsg' => 'No ID given to delete']);

            return;
        }

        try {
            // The module sends several entries as a list
            $costs = $this->findForDeletion(ShippingCost::class, $costsId === null ? $rows : [['id' => $costsId]], 'unknown_costs', 'The shipping costs entry does not exist.');
            foreach ($costs as $cost) {
                $this->getModelManager()->remove($cost);
            }
            $this->getModelManager()->flush();
            $this->View()->assign(['success' => true]);
        } catch (Throwable $e) {
            $this->assignError($e);
        }
    }

    /**
     * @deprecated in 5.6, will be private in 5.8
     *
     * Removes all shipping costs for a given dispatch ID and returns the number of
     * deleted records.
     *
     * @param int $dispatchId
     *
     * @return int
     */
    public function deleteCostsMatrix($dispatchId)
    {
        return $this->getRepository()->getPurgeShippingCostsMatrixQuery($dispatchId)->execute();
    }

    /**
     * Deletes a single dispatch or an array of dispatches from the database.
     * Expects a single dispatch id or an array of dispatch ids which placed in the parameter customers
     *
     * @return void
     */
    public function deleteAction()
    {
        $connection = $this->getModelManager()->getConnection();
        try {
            // Get posted dispatch
            $dispatches = $this->Request()->getParam('dispatches', [['id' => $this->Request()->getParam('id')]]);
            $entities = $this->findForDeletion(Dispatch::class, $dispatches, 'unknown_dispatch', self::UNKNOWN_DISPATCH);

            $connection->beginTransaction();
            try {
                // Iterate the dispatches and add the remove action
                foreach ($entities as $entity) {
                    // Orders need their shipping method; the same check as in the new backend
                    $this->get(UsageCheck::class)->assertDeletable('shipping-method', (int) $entity->getId(), true);
                    $this->getModelManager()->remove($entity);
                    $this->deleteCostsMatrix((int) $entity->getId());
                }
                // Performs all of the collected actions.
                $this->getModelManager()->flush();
                $connection->commit();
            } catch (Throwable $e) {
                $connection->rollBack();
                throw $e;
            }
            $this->View()->assign([
                'success' => true,
                'data' => $this->Request()->getParams(),
            ]);
        } catch (Throwable $e) {
            if ($e instanceof ProblemException) {
                $e = new InvalidRecordException('dispatch_in_use', 'Orders use the shipping method. Deactivate it instead.');
            }
            $this->assignError($e, 'message');
            $this->View()->assign('data', $this->Request()->getParams());
        }
    }

    /**
     * Wrapper around the saveCostsMatrix() to handle ACL
     *
     * @return void
     */
    public function updateCostsMatrixAction()
    {
        $this->saveCostsMatrix();
    }

    /**
     * Wrapper around the saveCostsMatrix() to handle ACL
     *
     * @return void
     */
    public function createCostsMatrixAction()
    {
        $this->saveCostsMatrix();
    }

    /**
     * @deprecated in 5.6, will be private in 5.8
     *
     * Saves one entry of the shipping aka dispatch costs matrix
     *
     * @return void
     */
    public function saveCostsMatrix()
    {
        if (!$this->Request()->isPost()) {
            $this->View()->assign(['success' => false, 'errorMsg' => 'Empty Post Request']);

            return;
        }
        $dispatchId = RecordLookup::id($this->Request()->getParam('dispatchId'));
        $costsMatrix = $this->Request()->getParam('costMatrix');
        $params = $this->Request()->getParams();

        if (!empty($params) && !\is_array($costsMatrix)) {
            $costsMatrix = [$params];
        }

        if (!\is_array($costsMatrix)) {
            $this->View()->assign(['success' => false, 'errorMsg' => 'Empty data set.']);

            return;
        }
        if ($dispatchId === null) {
            $this->View()->assign(['success' => false, 'errorMsg' => 'No dispatch id given.']);

            return;
        }

        $dispatch = $this->getModelManager()->find(Dispatch::class, $dispatchId);
        if (!($dispatch instanceof Dispatch)) {
            $this->View()->assign(['success' => false, 'errorMsg' => 'No valid dispatch ID.']);

            return;
        }

        $manager = $this->getModelManager();
        $connection = $manager->getConnection();
        $costs = [];
        $data = [];
        try {
            foreach ($costsMatrix as $param) {
                if (!\is_array($param)) {
                    throw new InvalidRecordException('invalid_values', 'The values are not valid.');
                }
                $param = FieldNames::canonical(ShippingCost::class, $param);
                // The database would turn text into 0
                foreach (['from', 'value', 'factor'] as $field) {
                    $number = $param[$field] ?? null;
                    if ($number !== '' && !is_numeric($number)) {
                        throw new InvalidRecordException('invalid_values', 'The values are not valid.');
                    }
                }
                $param['dispatch'] = $dispatch;
                $shippingCostModel = new ShippingCost();
                $shippingCostModel->fromArray($param);
                $costs[] = $shippingCostModel;
            }

            $connection->beginTransaction();
            try {
                // The new costs replace the old ones, which stay if anything goes wrong
                $this->deleteCostsMatrix($dispatchId);
                foreach ($costs as $shippingCostModel) {
                    $manager->persist($shippingCostModel);
                    $data[] = $manager->toArray($shippingCostModel);
                }
                $manager->flush();
                $connection->commit();
            } catch (Throwable $e) {
                $connection->rollBack();
                throw $e;
            }
        } catch (Throwable $e) {
            $this->assignError($e);

            return;
        }

        $this->View()->assign(['success' => true, 'data' => $data]);
    }

    /**
     * Get all used means of payment for a given dispatch id
     *
     * @return void
     */
    public function getPaymentsAction()
    {
        $limit = (int) $this->Request()->getParam('limit', 20);
        $offset = (int) $this->Request()->getParam('start', 0);
        $sort = $this->Request()->getParam('sort', []);
        $filter = $this->Request()->getParam('filter', []);
        if (!$this->isIdFilter($filter)) {
            return;
        }

        $query = $this->getRepository()->getPaymentQuery($filter, $sort, $limit, $offset);

        $result = $query->getArrayResult();
        $totalResult = $this->getModelManager()->getQueryCount($query);
        $this->View()->assign(['success' => true, 'data' => $result, 'total' => $totalResult]);
    }

    /**
     * Get all countries who are selected for this dispatch id
     *
     * @return void
     */
    public function getCountriesAction()
    {
        $limit = (int) $this->Request()->getParam('limit', 999);
        $offset = (int) $this->Request()->getParam('start', 0);
        $sort = $this->Request()->getParam('sort', []);
        $filter = $this->Request()->getParam('filter', []);
        if (!$this->isIdFilter($filter)) {
            return;
        }

        $query = $this->getRepository()->getCountryQuery($filter, $sort, $limit, $offset);

        $result = $query->getArrayResult();
        $totalResult = $this->getModelManager()->getQueryCount($query);
        $this->View()->assign(['success' => true, 'data' => $result, 'total' => $totalResult]);
    }

    /**
     * Get all countries who are selected for this dispatch id
     *
     * @return void
     */
    public function getHolidaysAction()
    {
        // Process the parameters
        $limit = $this->Request()->getParam('limit', 20);
        $offset = $this->Request()->getParam('start', 0);
        $sort = $this->Request()->getParam('sort');
        $filter = $this->Request()->getParam('filter');

        if (\is_array($filter) && isset($filter[0]['value'])) {
            $filter = $filter[0]['value'];
        }

        $query = $this->getRepository()->getHolidayQuery($filter, $sort, $limit, $offset);
        $result = $query->getArrayResult();

        $totalResult = $this->getModelManager()->getQueryCount($query);
        $this->View()->assign(['success' => true, 'data' => $result, 'total' => $totalResult]);
    }

    /**
     * Returns the shopware model manager
     *
     * @deprecated Since 5.7.6. Will be removed. Use `getModelManager` instead
     *
     * @return ModelManager
     */
    protected function getManager()
    {
        return $this->getModelManager();
    }

    /**
     * Helper function to get access on the static declared repository
     *
     * @return Repository
     */
    protected function getRepository()
    {
        return $this->getModelManager()->getRepository(Dispatch::class);
    }

    /**
     * Method to define acl dependencies in backend controllers
     * <code>
     * $this->addAclPermission("name_of_action_with_action_prefix","name_of_assigned_privilege","optionally error message");
     * // $this->addAclPermission("indexAction","read","Ops. You have no permission to view that...");
     * </code>
     *
     * @return void
     */
    protected function initAcl()
    {
        $namespace = Shopware()->Snippets()->getNamespace('backend/shipping/controller');
        // Read
        $this->addAclPermission('getCostsMatrixAction', 'read', $namespace->get('no_list_rights', 'Read access denied.'));
        $this->addAclPermission('getCountriesAction', 'read', $namespace->get('no_list_rights', 'Read access denied.'));
        $this->addAclPermission('getHolidaysAction', 'read', $namespace->get('no_list_rights', 'Read access denied.'));
        $this->addAclPermission('getPaymentsAction', 'read', $namespace->get('no_list_rights', 'Read access denied.'));
        $this->addAclPermission('getShippingCostsAction', 'read', $namespace->get('no_list_rights', 'Read access denied.'));
        // Update
        $this->addAclPermission('updateCostsMatrixAction', 'update', $namespace->get('no_update_rights', 'Update access denied.'));
        $this->addAclPermission('updateDispatchAction', 'update', $namespace->get('no_update_rights', 'Update access denied.'));
        // Delete
        $this->addAclPermission('deleteAction', 'delete', $namespace->get('no_delete_rights', 'Delete access denied.'));
        $this->addAclPermission('deleteCostsMatrixEntryAction', 'delete', $namespace->get('no_delete_rights', 'Delete access denied.'));
        // Create
        $this->addAclPermission('createCostsMatrixAction', 'create', $namespace->get('no_create_rights', 'Create access denied.'));
        $this->addAclPermission('createDispatchAction', 'create', $namespace->get('no_create_rights', 'Create access denied.'));
        $this->addAclPermissions('read', ['getList']);
    }

    /**
     * Saves the dispatch to the database.
     */
    private function saveDispatch(): void
    {
        $params = FieldNames::canonical(Dispatch::class, $this->Request()->getParams());
        $id = $this->Request()->get('id');
        $isNew = RecordLookup::isNew($id);
        $this->denyUnlessMaySave($isNew ? null : $id);

        try {
            $dispatchModel = $isNew ? new Dispatch() : $this->findDispatch($id);
            $records = $this->records();
            $records->assertPlainFields(Dispatch::class, $params);

            if (!isset($params['shippingFree']) || $params['shippingFree'] === '' || $params['shippingFree'] === '0') {
                $params['shippingFree'] = null;
            } else {
                $params['shippingFree'] = (float) str_replace(',', '.', $params['shippingFree']);
            }

            $params['multiShopId'] = $this->cleanData($params['multiShopId'] ?? null);
            $params['customerGroupId'] = $this->cleanData($params['customerGroupId'] ?? null);
            $params['bindTimeFrom'] = $this->cleanData($params['bindTimeFrom'] ?? null);
            $params['bindTimeTo'] = $this->cleanData($params['bindTimeTo'] ?? null);
            $params['bindInStock'] = $this->cleanData($params['bindInStock'] ?? null);
            $params['bindWeekdayFrom'] = $this->cleanData($params['bindWeekdayFrom'] ?? null);
            $params['bindWeekdayTo'] = $this->cleanData($params['bindWeekdayTo'] ?? null);
            $params['bindWeightFrom'] = $this->cleanData($params['bindWeightFrom'] ?? null);
            $params['bindWeightTo'] = $this->cleanData($params['bindWeightTo'] ?? null);
            $params['bindPriceFrom'] = $this->cleanData($params['bindPriceFrom'] ?? null);
            $params['bindPriceTo'] = $this->cleanData($params['bindPriceTo'] ?? null);
            $params['bindSql'] = $this->cleanData($params['bindSql'] ?? null);
            $params['calculationSql'] = $this->cleanData($params['calculationSql'] ?? null);

            $params['bindTimeFrom'] = $this->secondsOfDay($params['bindTimeFrom']);
            $params['bindTimeTo'] = $this->secondsOfDay($params['bindTimeTo']);

            $this->assertRange($params['bindWeightFrom'], $params['bindWeightTo'], $dispatchModel->getBindWeightFrom(), $dispatchModel->getBindWeightTo());
            $this->assertRange($params['bindPriceFrom'], $params['bindPriceTo'], $dispatchModel->getBindPriceFrom(), $dispatchModel->getBindPriceTo());

            $mayUseSql = $this->_isAllowed('sql_rule', 'shipping');
            if (!$mayUseSql) {
                unset($params['calculationSql'], $params['bindSql']);
            }
            $sqlProblem = $this->sqlProblem($params, $isNew ? null : $dispatchModel, $mayUseSql);
            if ($sqlProblem !== null) {
                $this->View()->assign(['success' => false, 'errorMsg' => $sqlProblem]);

                return;
            }

            $records->assertReference(Shop::class, $params['multiShopId'], $dispatchModel->getMultiShopId(), 'unknown_shop', 'The selected shop does not exist.');
            $records->assertReference(Group::class, $params['customerGroupId'], $dispatchModel->getCustomerGroupId(), 'unknown_customer_group', 'The selected customer group does not exist.');
            // The module may send the label of the entry for the automatic tax rate, which is stored as 0
            if (is_numeric($params['taxCalculation'] ?? null)) {
                $records->assertReference(Tax::class, $params['taxCalculation'], $dispatchModel->getTaxCalculation(), 'unknown_tax', 'The selected tax rate does not exist.');
            }

            // Rows without an id were never saved and are left out
            $params['payments'] = new ArrayCollection($records->all(Payment::class, $params['payments'] ?? null, 'unknown_payment', 'A selected payment method does not exist.', true));
            $params['holidays'] = new ArrayCollection($records->all(Holiday::class, $params['holidays'] ?? null, 'unknown_holiday', 'A selected holiday does not exist.', true));
            $params['countries'] = new ArrayCollection($records->all(Country::class, $params['countries'] ?? null, 'unknown_country', 'A selected country does not exist.', true));
            $params['categories'] = new ArrayCollection($records->all(Category::class, $params['categories'] ?? null, 'unknown_category', 'A selected category does not exist.', true));

            // Convert params to model
            $dispatchModel->fromArray($params);

            $this->getModelManager()->persist($dispatchModel);
            $this->getModelManager()->flush();
            $params['id'] = $dispatchModel->getId();
        } catch (Throwable $e) {
            $this->assignError($e);

            return;
        }

        $this->View()->assign(['success' => true, 'data' => $params]);
    }

    /**
     * nuevo5: own SQL goes through the same check as in the new backend; one faulty condition stops every order.
     *
     * @param array<string, mixed> $params
     *
     * @return string|null message
     */
    private function sqlProblem(array $params, ?Dispatch $dispatch, bool $mayUseSql): ?string
    {
        $stored = $dispatch === null ? [] : [
            'bindSql' => $dispatch->getBindSql(),
            'calculationSql' => $dispatch->getCalculationSql(),
            'active' => $dispatch->getActive(),
            'type' => $dispatch->getType(),
            'calculation' => $dispatch->getCalculation(),
        ];
        $problems = $this->get(OwnSql::class)->problems($dispatch?->getId(), $params + $stored, $stored);
        if ($problems === []) {
            return null;
        }
        $message = $this->get('snippets')->getNamespace('backend/shipping/controller')->get('invalid_sql', 'The own SQL does not work. Nothing has been saved.');
        // Without the privilege nothing about the SQL is told
        $details = [];
        foreach ($problems as $field => $problem) {
            $details[] = $field . ', ' . SqlTrial::describe($problem);
        }

        return $message . ($mayUseSql ? ' (' . implode('; ', $details) . ')' : '');
    }

    /**
     * With a start above the end the shop would never offer the shipping method. Times and weekdays may pass midnight or
     * the end of the week.
     */
    private function assertRange(mixed $from, mixed $to, mixed $storedFrom, mixed $storedTo): void
    {
        $changed = (float) $from !== (float) $storedFrom || (float) $to !== (float) $storedTo;
        if ($changed && is_numeric($from) && is_numeric($to) && (float) $from > (float) $to) {
            throw new InvalidRecordException('invalid_range', 'The start of a range of weight or price must not be above its end.');
        }
    }

    /**
     * @param int|float|string|null $time "HH:MM"
     */
    private function secondsOfDay($time): ?int
    {
        if (empty($time)) {
            return null;
        }
        $date = new Zend_Date();
        $date->set((string) $time, Zend_Date::TIME_SHORT);

        return (int) $date->get(Zend_Date::MINUTE) * 60 + (int) $date->get(Zend_Date::HOUR) * 60 * 60;
    }

    private function records(): RecordLookup
    {
        return new RecordLookup($this->getModelManager());
    }

    private function findDispatch(mixed $id): Dispatch
    {
        return $this->records()->get(Dispatch::class, $id, 'unknown_dispatch', self::UNKNOWN_DISPATCH);
    }

    /**
     * Records that are already gone are left out, unless there is nothing left to delete. An invalid id stops everything.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return non-empty-list<T>
     */
    private function findForDeletion(string $class, mixed $rows, string $snippet, string $message): array
    {
        $records = [];
        foreach (\is_array($rows) ? $rows : [] as $row) {
            $id = RecordLookup::id(\is_array($row) ? $row['id'] ?? null : null);
            if ($id === null) {
                throw new InvalidRecordException($snippet, $message);
            }
            $record = $this->getModelManager()->find($class, $id);
            if ($record !== null) {
                $records[$id] = $record;
            }
        }
        if ($records === []) {
            throw new InvalidRecordException($snippet, $message);
        }

        return array_values($records);
    }

    /**
     * Checks the lists of ids the selection of payments and countries filters by, and answers if one is not usable.
     */
    private function isIdFilter(mixed $filter): bool
    {
        foreach (\is_array($filter) ? $filter : [] as $entry) {
            $value = \is_array($entry) ? $entry['value'] ?? [] : null;
            $isValid = \is_array($entry) && isset($entry['property']);
            if ($isValid && \in_array($entry['property'], ['usedIds', 'onlyIds'], true) && !empty($value)) {
                $isValid = \is_array($value) && array_filter($value, \is_array(...)) === [];
            }
            if (!$isValid) {
                $this->assignError(new InvalidRecordException('invalid_values', 'The values are not valid.'));

                return false;
            }
        }

        return true;
    }

    /**
     * Unexpected errors go to the log; the user gets a general message.
     */
    private function assignError(Throwable $error, string $key = 'errorMsg'): void
    {
        $namespace = $this->get('snippets')->getNamespace('backend/shipping/controller');
        if ($error instanceof InvalidRecordException) {
            $message = $namespace->get($error->snippet, $error->getMessage());
        } else {
            $this->get('corelogger')->error($error->getMessage(), ['exception' => $error]);
            // Nothing that is still pending may be saved later in this request
            $this->getModelManager()->clear();
            $message = $namespace->get('not_saved', 'The change could not be saved. Details are in the log.');
        }
        $this->View()->assign(['success' => false, $key => $message]);
    }

    /**
     * Extends the database data with additional data for easier usage
     *
     * @param array<string, mixed> $shippingCosts
     *
     * @return array<string, mixed>
     */
    private function convertShippingCostsDates(array $shippingCosts): array
    {
        $showSql = $this->_isAllowed('sql_rule', 'shipping');
        foreach ($shippingCosts as $i => $shippingCost) {
            if (!$showSql) {
                // Without the privilege saving leaves both as they are, a copy does not get them
                $shippingCosts[$i]['hasHiddenSql'] = trim(($shippingCost['bindSql'] ?? '') . ($shippingCost['calculationSql'] ?? '')) !== '';
                $shippingCosts[$i]['bindSql'] = null;
                $shippingCosts[$i]['calculationSql'] = null;
            }

            if ($shippingCost['bindTimeFrom'] !== null) {
                $shippingCosts[$i]['bindTimeFrom'] = gmdate('H:i', $shippingCost['bindTimeFrom']);
            }

            if ($shippingCost['bindTimeTo'] !== null) {
                $shippingCosts[$i]['bindTimeTo'] = gmdate('H:i', $shippingCost['bindTimeTo']);
            }
        }

        return $shippingCosts;
    }

    /**
     * Helper function to get some settings for the cost matrix
     * todo@all Duplicates getConfig in ExtJS main controller
     *
     * @return array{decimalPrecision: int, minChange: float, startValue: int}
     */
    private function getCalculationConfig(int $calculationType): array
    {
        switch ($calculationType) {
            case 1:
                return [
                    'decimalPrecision' => 2,
                    'minChange' => 0.01,
                    'startValue' => 0,
                ];

            case 2:
            case 3:
                return [
                    'decimalPrecision' => 0,
                    'minChange' => 1,
                    'startValue' => 1,
                ];

            case 0:
            default:
                return [
                    'decimalPrecision' => 3,
                    'minChange' => 0.001,
                    'startValue' => 0,
                ];
        }
    }

    /**
     * @param int|float|string|null $inputValue
     *
     * @return int|float|string|null
     */
    private function cleanData($inputValue)
    {
        if (empty($inputValue)) {
            return null;
        }

        return $inputValue;
    }

    /**
     * @param array<array<mixed>> $shippingCosts
     *
     * @return array<array<mixed>> $shippingCosts
     */
    private function translateDispatchMethods(array $shippingCosts): array
    {
        // The standard $translationComponent->translateDispatches can not be used here since the
        // name and the description may not be overridden. Both fields are edible and if the translation is
        // shown in the edit field, there is a high chance of a user saving the translation as name.
        $translator = $this->get(Shopware_Components_Translation::class)->getObjectTranslator('config_dispatch');

        return array_map(static function ($dispatchMethod) use ($translator) {
            $translatedDispatchMethod = $translator->translateObjectProperty($dispatchMethod, 'dispatch_name', 'translatedName', $dispatchMethod['name']);

            return $translator->translateObjectProperty($translatedDispatchMethod, 'dispatch_description', 'translatedDescription', $dispatchMethod['description']);
        }, $shippingCosts);
    }
}
